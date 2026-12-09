<?php
require_once __DIR__ . '/../apiHeadSecure.php';
require_once __DIR__ . '/../../common/libs/bCMS/translationStore.php';
require_once __DIR__ . '/../../common/libs/bCMS/translationTags.php';
require_once __DIR__ . '/../../common/libs/bCMS/translationWorkbook.php';

use PhpOffice\PhpSpreadsheet\IOFactory;

const TRANSLATION_EXPORT_MAX_TAGS = 2000;

$entityName = (string)($_POST['entity'] ?? '');
if (!in_array($entityName, ['assetTypes', 'assetCategories', 'assetCategoriesGroups'], true)) {
    finish(false, ["code" => "PARAM-ERROR", "message" => "Unknown entity"]);
}
$entity = translationEntity($entityName);
if (!$AUTH->instancePermissionCheck($entity['editPermission'])) finish(false, ["code" => "AUTH-ERROR", "message" => "No auth for action"]);

$includeShared = ($_POST['includeShared'] ?? '0') === '1' || ($_POST['includeShared'] ?? '') === 1;
if ($includeShared && !$AUTH->serverPermissionCheck("ASSETS:EDIT:ANY_ASSET_TYPE")) {
    finish(false, ["code" => "AUTH-ERROR", "message" => "No auth for action"]);
}

// Languages: must all be configured
$configured = parseTranslationLanguages(getenv('TRANSLATION_LANGUAGES') ?: null);
$requested = $_POST['languages'] ?? [];
if (!is_array($requested)) $requested = [$requested];
$languages = [];
foreach ($requested as $code) {
    $code = strtolower(trim((string)$code));
    $match = array_values(array_filter($configured, fn($l) => $l['code'] === $code));
    if (!$match) finish(false, ["code" => "PARAM-ERROR", "message" => "Unknown language: " . htmlspecialchars($code, ENT_QUOTES, 'UTF-8')]);
    $languages[$code] = $match[0];
}
if (!$languages) finish(false, ["code" => "PARAM-ERROR", "message" => "Select at least one language"]);
$languages = array_values($languages);

$instanceId = (int)$AUTH->data['instance']['instances_id'];
$mode = (string)($_POST['mode'] ?? 'all');
if (!in_array($mode, ['all', 'untranslated', 'tags', 'category', 'group'], true)) finish(false, ["code" => "PARAM-ERROR", "message" => "Unknown mode"]);
if (($mode === 'tags' || $mode === 'category') && $entityName !== 'assetTypes') {
    finish(false, ["code" => "PARAM-ERROR", "message" => "This mode only applies to asset types"]);
}
if ($mode === 'group' && $entityName === 'assetCategoriesGroups') {
    finish(false, ["code" => "PARAM-ERROR", "message" => "This mode does not apply to groups"]);
}
$limit = null;
if (isset($_POST['limit']) && $_POST['limit'] !== '') {
    if (!ctype_digit((string)$_POST['limit']) || (int)$_POST['limit'] < 1) finish(false, ["code" => "PARAM-ERROR", "message" => "Limit must be a positive whole number"]);
    $limit = (int)$_POST['limit'];
}
$dryRun = (string)($_POST['dryRun'] ?? '0') === '1';
// Off by default: only asset types with a live asset, and the categories and groups holding them
$includeInactive = (string)($_POST['includeInactive'] ?? '0') === '1';
$escape = fn($s) => htmlspecialchars((string)$s, ENT_QUOTES, 'UTF-8');

// Taken before anything is read: a row changed while the file is built counts as changed after
// the export, so the import refuses to overwrite it with this file (see translationImportPlan)
$exportedAt = translationWorkbookTime();
$parents = translationParents($entityName, $instanceId, $includeShared);
$tagReport = null;

switch ($mode) {
    case 'all':
        break;
    case 'untranslated':
        $rows = translationRows($entityName, array_column($parents, 'id'));
        $parents = array_values(array_filter($parents, function ($parent) use ($entityName, $entity, $languages, $rows) {
            $hash = translationSource($entityName, $parent);
            $needsDescription = translationNeedsDescription($entity['hasDescription'], $parent['description'] ?? null);
            foreach ($languages as $language) {
                if (translationStatus($rows[$parent['id']][$language['code']] ?? null, $hash, $needsDescription) !== 'ok') return true;
            }
            return false;
        }));
        break;
    case 'tags':
        $parsed = parseTagInput((string)($_POST['tags'] ?? ''));
        if ($parsed['errors']) {
            finish(false, ["code" => "PARAM-ERROR", "message" => implode("\n", array_map($escape, $parsed['errors']))]);
        }
        if (count($parsed['tags']) > TRANSLATION_EXPORT_MAX_TAGS) {
            finish(false, ["code" => "PARAM-ERROR", "message" => "Too many tags (more than " . TRANSLATION_EXPORT_MAX_TAGS . ")"]);
        }
        // Tags are looked up in all the user's businesses (like the asset search); the export only
        // includes types of the current business, plus shared types when the box is ticked
        $typesByTag = translationTagTypes($parsed['tags'], array_merge($AUTH->data['instance_ids'], [$instanceId]));
        $allowedIds = array_column($parents, 'id');
        $visibleIds = array_column(translationParents($entityName, $instanceId, true), 'id');
        $resolved = translationClassifyTags($parsed['tags'], $typesByTag, $allowedIds, $visibleIds);
        $allowed = array_flip($resolved['types']);
        $parents = array_values(array_filter($parents, fn($p) => isset($allowed[$p['id']])));
        $tagReport = [
            'tags' => count($parsed['tags']),
            'types' => count($parents),
            'unknown' => array_map($escape, $resolved['unknown']),
            // Counts and names only for the user's own businesses: tells the page what to suggest
            'shared' => count($resolved['hiddenShared']),
            'otherBusiness' => array_map($escape, $resolved['otherBusiness']),
        ];
        if (!$parents && !$dryRun) {
            $why = "No asset type found for these tags.";
            if ($tagReport['unknown']) $why .= " Unknown: " . implode(", ", $tagReport['unknown']) . ".";
            if ($tagReport['otherBusiness']) $why .= " In another of your businesses (switch business to translate): " . implode(", ", $tagReport['otherBusiness']) . ".";
            finish(false, ["code" => "NOT-FOUND", "message" => $why, "shared" => $tagReport['shared']]);
        }
        break;
    case 'category':
        $parentId = (int)($_POST['parentId'] ?? 0);
        $parents = array_values(array_filter($parents, fn($p) => $p['parentId'] === $parentId));
        break;
    case 'group':
        $parentId = (int)($_POST['parentId'] ?? 0);
        if ($entityName === 'assetCategories') {
            $parents = array_values(array_filter($parents, fn($p) => $p['parentId'] === $parentId));
        } else {
            // Shared categories too: they only filter, the exported rows stay in the user's scope
            $categories = translationParents('assetCategories', $instanceId, true);
            $categoryIds = [];
            foreach ($categories as $category) if ($category['parentId'] === $parentId) $categoryIds[$category['id']] = true;
            $parents = array_values(array_filter($parents, fn($p) => $p['parentId'] !== null && isset($categoryIds[$p['parentId']])));
        }
        break;
}

// Asset types without a live asset are left out unless asked for; tags name their assets, so the
// tags mode is never filtered. Categories and groups are always all exported, like the
// Categories page (instances/customCategories.php) lists them
$onlyInactive = false;
if ($entityName === 'assetTypes' && $mode !== 'tags' && !$includeInactive) {
    $active = translationOnlyActive($parents, translationActive($instanceId)[$entityName]);
    $onlyInactive = $parents && !$active;
    $parents = $active;
}

if ($limit !== null) $parents = array_slice($parents, 0, $limit);

if ($dryRun) {
    if ($mode === 'tags') finish(true, null, $tagReport);
    finish(true, null, ['rows' => count($parents)]);
}
if ($onlyInactive) {
    finish(false, ["code" => "NOT-FOUND", "message" => "No " . ['assetTypes' => 'asset types', 'assetCategories' => 'categories', 'assetCategoriesGroups' => 'groups'][$entityName] . " with assets: tick Include asset types without assets"]);
}
// A workbook with a header only would look like a successful export
if (!$parents) finish(false, ["code" => "NOT-FOUND", "message" => "Nothing to export"]);

// Every exported row carries an English slug: an empty one (an entry created since the slugs were
// added) is copied from the name now and frozen from then on. Same scope as the export, one
// transaction with one audit entry listing the slugs filled
if (translationMissingEnglishSlugs($parents)) {
    try {
        $DBLIB->startTransaction();
        $filled = translationFillEnglishSlugs($entityName, $parents, $instanceId, $includeShared);
        if ($filled) {
            $auditData = json_encode(['filled' => array_map(fn($id, $slug) => ['id' => $id, 'slug' => $slug], array_keys($filled), array_values($filled))]);
            if ($auditData === false) throw new RuntimeException('Filled slugs could not be recorded: ' . json_last_error_msg());
            $bCMS->auditLog("TRANSLATIONS-EXPORT-SLUGS", $entity['parentTable'], $auditData, $AUTH->data['users_userid']);
        }
        if (!$DBLIB->commit()) throw new RuntimeException('Commit failed');
    } catch (\Throwable $error) {
        // MysqliDb keeps the failed query's builder state: no $DBLIB call except the rollback
        try {
            $DBLIB->rollback();
        } catch (\Throwable $ignored) {
        }
        error_log('Translations export slug fill rolled back: ' . $error->getMessage());
        finish(false, ["code" => "DATABASE-ERROR", "message" => "The English slugs could not be filled in: try again, and report it if it happens again"]);
    }
    foreach ($parents as $i => $parent) {
        if (isset($filled[$parent['id']])) $parents[$i]['slug'] = $filled[$parent['id']];
    }
}

$rowsByParent = translationRows($entityName, array_column($parents, 'id'));
$spreadsheet = buildTranslationWorkbook($entityName, $parents, $rowsByParent, $languages, $exportedAt);

header("Content-Type: application/vnd.openxmlformats-officedocument.spreadsheetml.sheet");
header("Content-Disposition: attachment; filename=translations-" . $entityName . "-" . date('Ymd-His') . ".xlsx");
header("Pragma: no-cache");
header("Expires: 0");
error_reporting(0);
ini_set('display_errors', 0);
IOFactory::createWriter($spreadsheet, 'Xlsx')->save('php://output');
exit;

/** @OA\Post(
 *     path="/translations/export.php",
 *     summary="Export Translations",
 *     description="Exports catalogue names, English slugs (and asset type descriptions) as an .xlsx workbook for translation. With dryRun=1 returns JSON counts instead of a file. Except in mode tags, only asset types with at least one asset (not deleted, no end date in the past; for a shared type the assets of any business count) are exported, and only the categories and groups that hold them, unless includeInactive=1. An exported row whose English slug is empty first gets the slug copied from its name (stored, audited as TRANSLATIONS-EXPORT-SLUGS; not with dryRun). Slugs are free text: the public site turns them into URLs.",
 *     operationId="exportTranslations",
 *     tags={"translations"},
 *     @OA\Response(
 *         response="200",
 *         description="An .xlsx file, or JSON when dryRun is set or on error",
 *         @OA\MediaType(
 *             mediaType="application/vnd.openxmlformats-officedocument.spreadsheetml.sheet",
 *         ),
 *     ),
 *     @OA\Parameter(name="entity", in="query", description="assetTypes, assetCategories or assetCategoriesGroups", required="true", @OA\Schema(type="string")),
 *     @OA\Parameter(name="languages[]", in="query", description="Language codes to export, from the configured languages", required="true", @OA\Schema(type="array", @OA\Items(type="string"))),
 *     @OA\Parameter(name="mode", in="query", description="all, untranslated, tags (asset types), category (asset types) or group", required="false", @OA\Schema(type="string")),
 *     @OA\Parameter(name="tags", in="query", description="Asset tags (any text, separated by newlines, commas or semicolons), for mode tags", required="false", @OA\Schema(type="string")),
 *     @OA\Parameter(name="parentId", in="query", description="Category id (mode category) or group id (mode group)", required="false", @OA\Schema(type="integer")),
 *     @OA\Parameter(name="includeShared", in="query", description="1 to include shared rows; needs the server permission ASSETS:EDIT:ANY_ASSET_TYPE", required="false", @OA\Schema(type="integer")),
 *     @OA\Parameter(name="includeInactive", in="query", description="1 to include asset types without assets, and the categories and groups holding none (modes all, untranslated, category and group)", required="false", @OA\Schema(type="integer")),
 *     @OA\Parameter(name="limit", in="query", description="Maximum number of rows", required="false", @OA\Schema(type="integer")),
 *     @OA\Parameter(name="dryRun", in="query", description="1 to return counts as JSON instead of a file", required="false", @OA\Schema(type="integer")),
 * )
 */
