<?php
require_once __DIR__ . '/../apiHeadSecure.php';
require_once __DIR__ . '/../../common/libs/bCMS/translationStore.php';
require_once __DIR__ . '/../../common/libs/bCMS/translationImport.php';

$entityName = (string)($_POST['entity'] ?? '');
if (!in_array($entityName, ['assetTypes', 'assetCategories', 'assetCategoriesGroups'], true)) {
    finish(false, ["code" => "PARAM-ERROR", "message" => "Unknown entity"]);
}
$entity = translationEntity($entityName);
if (!$AUTH->instancePermissionCheck($entity['editPermission'])) finish(false, ["code" => "AUTH-ERROR", "message" => "No auth for action"]);

$includeShared = (string)($_POST['includeShared'] ?? '0') === '1';
if ($includeShared && !$AUTH->serverPermissionCheck("ASSETS:EDIT:ANY_ASSET_TYPE")) {
    finish(false, ["code" => "AUTH-ERROR", "message" => "No auth for action"]);
}

$mode = (string)($_POST['mode'] ?? '');
if (!in_array($mode, ['preview', 'apply'], true)) finish(false, ["code" => "PARAM-ERROR", "message" => "Unknown mode"]);
// Off by default: a name left as the pre-filled English one is then skipped, not imported
$acceptEnglishNames = (string)($_POST['acceptEnglishNames'] ?? '0') === '1';
// Off by default, destructive: the sheet's English cells overwrite the English text in AdamRMS
$updateEnglish = (string)($_POST['updateEnglish'] ?? '0') === '1';

// The upload: never trust the client's file name or type, check the bytes
$upload = $_FILES['sheet'] ?? null;
if (!is_array($upload) || !isset($upload['error'], $upload['tmp_name'], $upload['name']) || is_array($upload['error'])) {
    finish(false, ["code" => "PARAM-ERROR", "message" => "Choose an .xlsx file to import"]);
}
$tooLarge = "The file is larger than " . (TRANSLATION_IMPORT_MAX_BYTES / 1024 / 1024) . " MB";
if ($upload['error'] === UPLOAD_ERR_INI_SIZE || $upload['error'] === UPLOAD_ERR_FORM_SIZE) finish(false, ["code" => "FILE-ERROR", "message" => $tooLarge]);
if ($upload['error'] === UPLOAD_ERR_NO_FILE) finish(false, ["code" => "PARAM-ERROR", "message" => "No file was chosen."]);
if ($upload['error'] !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) finish(false, ["code" => "FILE-ERROR", "message" => "The upload failed: try again"]);
$size = filesize($upload['tmp_name']);
if ($size === false || $size > TRANSLATION_IMPORT_MAX_BYTES) finish(false, ["code" => "FILE-ERROR", "message" => $tooLarge]);
if (strtolower(pathinfo((string)$upload['name'], PATHINFO_EXTENSION)) !== 'xlsx') finish(false, ["code" => "FILE-ERROR", "message" => "Only .xlsx files can be imported"]);
$handle = fopen($upload['tmp_name'], 'rb');
$signature = $handle ? fread($handle, 4) : false;
if ($handle) fclose($handle);
if ($signature !== "PK\x03\x04") finish(false, ["code" => "FILE-ERROR", "message" => "This file is not an .xlsx workbook"]);

$escape = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
$languages = array_column(parseTranslationLanguages(getenv('TRANSLATION_LANGUAGES') ?: null), 'code');

$read = translationReadWorkbook($upload['tmp_name'], $entityName, $languages, TRANSLATION_IMPORT_MAX_ROWS, $updateEnglish);
if ($read['errors']) {
    $errors = array_map($escape, $read['errors']);
    finish(false, ["code" => "FILE-ERROR", "message" => implode("\n", $errors), "errors" => $errors]);
}

// One import at a time: planning compares the file with the stored rows (export time, English
// text), so planning and apply run under a MySQL named lock. It is session level, so a rollback
// does not release it. Acquired and released with plain queries on the connection (no query
// builder state involved), so it still works after a failed query. The shutdown function is a
// safety net for fatal errors.
const TRANSLATIONS_IMPORT_LOCK = 'adamrms-translations-import';
$lockHeld = false;
$releaseLock = function () use (&$lockHeld, $DBLIB) {
    if (!$lockHeld) return;
    $lockHeld = false;
    try {
        $DBLIB->mysqli()->query("SELECT RELEASE_LOCK('" . TRANSLATIONS_IMPORT_LOCK . "')");
    } catch (\Throwable $ignored) {
    }
};
$lock = $DBLIB->mysqli()->query("SELECT GET_LOCK('" . TRANSLATIONS_IMPORT_LOCK . "', 10) AS acquired");
$acquired = $lock ? $lock->fetch_assoc() : null;
if (!$acquired || (int)$acquired['acquired'] !== 1) {
    finish(false, ["code" => "BUSY", "message" => "Another import is running, please try again in a moment."]);
}
$lockHeld = true;
register_shutdown_function($releaseLock);
$done = function (...$arguments) use ($releaseLock) {
    $releaseLock();
    finish(...$arguments);
};

// Only the user's scope: ids outside it are reported as not available and never written
$instanceId = (int)$AUTH->data['instance']['instances_id'];
$parentsById = array_column(translationParents($entityName, $instanceId, $includeShared), null, 'id');
$scopedIds = array_values(array_filter(array_column($read['rows'], 'id'), fn($id) => isset($parentsById[$id])));
$existing = $scopedIds ? translationRows($entityName, $scopedIds) : [];
$plan = translationImportPlan($entityName, $read['rows'], $parentsById, $existing, $languages, [
    'exportedAt' => $read['exportedAt'],
    'acceptEnglishNames' => $acceptEnglishNames,
    'updateEnglish' => $updateEnglish,
    // As when editing in the app: shared parents need the server permission (they are only in
    // scope with includeShared, which needs it too), other businesses' parents are never changed
    'canEditShared' => (bool)$AUTH->serverPermissionCheck("ASSETS:EDIT:ANY_ASSET_TYPE"),
    'instanceId' => $instanceId,
]);

$response = [
    'summary' => $plan['summary'],
    'lines' => array_map(fn($line) => [
        'row' => $line['row'],
        'id' => $line['id'],
        // The entity's English name, to tell the lines apart (shortened, then escaped)
        'name' => $escape(isset($parentsById[$line['id']]) ? mb_strimwidth((string)$parentsById[$line['id']]['name'], 0, 80, '…', 'UTF-8') : ''),
        'language' => $line['language'] === null ? null : $escape($line['language']),
        'type' => $line['type'],
        'message' => $escape($line['message']),
    ], $plan['lines']),
];
if ($mode === 'preview') $done(true, null, $response);

// Apply: all or nothing
if ($plan['summary']['errors'] > 0) {
    $done(false, [
        "code" => "VALIDATION-ERROR",
        "message" => "Nothing was imported: fix the " . $plan['summary']['errors'] . " error(s) listed and import the file again",
    ] + $response);
}
if (!$plan['writes'] && !$plan['englishWrites']) $done(true, null, $response); // Nothing to change: no transaction, no audit entry

try {
    $DBLIB->startTransaction();
    // English first, so a translation inserted without a name takes the new English name. Each
    // change is audited (old and new text) inside the transaction: no English change without a trace
    foreach ($plan['englishWrites'] as $englishWrite) {
        translationUpdateEnglish($entityName, $englishWrite['parentId'], array_map(fn($change) => $change['new'], $englishWrite['changes']), $instanceId);
        $auditData = json_encode(['id' => $englishWrite['parentId'], 'changes' => $englishWrite['changes']]);
        if ($auditData === false) throw new RuntimeException('English change could not be recorded: ' . json_last_error_msg());
        $bCMS->auditLog("TRANSLATIONS-IMPORT-ENGLISH", $entity['parentTable'], $auditData, $AUTH->data['users_userid'], null, null, $englishWrite['parentId']);
    }
    foreach ($plan['writes'] as $write) {
        translationUpsert($entityName, $write['parentId'], $write['language'], $write['clean'], $write['sourceHash']);
    }
    if (!$DBLIB->commit()) throw new RuntimeException('Commit failed');
} catch (\Throwable $e) {
    // MysqliDb keeps the failed query's builder state: no $DBLIB call except the rollback
    try {
        $DBLIB->rollback();
    } catch (\Throwable $ignored) {
    }
    error_log('Translations import rolled back: ' . $e->getMessage());
    $done(false, ["code" => "DATABASE-ERROR", "message" => "Nothing was imported: the database refused the changes. Try again, and report it if it happens again"]);
}

try {
    // Counts, plus every slug change (id, language, old -> new): changed URLs cannot be traced otherwise
    $bCMS->auditLog("TRANSLATIONS-IMPORT", $entity['transTable'], json_encode(['summary' => $plan['summary'], 'slugChanges' => $plan['slugChanges']]), $AUTH->data['users_userid']);
} catch (\Throwable $e) {
    // The import is committed: report success, keep a trace of the missing audit entry
    error_log('Translations import audit log failed: ' . $e->getMessage());
}
$done(true, null, $response);

/** @OA\Post(
 *     path="/translations/import.php",
 *     summary="Import Translations",
 *     description="Imports catalogue translations from an .xlsx workbook made by the export. mode=preview checks the file and lists what would change without writing anything; mode=apply checks it again and, only when there is no error at all, writes every change in one transaction. Empty cells never remove a stored translation. Slugs are free text (no format or uniqueness check; the public site turns them into URLs): a new translation with an empty slug cell takes its name as its slug, and a stored slug changes only when the sheet holds a different one. A translation changed after the file was exported is reported as an error instead of being overwritten (files without an export time are not checked). With updateEnglish=1 the English name, slug (and asset type description) cells that differ from AdamRMS overwrite the English text too, in the same transaction, each change audited as TRANSLATIONS-IMPORT-ENGLISH.",
 *     operationId="importTranslations",
 *     tags={"translations"},
 *     @OA\Response(
 *         response="200",
 *         description="Summary (new, updated, unchanged, skipped, slugChanges, errors) and one line per row and language; on VALIDATION-ERROR the error also holds the summary and lines",
 *         @OA\MediaType(
 *             mediaType="application/json",
 *             @OA\Schema(ref="#/components/schemas/SimpleResponse"),
 *         ),
 *     ),
 *     @OA\Parameter(name="entity", in="query", description="assetTypes, assetCategories or assetCategoriesGroups", required="true", @OA\Schema(type="string")),
 *     @OA\Parameter(name="mode", in="query", description="preview or apply", required="true", @OA\Schema(type="string")),
 *     @OA\Parameter(name="includeShared", in="query", description="1 to include shared rows; needs the server permission ASSETS:EDIT:ANY_ASSET_TYPE", required="false", @OA\Schema(type="integer")),
 *     @OA\Parameter(name="acceptEnglishNames", in="query", description="1 to import a name equal to the English one as a translation; by default such a name alone, on a language not yet translated, is skipped as an untouched pre-fill", required="false", @OA\Schema(type="integer")),
 *     @OA\Parameter(name="updateEnglish", in="query", description="1 to also overwrite the English name, slug and description with the sheet's English cells where they differ (trimmed, CRLF as LF). Destructive: shared entries change for all businesses (needs ASSETS:EDIT:ANY_ASSET_TYPE), and a changed slug changes the page address on the public site. An empty name, a name or slug longer than the name column and a description over 2,000 characters are errors; an empty slug or description cell keeps the stored one; a file without the English slug column leaves the slugs alone. The summary then also counts englishChanges and warnings. Not checked against changes made since the export: compare the old texts in the preview", required="false", @OA\Schema(type="integer")),
 *     @OA\Parameter(name="sheet", in="query", description="The .xlsx file (multipart upload, at most 2 MB and 2,000 rows)", required="true", @OA\Schema(type="file")),
 * )
 */
