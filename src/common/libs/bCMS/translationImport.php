<?php
/**
 * Translations import: reads a workbook made by the export and plans the writes. No database
 * access: src/api/translations/import.php passes the parents, the stored rows and a slug lookup
 * in, so the rules are tested in tests/translationImport_test.php. Formulas are never evaluated.
 * translationStore.php is loaded for translationSource() only (no query is run from here).
 */
require_once __DIR__ . '/translationEntities.php';
require_once __DIR__ . '/translationRules.php';
require_once __DIR__ . '/translationSheet.php';
require_once __DIR__ . '/translationStore.php';
require_once __DIR__ . '/translationWorkbook.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Reader\IReadFilter;
use PhpOffice\PhpSpreadsheet\Reader\Xlsx;
use PhpOffice\PhpSpreadsheet\RichText\RichText;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

const TRANSLATION_IMPORT_MAX_ROWS = 2000;
const TRANSLATION_IMPORT_MAX_BYTES = 2 * 1024 * 1024;
/** All files inside the .xlsx together, once unpacked: guards against zip bombs. */
const TRANSLATION_IMPORT_MAX_UNPACKED = 20 * 1024 * 1024;
const TRANSLATION_IMPORT_MAX_COLUMNS = 60;
const TRANSLATION_IMPORT_MAX_ERRORS = 50;
/** Characters of each text shown in a preview line about an English change. */
const TRANSLATION_IMPORT_PREVIEW_CHARS = 100;

/**
 * Read filter: what is not accepted here never reaches memory, whatever the sheet claims about
 * its own size. Translations: header plus $maxRows data rows plus one probe row (so that an
 * overflow is noticed), and the first TRANSLATION_IMPORT_MAX_COLUMNS columns. meta: a few rows.
 * $highestRowRead records the last Translations row that was accepted (for the tests).
 */
class TranslationImportReadFilter implements IReadFilter {
    public static int $highestRowRead = 0;
    private int $maxRows;

    public function __construct(int $maxRows) {
        $this->maxRows = $maxRows;
        self::$highestRowRead = 0;
    }

    public function readCell($columnAddress, $row, $worksheetName = ''): bool {
        $limit = $worksheetName === 'meta' ? 50 : $this->maxRows + 2;
        if ($row > $limit) return false;
        if (Coordinate::columnIndexFromString($columnAddress) > TRANSLATION_IMPORT_MAX_COLUMNS) return false;
        if ($worksheetName === 'Translations' && $row > self::$highestRowRead) self::$highestRowRead = $row;
        return true;
    }
}

/** Why a read cell's text cannot be stored, or null when it can. Checks the decoded text. */
function translationImportBadText(string $text): ?string {
    // Code points above U+FFFF need 4 bytes in UTF-8: the app's MySQL connection is utf8mb3
    if (preg_match('/[\x{10000}-\x{10FFFF}]/u', $text)) return 'contains a character that is not supported (such as an emoji): remove it';
    // ASCII control characters except tab, newline and carriage return (Word pastes _x000B_)
    if (preg_match('/[\x00-\x08\x0B\x0C\x0E-\x1F]/', $text)) return 'contains a control character (often pasted from Word): remove it';
    return null;
}

/** Plain-English name of an entity, for messages. */
function translationImportLabel(string $entity): string {
    return ['assetTypes' => 'asset types', 'assetCategories' => 'categories', 'assetCategoriesGroups' => 'groups'][$entity] ?? '"' . $entity . '"';
}

/** A cell's stored value as a string ('' when missing or empty). Never calculates anything. */
function translationImportCellText(Worksheet $sheet, int $column, int $row): string {
    if (!$sheet->cellExists([$column, $row])) return '';
    $value = $sheet->getCell([$column, $row])->getValue();
    if ($value === null) return '';
    if ($value instanceof RichText) return $value->getPlainText();
    if (is_bool($value)) return $value ? 'TRUE' : 'FALSE';
    return (string)$value;
}

/**
 * Checks the .xlsx package before PhpSpreadsheet sees it: a readable zip, at most
 * TRANSLATION_IMPORT_MAX_UNPACKED bytes once unpacked, and every XML part well-formed (which
 * also rejects invalid UTF-8). PhpSpreadsheet silently treats a broken part as empty, so this
 * is what stops a damaged file from being read as a file of empty cells.
 * Returns null when the package is fine, else the reason to reject it.
 */
function translationImportCheckPackage(string $path): ?string {
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::RDONLY) !== true) return 'This file is not an .xlsx workbook';
    $previous = libxml_use_internal_errors(true);
    try {
        $total = 0;
        $parts = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $stat = $zip->statIndex($i);
            if ($stat === false) return 'This file is not an .xlsx workbook';
            $total += $stat['size'];
            if (preg_match('/\.(xml|rels)$/i', $stat['name'])) $parts[] = $stat['name'];
        }
        if ($total > TRANSLATION_IMPORT_MAX_UNPACKED) return 'This file is too large once unpacked';
        foreach ($parts as $name) {
            $xml = $zip->getFromName($name);
            if (!is_string($xml)) return 'This file is damaged';
            libxml_clear_errors();
            $reader = new XMLReader();
            if (!$reader->XML($xml, null, LIBXML_NONET)) return 'This file is damaged';
            while ($reader->read());
            $reader->close();
            foreach (libxml_get_errors() as $error) {
                if ($error->level >= LIBXML_ERR_ERROR) return 'This file is damaged or holds text that is not valid UTF-8';
            }
        }
        return null;
    } finally {
        libxml_clear_errors();
        libxml_use_internal_errors($previous);
        $zip->close();
    }
}

function translationImportCapErrors(array $errors): array {
    if (count($errors) <= TRANSLATION_IMPORT_MAX_ERRORS) return $errors;
    $more = count($errors) - TRANSLATION_IMPORT_MAX_ERRORS;
    return array_merge(array_slice($errors, 0, TRANSLATION_IMPORT_MAX_ERRORS), ["... and $more more errors"]);
}

/**
 * Reads the Translations sheet of an export workbook. Returns ['rows' => [['row' => <sheet row>,
 * 'id' => int, 'langs' => [<code> => ['name' => string, 'slug' => string, 'description' =>
 * string]]], ...], 'errors' => string[], 'exportedAt' => ?int]. "exportedAt" is the Unix time
 * of meta B3, null when the file has none (exported before it was added). On any error "rows" is
 * empty and nothing may be imported. Rejected: not an .xlsx, a missing or different hidden meta
 * sheet (entity, format 1, an export time that is not one written by the export),
 * a missing column, a language that is not in $languages, more than $maxRows rows, any formula
 * cell, any text that is not valid UTF-8, a missing, non-numeric, non-positive or repeated id.
 * A language whose columns are all absent is not read. Fully empty rows are ignored. Messages
 * contain raw cell text (always valid UTF-8): escape them before inserting into HTML.
 * With $readEnglish, each row also holds 'english' => ['name' => string, 'description' =>
 * string] (description '' for categories and groups): the raw English cells, not checked here
 * (translationImportPlan() checks the ones that would change).
 *
 * @param string[] $languages Configured language codes
 */
function translationReadWorkbook(string $path, string $entity, array $languages, int $maxRows = TRANSLATION_IMPORT_MAX_ROWS, bool $readEnglish = false): array {
    $fail = fn(array $errors) => ['rows' => [], 'errors' => translationImportCapErrors($errors), 'exportedAt' => null];
    $hasDescription = translationEntity($entity)['hasDescription'];
    $languages = array_values(array_map('strval', $languages));
    $tooManyRows = "The sheet has more than $maxRows rows: split it into several files";

    try {
        $problem = translationImportCheckPackage($path);
        if ($problem !== null) return $fail([$problem]);

        $reader = IOFactory::createReaderForFile($path);
        if (!$reader instanceof Xlsx) return $fail(['This file is not an .xlsx workbook']);
        $info = [];
        foreach ($reader->listWorksheetInfo($path) as $sheetInfo) $info[$sheetInfo['worksheetName']] = $sheetInfo;
        if (!isset($info['meta'])) return $fail(['This file is not a translations export: its hidden "meta" sheet is missing']);
        if (!isset($info['Translations'])) return $fail(['This file is not a translations export: its "Translations" sheet is missing']);
        // The sheet info is only a hint (a crafted file can misreport it, and formatted empty rows
        // count): the read filter is what bounds memory, the row check after loading what limits rows
        if ((int)$info['Translations']['totalColumns'] > TRANSLATION_IMPORT_MAX_COLUMNS || (int)$info['meta']['totalColumns'] > TRANSLATION_IMPORT_MAX_COLUMNS) {
            return $fail(['The sheet has too many columns or rows']);
        }

        $reader->setReadFilter(new TranslationImportReadFilter($maxRows));
        $reader->setReadDataOnly(true);
        $reader->setReadEmptyCells(false);
        $reader->setLoadSheetsOnly(['Translations', 'meta']);
        $book = $reader->load($path);
    } catch (\Throwable $e) {
        return $fail(['This file could not be read as an .xlsx workbook']);
    }
    $sheet = $book->getSheetByName('Translations');
    $meta = $book->getSheetByName('meta');
    if ($sheet === null || $meta === null) return $fail(['This file is not a translations export']);

    // No formula and only valid UTF-8, in every loaded cell, before any cell text is used
    $errors = [];
    foreach ([$sheet, $meta] as $scanned) {
        foreach ($scanned->getCoordinates() as $coordinate) {
            $cell = $scanned->getCell($coordinate);
            $where = ($scanned === $meta ? 'meta sheet, cell ' : 'Cell ') . $coordinate;
            if ($cell->getDataType() === DataType::TYPE_FORMULA) {
                $errors[] = "$where contains a formula: formulas are not accepted, type the text instead";
                continue;
            }
            [$column, $row] = Coordinate::indexesFromString($coordinate);
            if (!mb_check_encoding(translationImportCellText($scanned, $column, $row), 'UTF-8')) $errors[] = "$where is not valid text (UTF-8)";
        }
    }
    if ($errors) return $fail($errors);

    // Hidden meta sheet: entity in A1/B1, format in A2/B2, export time in A3/B3
    if (trim(translationImportCellText($meta, 1, 1)) !== 'entity' || trim(translationImportCellText($meta, 1, 2)) !== 'format') {
        return $fail(['This file is not a translations export: its "meta" sheet is not recognised']);
    }
    $fileEntity = trim(translationImportCellText($meta, 2, 1));
    if ($fileEntity !== $entity) {
        $label = in_array($fileEntity, ['assetTypes', 'assetCategories', 'assetCategoriesGroups'], true) ? translationImportLabel($fileEntity) : '"' . $fileEntity . '"';
        return $fail(["This file holds $label, not " . translationImportLabel($entity) . ': import it on the matching tab']);
    }
    $format = trim(translationImportCellText($meta, 2, 2));
    if ($format !== TRANSLATION_WORKBOOK_FORMAT) {
        return $fail(["This file uses format \"$format\"; only format " . TRANSLATION_WORKBOOK_FORMAT . ' can be imported: export a new file']);
    }
    // Export time in B3 (absent from files exported before it was added: those are not checked)
    $exportedText = trim(translationImportCellText($meta, 2, 3));
    $exportedAt = null;
    if ($exportedText !== '') {
        $exportedAt = translationImportParseTime($exportedText);
        if ($exportedAt === null) return $fail(['This file\'s export time is not recognised: export a new file']);
    }

    // Header row: columns are found by name, so their order does not matter; other columns are ignored
    $lastColumn = min(Coordinate::columnIndexFromString($sheet->getHighestDataColumn()), TRANSLATION_IMPORT_MAX_COLUMNS);
    $columns = [];
    for ($c = 1; $c <= $lastColumn; $c++) {
        $header = trim(translationImportCellText($sheet, $c, 1));
        if ($header === '') continue;
        // The language part is read in either case (the export writes name_FR, older files name_fr)
        // and shown in upper case in messages
        // The English columns are "English name" and "English description"; "EN name" and "EN description" are accepted too
        if (preg_match('/^(?:en|english) (name|description)$/i', $header, $em)) $header = 'English ' . strtolower($em[1]);
        elseif (preg_match('/^(name|slug|description)_(.+)$/i', $header, $hm)) $header = strtolower($hm[1]) . '_' . strtoupper($hm[2]);
        if (isset($columns[$header])) { $errors[] = "Column \"$header\" appears more than once"; continue; }
        $columns[$header] = $c;
    }
    foreach (translationWorkbookHeaders($entity, []) as $header) {
        if (!isset($columns[$header])) $errors[] = "Missing column \"$header\"";
    }
    $fields = $hasDescription ? ['name', 'slug', 'description'] : ['name', 'slug'];
    $groups = [];
    foreach ($columns as $header => $c) {
        if (!preg_match('/^(name|slug|description)_(.*)$/', $header, $m)) continue;
        $code = strtolower($m[2]);
        if (!in_array($code, $languages, true)) { $errors[] = "Column \"$header\": language \"" . strtoupper($m[2]) . "\" is not configured"; continue; }
        if (!in_array($m[1], $fields, true)) { $errors[] = "Column \"$header\" is not expected for " . translationImportLabel($entity); continue; }
        $groups[$code][$m[1]] = $c;
    }
    foreach ($groups as $code => $group) {
        foreach ($fields as $field) if (!isset($group[$field])) $errors[] = "Missing column \"{$field}_" . strtoupper($code) . "\"";
    }
    if (!$groups && !$errors) $errors[] = 'No translation columns found (name_<language>, slug_<language>)';
    if ($errors) return $fail($errors);
    // Columns in the configured order
    $groups = array_filter(array_replace(array_fill_keys($languages, null), $groups));

    // Only rows up to limit + 2 were loaded; a row with content beyond the limit is an error, a
    // formatted but empty one is not
    $lastRow = $sheet->getHighestDataRow();
    $readColumns = array_merge([$columns['id']], ...array_values(array_map('array_values', $groups)));

    $rows = [];
    $seen = [];
    for ($r = 2; $r <= $lastRow; $r++) {
        // The cells that are read must be storable (checked on the decoded text, before the
        // emptiness test: a lone control character would otherwise look like an empty cell)
        $badCell = false;
        foreach ($readColumns as $c) {
            $problem = translationImportBadText(translationImportCellText($sheet, $c, $r));
            if ($problem !== null) { $errors[] = 'Cell ' . Coordinate::stringFromColumnIndex($c) . $r . " $problem"; $badCell = true; }
        }
        if ($badCell) continue;

        $empty = true;
        for ($c = 1; $c <= $lastColumn && $empty; $c++) {
            if (trim(translationImportCellText($sheet, $c, $r)) !== '') $empty = false;
        }
        if ($empty) continue;
        if ($r - 1 > $maxRows) return $fail([$tooManyRows]);

        $idText = trim(translationImportCellText($sheet, $columns['id'], $r));
        if ($idText === '') { $errors[] = "Row $r: the id is missing"; continue; }
        if (!preg_match('/^[0-9]{1,10}$/', $idText) || (int)$idText < 1) {
            $shown = mb_strlen($idText) > 40 ? mb_substr($idText, 0, 40) . '...' : $idText;
            $errors[] = "Row $r: id \"$shown\" is not a positive whole number";
            continue;
        }
        $id = (int)$idText;
        if (isset($seen[$id])) { $errors[] = "Row $r: id $id appears more than once (also on row {$seen[$id]})"; continue; }
        $seen[$id] = $r;

        $langs = [];
        foreach ($groups as $code => $group) {
            $cells = ['name' => '', 'slug' => '', 'description' => ''];
            foreach ($group as $field => $c) $cells[$field] = translationImportCellText($sheet, $c, $r);
            $langs[$code] = $cells;
        }
        $sheetRow = ['row' => $r, 'id' => $id, 'langs' => $langs];
        if ($readEnglish) {
            $sheetRow['english'] = [
                'name' => translationImportCellText($sheet, $columns['English name'], $r),
                'description' => $hasDescription ? translationImportCellText($sheet, $columns['English description'], $r) : '',
            ];
        }
        $rows[] = $sheetRow;
    }
    if ($errors) return $fail($errors);
    return ['rows' => $rows, 'errors' => [], 'exportedAt' => $exportedAt];
}

/** Unix time of an export time written by translationWorkbookTime(), or null when it is not one. */
function translationImportParseTime(string $text): ?int {
    $time = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i:s\Z', $text, new DateTimeZone('UTC'));
    // The round trip rejects overflowing dates such as month 13, which the parser would roll over
    if ($time === false || $time->format('Y-m-d\TH:i:s\Z') !== $text) return null;
    return $time->getTimestamp();
}

/** A text for a preview line: runs of whitespace (newlines too) become one space, cut after $max characters. */
function translationImportShorten(string $text, int $max = TRANSLATION_IMPORT_PREVIEW_CHARS): string {
    $flat = preg_replace('/\s+/u', ' ', trim($text)) ?? trim($text);
    return mb_strlen($flat) > $max ? mb_substr($flat, 0, $max) . '...' : $flat;
}

/** English text as compared and stored by the import: trimmed, CRLF as LF (like the source hash). */
function translationImportEnglishText(string $text): string {
    return trim(str_replace("\r\n", "\n", $text));
}

/**
 * The English changes one sheet row asks for (import option updateEnglish). Returns ['changes' =>
 * [<field> => ['old' => stored text, 'new' => sheet text], ...], 'errors' => string[], 'warnings'
 * => string[]]. Name and (asset types) description compare as translationImportEnglishText().
 * An empty name is an error; an empty description keeps the stored one (a warning). Only text
 * that would change is checked: a name longer than the entity's column, a description over
 * ASSET_DESCRIPTION_MAX (error) or not in the ## format (warnings), characters that cannot be
 * stored (error). A change to a shared parent needs $canEditShared; a parent owned by another
 * business than $instanceId (when given) is never changed. With an error, no change is returned.
 */
function translationImportEnglishPlan(string $entity, array $sheetRow, array $parent, bool $canEditShared, ?int $instanceId): array {
    $e = translationEntity($entity);
    $n = (int)$sheetRow['row'];
    $labels = ['name' => 'English name'];
    if ($e['hasDescription']) $labels['description'] = 'English description';
    $candidates = [];
    $warnings = [];
    foreach ($labels as $field => $label) {
        $new = translationImportEnglishText((string)($sheetRow['english'][$field] ?? ''));
        $old = (string)($parent[$field] ?? '');
        if ($new === translationImportEnglishText($old)) continue;
        if ($new === '' && $field === 'description') {
            $warnings[] = "Row $n: English description is empty in the sheet: the stored description is kept";
            continue;
        }
        $candidates[$field] = ['old' => $old, 'new' => $new];
    }
    $none = ['changes' => [], 'errors' => [], 'warnings' => $warnings];
    if (!$candidates) return $none;

    $owner = $parent['instances_id'] ?? null;
    if ($owner !== null && $instanceId !== null && (int)$owner !== $instanceId) {
        return ['errors' => ["Row $n: id {$parent['id']} is not available to you"]] + $none;
    }
    if ($owner === null && !$canEditShared) {
        return ['errors' => ["Row $n: id {$parent['id']} is shared by all businesses: its English text can only be changed with the permission to edit any asset type"]] + $none;
    }
    $errors = [];
    foreach ($candidates as $field => $change) {
        $label = $labels[$field];
        if ($field === 'name') {
            if ($change['new'] === '') { $errors[] = "Row $n: $label is empty: a name cannot be removed"; continue; }
            if (mb_strlen($change['new']) > $e['nameMax']) { $errors[] = "Row $n: $label is too long (maximum {$e['nameMax']} characters)"; continue; }
        } else {
            $check = assetDescriptionSaveCheck($change['new']);
            if ($check['error'] !== null) { $errors[] = "Row $n: $label: {$check['error']}"; continue; }
            foreach ($check['warnings'] as $warning) $warnings[] = "Row $n: $label: $warning";
        }
        $problem = translationImportBadText($change['new']);
        if ($problem !== null) $errors[] = "Row $n: $label $problem";
    }
    if ($errors) return ['changes' => [], 'errors' => $errors, 'warnings' => $warnings];
    return ['changes' => $candidates, 'errors' => [], 'warnings' => $warnings];
}

/**
 * Plans an import without writing anything. Returns ['summary' => [new, updated, unchanged,
 * skipped, slugChanges, errors], 'lines' => [['row', 'id', 'language', 'type', 'message'], ...],
 * 'writes' => [['parentId', 'language', 'clean', 'sourceHash'], ...], 'slugChanges' => [['id',
 * 'language', 'old', 'new'], ...]] (one per slugChange line, for the audit log), 'englishWrites'
 * => [['parentId', 'changes' => [<field> => ['old', 'new']]], ...] (empty unless the option
 * updateEnglish is on). Line types:
 * new, updated, unchanged, skipped (all cells empty), slugChange (an extra line next to
 * "updated"), error; the summary counts the lines. Only "new" and "updated" produce a write, holding only the
 * non-empty fields, so an empty cell never wipes a stored value. A name equal to the English
 * name on its own, for a language with no stored row, is a skipped pre-fill, unless
 * $options['acceptEnglishNames'] is set (then it is written like any name). A write whose only
 * change is the slug carries the stored sourceHash, any other write the current one. An id missing from
 * $parentsById is reported as not available, whatever the reason. A language with an error
 * is not written; the other languages of the row are. Writes with a supplied slug come first,
 * so a slug proposed on insert can never take one of them. Messages contain raw sheet text.
 * Stale file: with $options['exportedAt'] (the file's export time), a language that would be
 * updated although its stored row changed after that time (stored "<t>_updatedUnix" later) is an
 * error instead, so an older file never overwrites newer work. Identical values stay
 * "unchanged". Without an export time (older files) nothing is checked.
 * English text: with $options['updateEnglish'], rows read with their English cells are compared
 * with the parent (translationImportEnglishPlan()): each change is an "englishChange" line and
 * an englishWrites entry, format problems are "warning" lines, and the summary also counts
 * englishChanges and warnings. A parent whose English changes has its translations written
 * against the new English: a new or changed translation gets the new hash; a kept one (unchanged,
 * or only its slug changed) gets it only when it was up to date, and a stale one stays stale;
 * languages not in the sheet keep their hash and so become stale. The pre-fill skip then also
 * recognises the new English name. Off (the default), the English cells are ignored.
 *
 * @param array $sheetRows translationReadWorkbook()['rows']
 * @param array $parentsById Normalised translationParents() rows keyed by id (the user's scope)
 * @param array $existingByParent translationRows() output for those ids: [parentId][language] => raw row
 * @param string[] $languages Configured language codes
 * @param callable $takenSlugs function(string $entity, string $language, int $parentId): string[]
 * @param array $options exportedAt: ?int, Unix time of the file's export (translationReadWorkbook());
 *        acceptEnglishNames: bool, write names equal to English instead of skipping them (default off);
 *        updateEnglish: bool, plan English changes (default off); canEditShared: bool, the user may
 *        change shared parents (default off); instanceId: ?int, the user's business
 */
function translationImportPlan(string $entity, array $sheetRows, array $parentsById, array $existingByParent, array $languages, callable $takenSlugs, array $options = []): array {
    $e = translationEntity($entity);
    $t = $e['transTable'];
    $exportedAt = isset($options['exportedAt']) ? (int)$options['exportedAt'] : null;
    $acceptEnglishNames = !empty($options['acceptEnglishNames']);
    $updateEnglish = !empty($options['updateEnglish']);
    $canEditShared = !empty($options['canEditShared']);
    $instanceId = isset($options['instanceId']) ? (int)$options['instanceId'] : null;
    $englishWrites = [];
    $lines = [];
    $withSlug = [];
    $withoutSlug = [];
    $assigned = [];
    $slugChanges = [];
    $line = function (array $row, ?string $language, string $type, string $message = '') use (&$lines) {
        $lines[] = ['row' => (int)$row['row'], 'id' => (int)$row['id'], 'language' => $language, 'type' => $type, 'message' => $message];
    };

    foreach ($sheetRows as $row) {
        $id = (int)$row['id'];
        $parent = $parentsById[$id] ?? null;
        if ($parent === null) {
            $line($row, null, 'error', "Row {$row['row']}: id $id is not available to you");
            continue;
        }
        // English changes first: the row's translations are then planned against the new English
        $oldHash = $newHash = $newName = null;
        if ($updateEnglish && isset($row['english'])) {
            $english = translationImportEnglishPlan($entity, $row, $parent, $canEditShared, $instanceId);
            foreach ($english['errors'] as $message) $line($row, null, 'error', $message);
            foreach ($english['changes'] as $field => $change) {
                $label = $field === 'name' ? 'English name' : 'English description';
                $line($row, null, 'englishChange', "$label: \"" . translationImportShorten($change['old']) . '" -> "' . translationImportShorten($change['new']) . '"');
            }
            foreach ($english['warnings'] as $message) $line($row, null, 'warning', $message);
            if ($english['changes']) {
                $englishWrites[] = ['parentId' => $id, 'changes' => $english['changes']];
                $newParent = $parent;
                foreach ($english['changes'] as $field => $change) $newParent[$field] = $change['new'];
                $oldHash = translationSource($entity, $parent);
                $newHash = translationSource($entity, $newParent);
                $newName = $newParent['name'];
            }
        }
        foreach ($row['langs'] as $language => $cells) {
            $language = (string)$language;
            if (!in_array($language, $languages, true)) {
                $line($row, $language, 'error', "Language \"" . strtoupper($language) . "\" is not configured");
                continue;
            }
            $checked = validateTranslationRow($cells, $e['hasDescription']);
            if ($checked['errors']) {
                foreach ($checked['errors'] as $message) $line($row, $language, 'error', $message);
                continue;
            }
            $clean = $checked['clean'];
            if (!$clean) {
                $line($row, $language, 'skipped', 'Empty: nothing to import');
                continue;
            }

            $stored = $existingByParent[$id][$language] ?? null;
            // The export pre-fills name_<code> with the English name: alone (no slug, no description)
            // on a language with no stored row it is an untouched pre-fill, not a translation,
            // unless the user explicitly accepts names equal to English
            $englishNames = $newName === null ? [trim((string)$parent['name'])] : [trim((string)$parent['name']), trim($newName)];
            if (!$acceptEnglishNames && $stored === null && array_keys($clean) === ['name'] && in_array(trim($clean['name']), $englishNames, true)) {
                $line($row, $language, 'skipped', "Row {$row['row']}, " . strtoupper($language) . ": name is the English name with no slug or description: not imported");
                continue;
            }
            $storedSlug = $stored === null ? '' : (string)($stored["{$t}_slug"] ?? '');
            $slugChanged = isset($clean['slug']) && $clean['slug'] !== $storedSlug;
            if ($slugChanged) {
                // Groups and asset types: one scope per language; categories: per group
                $scope = $language . '|' . ($entity === 'assetCategories' ? 'group:' . ($parent['parentId'] ?? 'none') : 'all');
                if (isset($assigned[$scope][$clean['slug']]) || in_array($clean['slug'], $takenSlugs($entity, $language, $id), true)) {
                    $line($row, $language, 'error', "Slug \"{$clean['slug']}\" is already in use in language " . strtoupper($language));
                    continue;
                }
            }

            $changed = [];
            if ($stored !== null) {
                foreach ($clean as $field => $value) {
                    if ($value !== (string)($stored["{$t}_$field"] ?? '')) $changed[] = $field;
                }
            }
            $type = $stored === null ? 'new' : ($changed ? 'updated' : 'unchanged');
            if ($type === 'updated' && $exportedAt !== null && isset($stored["{$t}_updatedUnix"]) && (int)$stored["{$t}_updatedUnix"] > $exportedAt) {
                $line($row, $language, 'error', "Row {$row['row']}, " . strtoupper($language) . ": changed since this file was exported (export the sheet again)");
                continue;
            }
            $storedHash = $stored === null ? '' : (string)($stored["{$t}_sourceHash"] ?? '');
            // English changing: a kept translation that was up to date follows the new English
            $follows = $newHash !== null && $storedHash === $oldHash;
            $message = $type === 'updated' ? 'Changed: ' . implode(', ', $changed) : ($type === 'unchanged' && $follows ? 'Kept as the translation of the new English' : '');
            $line($row, $language, $type, $message);
            if ($type === 'unchanged') {
                if ($follows) $withoutSlug[] = ['parentId' => $id, 'language' => $language, 'clean' => [], 'sourceHash' => $newHash];
                continue;
            }
            if ($slugChanged && $storedSlug !== '') {
                $line($row, $language, 'slugChange', "Slug changes from \"$storedSlug\" to \"{$clean['slug']}\"");
                $slugChanges[] = ['id' => $id, 'language' => $language, 'old' => $storedSlug, 'new' => $clean['slug']];
            }
            if ($slugChanged) $assigned[$scope][$clean['slug']] = true;

            // A slug-only edit says nothing about the English text: a stale translation stays stale
            $sourceHash = translationSource($entity, $parent);
            if ($stored !== null && $changed === ['slug'] && $storedHash !== '') {
                $sourceHash = $storedHash;
            }
            // With the English changing, a new or changed translation is one of the new English
            if ($newHash !== null && ($changed !== ['slug'] || $follows)) $sourceHash = $newHash;
            $write = ['parentId' => $id, 'language' => $language, 'clean' => $clean, 'sourceHash' => $sourceHash];
            if (isset($clean['slug'])) $withSlug[] = $write;
            else $withoutSlug[] = $write;
        }
    }

    $summary = ['new' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'slugChanges' => 0, 'errors' => 0];
    $keys = ['new' => 'new', 'updated' => 'updated', 'unchanged' => 'unchanged', 'skipped' => 'skipped', 'slugChange' => 'slugChanges', 'error' => 'errors'];
    if ($updateEnglish) {
        $summary += ['englishChanges' => 0, 'warnings' => 0];
        $keys += ['englishChange' => 'englishChanges', 'warning' => 'warnings'];
    }
    foreach ($lines as $l) $summary[$keys[$l['type']]]++;
    return ['summary' => $summary, 'lines' => $lines, 'writes' => array_merge($withSlug, $withoutSlug), 'slugChanges' => $slugChanges, 'englishWrites' => $englishWrites];
}
