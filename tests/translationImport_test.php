<?php
require __DIR__ . '/../vendor/autoload.php';
require_once __DIR__ . '/../src/common/libs/bCMS/translationImport.php';

use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Spreadsheet;

function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . " (expected " . json_encode($expected) . ")\n"; exit(1); }
}
function hasError(array $errors, string $needle): bool {
    foreach ($errors as $e) { if (str_contains($e, $needle)) return true; }
    return false;
}

$tempFiles = [];
register_shutdown_function(function () use (&$tempFiles) { foreach ($tempFiles as $f) @unlink($f); });
function tempPath(string $suffix = '.xlsx'): string {
    global $tempFiles;
    $path = sys_get_temp_dir() . '/ti_' . bin2hex(random_bytes(6)) . $suffix;
    $tempFiles[] = $path;
    return $path;
}
function save(Spreadsheet $book): string {
    $path = tempPath();
    IOFactory::createWriter($book, 'Xlsx')->save($path);
    return $path;
}

$fr = ['code' => 'fr', 'required' => true];
$de = ['code' => 'de', 'required' => false];
$it = ['code' => 'it', 'required' => false];
$codes = ['fr', 'de'];
$t = 'assetTypesTranslations';
$typeParents = [
    ['id' => 7, 'name' => 'Lens', 'slug' => 'Lens', 'description' => 'Desc', 'instances_id' => 1, 'parentId' => 3],
    ['id' => 9, 'name' => 'Cable', 'slug' => 'Cable', 'description' => '', 'instances_id' => null, 'parentId' => 3],
];
$typeRows = [9 => ['fr' => ["{$t}_name" => 'Câble é', "{$t}_slug" => 'cable', "{$t}_description" => "- élément"]]];
$typeBook = fn() => buildTranslationWorkbook('assetTypes', $typeParents, $typeRows, [$fr, $de]);

// ---------- Reader ----------

// Valid round trip
$r = translationReadWorkbook(save($typeBook()), 'assetTypes', $codes);
check('valid no errors', [], $r['errors']);
check('valid rows', [
    ['row' => 2, 'id' => 7, 'langs' => [
        'fr' => ['name' => 'Lens', 'slug' => 'Lens', 'description' => ''],
        'de' => ['name' => 'Lens', 'slug' => 'Lens', 'description' => ''],
    ]],
    ['row' => 3, 'id' => 9, 'langs' => [
        'fr' => ['name' => 'Câble é', 'slug' => 'cable', 'description' => '- élément'],
        'de' => ['name' => 'Cable', 'slug' => 'Cable', 'description' => ''],
    ]],
], $r['rows']);

// Categories carry an empty description
$catBook = buildTranslationWorkbook('assetCategories', [['id' => 4, 'name' => 'Light', 'instances_id' => 1, 'parentId' => 2]], [], [$fr]);
$r = translationReadWorkbook(save($catBook), 'assetCategories', $codes);
check('categories no errors', [], $r['errors']);
check('categories rows', [['row' => 2, 'id' => 4, 'langs' => ['fr' => ['name' => 'Light', 'slug' => 'Light', 'description' => '']]]], $r['rows']);

// A language group absent from the sheet is not read
$r = translationReadWorkbook(save(buildTranslationWorkbook('assetTypes', $typeParents, $typeRows, [$de])), 'assetTypes', $codes);
check('absent group no errors', [], $r['errors']);
check('absent group only de', ['de'], array_keys($r['rows'][0]['langs']));

// A language in the sheet that is not configured is rejected
$r = translationReadWorkbook(save(buildTranslationWorkbook('assetTypes', $typeParents, [], [$fr, $it])), 'assetTypes', $codes);
check('unconfigured language error', true, hasError($r['errors'], '"IT"'));
check('unconfigured language no rows', [], $r['rows']);

// No language columns at all
$book = buildTranslationWorkbook('assetTypes', $typeParents, [], []);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('no language columns error', true, hasError($r['errors'], 'No translation columns'));
check('no language columns rows', [], $r['rows']);

// Meta sheet missing
$book = $typeBook();
$book->removeSheetByIndex($book->getIndex($book->getSheetByName('meta')));
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('meta missing error', true, hasError($r['errors'], '"meta" sheet is missing'));
check('meta missing rows', [], $r['rows']);

// Wrong entity
$r = translationReadWorkbook(save($catBook), 'assetTypes', $codes);
check('wrong entity error', true, hasError($r['errors'], 'holds categories, not asset types'));
check('wrong entity rows', [], $r['rows']);
$r = translationReadWorkbook(save(buildTranslationWorkbook('assetCategoriesGroups', [['id' => 4, 'name' => 'G', 'instances_id' => 1, 'parentId' => null]], [], [$fr])), 'assetCategories', $codes);
check('groups file as categories rejected', true, hasError($r['errors'], 'holds groups, not categories'));

// Wrong format
$book = $typeBook();
$book->getSheetByName('meta')->setCellValueExplicit('B2', '2', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('wrong format error', true, hasError($r['errors'], 'format "2"'));
check('wrong format rows', [], $r['rows']);

// Missing expected header
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('D1', 'Notes', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('missing header error', true, hasError($r['errors'], 'English description'));
check('missing header rows', [], $r['rows']);
// Files exported before the English slug column existed are still accepted
$book = $typeBook();
$book->getSheetByName('Translations')->removeColumn('C');
check('fixture without English slug', 'English description', $book->getSheetByName('Translations')->getCell('C1')->getValue());
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('no English slug column accepted', [], $r['errors']);
check('no English slug column rows', 2, count($r['rows']));
check('no English slug column languages read', 'Câble é', $r['rows'][1]['langs']['fr']['name']);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes, TRANSLATION_IMPORT_MAX_ROWS, true);
check('no English slug column: slug is null', ['name' => 'Lens', 'slug' => null, 'description' => 'Desc'], $r['rows'][0]['english']);
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('F1', 'slugfr', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('partial language group error', true, hasError($r['errors'], 'slug_FR'));
check('partial language group rows', [], $r['rows']);
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('H1', 'name_fr', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('duplicate column error (lower case copy of an upper case header)', true, hasError($r['errors'], 'name_FR'));
check('duplicate column rows', [], $r['rows']);
$book = buildTranslationWorkbook('assetCategories', [['id' => 4, 'name' => 'Light', 'instances_id' => 1, 'parentId' => 2]], [], [$fr]);
$book->getSheetByName('Translations')->setCellValueExplicit('F1', 'description_fr', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetCategories', $codes);
check('description column on categories rejected', true, hasError($r['errors'], '"description_FR" is not expected'));

// Header case: the export writes name_FR, files with name_fr (older exports) still read
$book = $typeBook();
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('upper case language headers read', [], $r['errors']);
$book = $typeBook();
foreach (['E1' => 'name_fr', 'F1' => 'slug_fr', 'G1' => 'description_fr'] as $cell => $header) $book->getSheetByName('Translations')->setCellValueExplicit($cell, $header, DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('lower case language headers still read', [], $r['errors']);

// English column names: the export writes English name / English slug / English description; EN name / EN slug / EN description read too
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('B1', 'EN name', DataType::TYPE_STRING);
$book->getSheetByName('Translations')->setCellValueExplicit('C1', 'EN Slug', DataType::TYPE_STRING);
$book->getSheetByName('Translations')->setCellValueExplicit('D1', 'en description', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes, TRANSLATION_IMPORT_MAX_ROWS, true);
check('EN column names read', [], $r['errors']);
check('EN column names english', ['name' => 'Lens', 'slug' => 'Lens', 'description' => 'Desc'], $r['rows'][0]['english']);

// Formula cell (never evaluated)
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValue('E2', '=1+1');
check('fixture is a formula', DataType::TYPE_FORMULA, $book->getSheetByName('Translations')->getCell('E2')->getDataType());
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('formula error', true, hasError($r['errors'], 'Cell E2 contains a formula: formulas are not accepted, type the text instead'));
check('formula rows', [], $r['rows']);
$book = $typeBook();
$book->getSheetByName('meta')->setCellValue('C1', '=1+1');
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('formula in meta rejected', true, hasError($r['errors'], 'meta sheet, cell C1 contains a formula'));

// Invalid UTF-8 inside a cell (patched into the shared strings)
$path = save($typeBook());
$zip = new ZipArchive();
$zip->open($path);
$xml = $zip->getFromName('xl/sharedStrings.xml');
check('fixture has shared strings', true, is_string($xml) && str_contains($xml, 'Lens'));
$zip->addFromString('xl/sharedStrings.xml', str_replace('Lens', "Le\xC3\x28ns", $xml));
$zip->close();
$r = translationReadWorkbook($path, 'assetTypes', $codes);
check('invalid UTF-8 error', true, hasError($r['errors'], 'UTF-8'));
check('invalid UTF-8 rows', [], $r['rows']);

// Too large once unpacked (zip bomb guard): a valid export padded with 21 MB of zeros
$path = save($typeBook());
$zip = new ZipArchive();
$zip->open($path);
$zip->addFromString('xl/padding.bin', str_repeat("\0", 21 * 1024 * 1024));
$zip->close();
check('padded file is small', true, filesize($path) < TRANSLATION_IMPORT_MAX_BYTES);
$r = translationReadWorkbook($path, 'assetTypes', $codes);
check('unpacked size error', true, hasError($r['errors'], 'too large once unpacked'));
check('unpacked size rows', [], $r['rows']);

// Row limit
$three = [
    ['id' => 1, 'name' => 'A', 'description' => '', 'instances_id' => 1, 'parentId' => 3],
    ['id' => 2, 'name' => 'B', 'description' => '', 'instances_id' => 1, 'parentId' => 3],
    ['id' => 3, 'name' => 'C', 'description' => '', 'instances_id' => 1, 'parentId' => 3],
];
$path = save(buildTranslationWorkbook('assetTypes', $three, [], [$fr]));
$r = translationReadWorkbook($path, 'assetTypes', $codes, 2);
check('over row limit error', ['The sheet has more than 2 rows: split it into several files'], $r['errors']);
check('over row limit rows', [], $r['rows']);
$r = translationReadWorkbook($path, 'assetTypes', $codes, 3);
check('at row limit ok', [], $r['errors']);
check('at row limit rows', 3, count($r['rows']));

// 4-byte UTF-8 (emoji) in a read cell is rejected, naming the cell: the app connects as utf8mb3
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('E2', "Cam \u{1F4F7}", DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('emoji error', ['Cell E2 contains a character that is not supported (such as an emoji): remove it'], $r['errors']);
check('emoji rows', [], $r['rows']);
// ... also when it only becomes 4 bytes after XML decoding (&#x1F4F7;)
$path = save($typeBook());
$zip = new ZipArchive();
$zip->open($path);
$zip->addFromString('xl/sharedStrings.xml', str_replace('Lens', 'Lens &#x1F4F7;', $zip->getFromName('xl/sharedStrings.xml')));
$zip->close();
$r = translationReadWorkbook($path, 'assetTypes', $codes);
check('emoji entity error', true, hasError($r['errors'], 'contains a character that is not supported'));
check('emoji entity rows', [], $r['rows']);
// ... in a slug and in the id column too
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('F3', "ca\u{1F4F7}ble", DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('emoji in slug error', ['Cell F3 contains a character that is not supported (such as an emoji): remove it'], $r['errors']);
// ... and a control character in a slug
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('F3', "ca\x0Bble", DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('control char in slug error', ['Cell F3 contains a control character (often pasted from Word): remove it'], $r['errors']);
// A column that is never read may hold anything
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('K1', 'Notes', DataType::TYPE_STRING);
$book->getSheetByName('Translations')->setCellValueExplicit('K2', "\u{1F4F7}", DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('unread column emoji ok', [], $r['errors']);

// Control characters other than tab, newline and carriage return are rejected (Word pastes _x000B_)
foreach (["Foo\x0Bbar", "Foo\x01bar", "\x0B"] as $i => $bad) {
    $book = $typeBook();
    $book->getSheetByName('Translations')->setCellValueExplicit('G2', $bad, DataType::TYPE_STRING);
    $r = translationReadWorkbook(save($book), 'assetTypes', $codes);
    check("control char $i error", ['Cell G2 contains a control character (often pasted from Word): remove it'], $r['errors']);
    check("control char $i rows", [], $r['rows']);
}
// Plain accents, a tab and newlines are fine
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('G2', "Câble é\tà\r\n- ü\n- ñ", DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('accents tab newline ok', [], $r['errors']);
check('accents tab newline kept (XML turns CRLF into LF)', "Câble é\tà\n- ü\n- ñ", $r['rows'][0]['langs']['fr']['description']);

// Row limit: a 2,005-row sheet is rejected, and the read filter keeps rows beyond limit + 2 out of memory
$filter = new TranslationImportReadFilter(2000);
check('filter header', true, $filter->readCell('A', 1, 'Translations'));
check('filter last data row', true, $filter->readCell('D', 2001, 'Translations'));
check('filter overflow probe row', true, $filter->readCell('D', 2002, 'Translations'));
check('filter beyond limit', false, $filter->readCell('D', 2003, 'Translations'));
check('filter column limit', false, $filter->readCell('BJ', 2, 'Translations'));
check('filter meta row limit', false, $filter->readCell('A', 60, 'meta'));
$many = [];
for ($i = 1; $i <= 2005; $i++) $many[] = ['id' => $i, 'name' => "T$i", 'description' => '', 'instances_id' => 1, 'parentId' => 3];
$path = save(buildTranslationWorkbook('assetTypes', $many, [], [$fr]));
$r = translationReadWorkbook($path, 'assetTypes', $codes);
check('2005 rows error', ['The sheet has more than 2000 rows: split it into several files'], $r['errors']);
check('2005 rows none read', [], $r['rows']);
check('2005 rows reader never loaded past limit + 2', true, TranslationImportReadFilter::$highestRowRead === 2002);

// Row check after loading: a crafted sheet whose rows the pre-load info does not reveal
$book = buildTranslationWorkbook('assetTypes', $three, [], [$fr]);
$book->getSheetByName('Translations')->setCellValueExplicit('A5', '4', DataType::TYPE_STRING);
$book->getSheetByName('Translations')->setCellValueExplicit('D5', 'Late', DataType::TYPE_STRING);
$path = save($book);
$zip = new ZipArchive();
$zip->open($path);
$sheetName = 'xl/worksheets/sheet1.xml';
$xml = $zip->getFromName($sheetName);
check('fixture sheet xml found', true, is_string($xml) && str_contains($xml, 'r="A5"'));
// Claim the dimension is tiny: totalRows from the sheet info would then say 1
$xml = preg_replace('/<dimension ref="[^"]*"\/>/', '<dimension ref="A1:A1"/>', $xml);
$zip->addFromString($sheetName, $xml);
$zip->close();
$r = translationReadWorkbook($path, 'assetTypes', $codes, 2);
check('crafted sheet row check', ['The sheet has more than 2 rows: split it into several files'], $r['errors']);
// Styled but empty rows past the data do not count
$book = buildTranslationWorkbook('assetTypes', $three, [], [$fr]);
foreach ([5, 6, 4000] as $styledRow) $book->getSheetByName('Translations')->getStyle("A$styledRow:F$styledRow")->getFont()->setBold(true);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes, 3);
check('styled empty rows ignored', [], $r['errors']);
check('styled empty rows rows', 3, count($r['rows']));

// Duplicate id
$book = buildTranslationWorkbook('assetTypes', $three, [], [$fr]);
$book->getSheetByName('Translations')->setCellValueExplicit('A4', '1', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('duplicate id error', true, hasError($r['errors'], 'Row 4'));
check('duplicate id rows', [], $r['rows']);

// Non-numeric and non-positive ids
foreach (['abc', '0', '-3', '1.5', ''] as $bad) {
    $book = buildTranslationWorkbook('assetTypes', $three, [], [$fr]);
    $book->getSheetByName('Translations')->setCellValueExplicit('A3', $bad, DataType::TYPE_STRING);
    $r = translationReadWorkbook(save($book), 'assetTypes', $codes);
    check("bad id '$bad' error", true, hasError($r['errors'], 'Row 3'));
    check("bad id '$bad' rows", [], $r['rows']);
}

// A long id text is cut to 40 characters in the message
$book = buildTranslationWorkbook('assetTypes', $three, [], [$fr]);
$book->getSheetByName('Translations')->setCellValueExplicit('A3', str_repeat('x', 100), DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('long id text truncated', ['Row 3: id "' . str_repeat('x', 40) . '..." is not a positive whole number'], $r['errors']);

// A numeric id cell is accepted; a fully empty row is skipped
$book = buildTranslationWorkbook('assetTypes', $three, [], [$fr]);
$sheet = $book->getSheetByName('Translations');
$sheet->setCellValueExplicit('A2', 1, DataType::TYPE_NUMERIC);
foreach (['A', 'B', 'C', 'D', 'E', 'F', 'G'] as $col) $sheet->setCellValueExplicit($col . '3', '', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('numeric id no errors', [], $r['errors']);
check('numeric id and empty row', [[2, 1], [4, 3]], array_map(fn($row) => [$row['row'], $row['id']], $r['rows']));

// Export time (meta B3): read as a Unix time; files without it (earlier exports) give null
$r = translationReadWorkbook(save(buildTranslationWorkbook('assetTypes', $typeParents, $typeRows, [$fr], '2026-12-07T10:15:30Z')), 'assetTypes', $codes);
check('exported at no errors', [], $r['errors']);
check('exported at read', gmmktime(10, 15, 30, 12, 7, 2026), $r['exportedAt']);
$book = $typeBook();
$book->getSheetByName('meta')->setCellValueExplicit('A3', '', DataType::TYPE_STRING);
$book->getSheetByName('meta')->setCellValueExplicit('B3', '', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('no export time accepted', [], $r['errors']);
check('no export time is null', null, $r['exportedAt']);
check('no export time rows', 2, count($r['rows']));
foreach (['yesterday', '2026-13-45T10:00:00Z', '2026-12-07 10:15:30'] as $bad) {
    $book = $typeBook();
    $book->getSheetByName('meta')->setCellValueExplicit('B3', $bad, DataType::TYPE_STRING);
    $r = translationReadWorkbook(save($book), 'assetTypes', $codes);
    check("bad export time '$bad' error", ['This file\'s export time is not recognised: export a new file'], $r['errors']);
    check("bad export time '$bad' rows", [], $r['rows']);
}

// Not a spreadsheet at all
$path = tempPath();
file_put_contents($path, "id,English name\n1,A\n");
$r = translationReadWorkbook($path, 'assetTypes', $codes);
check('not xlsx error', true, hasError($r['errors'], 'not an .xlsx workbook'));
check('not xlsx rows', [], $r['rows']);
$path = tempPath();
file_put_contents($path, "PK\x03\x04garbage");
$r = translationReadWorkbook($path, 'assetTypes', $codes);
check('broken zip error', ['This file is not an .xlsx workbook'], $r['errors']);

// ---------- Plan ----------

$parentsById = array_column($typeParents, null, 'id');
$existing = [9 => ['fr' => [
    "{$t}_name" => 'Objectif', "{$t}_slug" => 'objectif', "{$t}_description" => 'Texte', "{$t}_sourceHash" => 'old',
]]];
$row = fn(int $n, int $id, array $langs) => ['row' => $n, 'id' => $id, 'langs' => array_map(fn($c) => $c + ['name' => '', 'slug' => '', 'description' => ''], $langs)];
$plan = fn(array $rows, string $entity = 'assetTypes', ?array $parents = null, ?array $stored = null) =>
    translationImportPlan($entity, $rows, $parents ?? $parentsById, $stored ?? $existing, $codes);
$types = fn($p) => array_map(fn($l) => [$l['row'], $l['language'], $l['type']], $p['lines']);
$summary = fn(int $new, int $updated, int $unchanged, int $skipped, int $slugChanges, int $errors) =>
    ['new' => $new, 'updated' => $updated, 'unchanged' => $unchanged, 'skipped' => $skipped, 'slugChanges' => $slugChanges, 'errors' => $errors];
$hash7 = translationSource('assetTypes', $parentsById[7]);
$hash9 = translationSource('assetTypes', $parentsById[9]);

// Id not available
$p = $plan([$row(5, 99, ['fr' => ['name' => 'X']])]);
check('unavailable line', [['row' => 5, 'id' => 99, 'language' => null, 'type' => 'error', 'message' => 'Row 5: id 99 is not available to you']], $p['lines']);
check('unavailable no writes', [], $p['writes']);
check('unavailable summary', $summary(0, 0, 0, 0, 0, 1), $p['summary']);

// Valid new row (its empty slug is copied from the translated name); a name equal to the English
// name alone is an untouched pre-fill and not imported
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Objectif 50 mm'], 'de' => ['name' => 'Lens']])]);
check('new lines', [[2, 'fr', 'new'], [2, 'de', 'skipped']], $types($p));
check('new writes', [
    ['parentId' => 7, 'language' => 'fr', 'clean' => ['name' => 'Objectif 50 mm', 'slug' => 'Objectif 50 mm'], 'sourceHash' => $hash7],
], $p['writes']);
check('prefill message', 'Row 2, DE: name and slug are the pre-filled English name: not imported', $p['lines'][1]['message']);
check('new summary', $summary(1, 0, 0, 1, 0, 0), $p['summary']);
// A new row without a name is stored with the English name, and takes it as its slug
$p = $plan([$row(2, 7, ['de' => ['description' => "## Description\nEin Text"]])]);
check('new without name copies the English name', [['parentId' => 7, 'language' => 'de', 'clean' => ['slug' => 'Lens', 'description' => "## Description\nEin Text"], 'sourceHash' => $hash7]], $p['writes']);
// A supplied slug on a new row is stored as typed (trimmed), free text
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Appareils photo', 'slug' => ' Appareils photo / Caméras ']])]);
check('new free text slug', [['parentId' => 7, 'language' => 'fr', 'clean' => ['name' => 'Appareils photo', 'slug' => 'Appareils photo / Caméras'], 'sourceHash' => $hash7]], $p['writes']);
// An existing row whose slug cell is empty keeps its stored slug (frozen): no slug in the write
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif nouveau']])]);
check('existing row keeps its slug', [['parentId' => 9, 'language' => 'fr', 'clean' => ['name' => 'Objectif nouveau'], 'sourceHash' => $hash9]], $p['writes']);
// ... also when the cell only differs by surrounding spaces
$p = $plan([$row(2, 7, ['fr' => ['name' => '  Lens '], 'de' => ['name' => 'Lens']])]);
check('prefill trimmed', [[2, 'fr', 'skipped'], [2, 'de', 'skipped']], $types($p));
check('prefill no writes', [], $p['writes']);
// The export also pre-fills the slug with the name: name and slug both equal to the English name is still untouched
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Lens', 'slug' => 'Lens'], 'de' => ['name' => ' Lens ', 'slug' => 'lens ']])]);
check('prefill with copied slug lines', [[2, 'fr', 'skipped'], [2, 'de', 'new']], $types($p));
check('prefill with copied slug writes only the typed one', [['parentId' => 7, 'language' => 'de', 'clean' => ['name' => 'Lens', 'slug' => 'lens'], 'sourceHash' => $hash7]], $p['writes']);
$p = $plan([$row(2, 7, ['fr' => ['name' => ' Lens ', 'slug' => 'Lens']])]);
check('prefill with copied slug trimmed', [[2, 'fr', 'skipped']], $types($p));
// ... unless names equal to English are accepted explicitly: then it is a translation like any other
$p = translationImportPlan('assetTypes', [$row(2, 7, ['fr' => ['name' => ' Lens'], 'de' => ['name' => 'Linse']])], $parentsById, $existing, $codes, ['acceptEnglishNames' => true]);
check('accept english names lines', [[2, 'fr', 'new'], [2, 'de', 'new']], $types($p));
check('accept english names writes', [
    ['parentId' => 7, 'language' => 'fr', 'clean' => ['name' => 'Lens', 'slug' => 'Lens'], 'sourceHash' => $hash7],
    ['parentId' => 7, 'language' => 'de', 'clean' => ['name' => 'Linse', 'slug' => 'Linse'], 'sourceHash' => $hash7],
], $p['writes']);
$p = translationImportPlan('assetTypes', [$row(2, 7, ['fr' => ['name' => 'Lens']])], $parentsById, $existing, $codes, ['acceptEnglishNames' => false]);
check('accept english names off', [[2, 'fr', 'skipped']], $types($p));
$p = translationImportPlan('assetTypes', [$row(2, 7, ['fr' => ['name' => 'Lens', 'slug' => 'Lens']])], $parentsById, $existing, $codes, ['acceptEnglishNames' => true]);
check('accept english names with copied slug', [['parentId' => 7, 'language' => 'fr', 'clean' => ['name' => 'Lens', 'slug' => 'Lens'], 'sourceHash' => $hash7]], $p['writes']);
// English name with a slug, or with a description, is written
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Lens', 'slug' => 'lens-fr'], 'de' => ['name' => 'Lens', 'description' => 'Ein Text']])]);
check('english name + slug/description lines', [[2, 'fr', 'new'], [2, 'de', 'new']], $types($p));
check('english name + slug/description writes', [
    ['parentId' => 7, 'language' => 'fr', 'clean' => ['name' => 'Lens', 'slug' => 'lens-fr'], 'sourceHash' => $hash7],
    ['parentId' => 7, 'language' => 'de', 'clean' => ['name' => 'Lens', 'slug' => 'Lens', 'description' => 'Ein Text'], 'sourceHash' => $hash7],
], $p['writes']);
// English name only on an existing stored row follows the normal logic
$sameAsEnglish = [9 => ['fr' => ["{$t}_name" => 'Cable', "{$t}_slug" => 'cable', "{$t}_description" => null, "{$t}_sourceHash" => 'old']]];
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Cable']])], 'assetTypes', null, $sameAsEnglish);
check('english name on stored unchanged', [[3, 'fr', 'unchanged']], $types($p));
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Cable']])]);
check('english name on stored updated', [[3, 'fr', 'updated']], $types($p));
check('english name on stored writes', [['parentId' => 9, 'language' => 'fr', 'clean' => ['name' => 'Cable'], 'sourceHash' => $hash9]], $p['writes']);

// Unchanged row
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif', 'description' => 'Texte']])]);
check('unchanged lines', [[3, 'fr', 'unchanged']], $types($p));
check('unchanged no writes', [], $p['writes']);
check('unchanged summary', $summary(0, 0, 1, 0, 0, 0), $p['summary']);

// Updated row: only supplied fields are written, empty cells never produce a field
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif 2', 'slug' => '', 'description' => '']])]);
check('updated lines', [[3, 'fr', 'updated']], $types($p));
check('updated writes', [['parentId' => 9, 'language' => 'fr', 'clean' => ['name' => 'Objectif 2'], 'sourceHash' => $hash9]], $p['writes']);
check('updated summary', $summary(0, 1, 0, 0, 0, 0), $p['summary']);

// Empty cells over an existing translation: skipped, nothing written
$p = $plan([$row(3, 9, ['fr' => ['name' => '  ', 'slug' => '', 'description' => '']])]);
check('skipped lines', [[3, 'fr', 'skipped']], $types($p));
check('skipped no writes', [], $p['writes']);
check('skipped summary', $summary(0, 0, 0, 1, 0, 0), $p['summary']);

// Slug change: written and marked explicitly
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif-neuf']])]);
check('slug change lines', [[3, 'fr', 'updated'], [3, 'fr', 'slugChange']], $types($p));
check('slug change message', true, str_contains($p['lines'][1]['message'], 'objectif') && str_contains($p['lines'][1]['message'], 'objectif-neuf'));
check('slug change writes', [['parentId' => 9, 'language' => 'fr', 'clean' => ['name' => 'Objectif', 'slug' => 'objectif-neuf'], 'sourceHash' => 'old']], $p['writes']);
check('slug change summary', $summary(0, 1, 0, 0, 1, 0), $p['summary']);
check('slug change listed for the audit', [['id' => 9, 'language' => 'fr', 'old' => 'objectif', 'new' => 'objectif-neuf']], $p['slugChanges']);

// A slug-only change keeps the STORED sourceHash, so a stale translation stays stale
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif-neuf']])]);
check('slug only keeps stored hash', 'old', $p['writes'][0]['sourceHash']);
check('slug only lines', [[3, 'fr', 'updated'], [3, 'fr', 'slugChange']], $types($p));
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif 3', 'slug' => 'objectif-neuf']])]);
check('name + slug writes current hash', $hash9, $p['writes'][0]['sourceHash']);
$p = $plan([$row(3, 9, ['fr' => ['slug' => 'objectif-neuf', 'description' => 'Autre']])]);
check('description + slug writes current hash', $hash9, $p['writes'][0]['sourceHash']);
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Linse', 'slug' => 'linse']])]);
check('new row carries current hash', $hash7, $p['writes'][0]['sourceHash']);
// Name changed with the same stored slug: updated, no slugChange line
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif 4', 'slug' => 'objectif']])]);
check('same slug lines', [[3, 'fr', 'updated']], $types($p));
check('same slug summary', $summary(0, 1, 0, 0, 0, 0), $p['summary']);
check('same slug write hash', $hash9, $p['writes'][0]['sourceHash']);

// A slug added to a row with no stored slug is a change but not a slug change line
$noSlug = [9 => ['fr' => ["{$t}_name" => 'Objectif', "{$t}_slug" => null, "{$t}_description" => null, "{$t}_sourceHash" => 'old']]];
$p = $plan([$row(3, 9, ['fr' => ['slug' => 'objectif']])], 'assetTypes', null, $noSlug);
check('first slug lines', [[3, 'fr', 'updated']], $types($p));
check('first slug summary', $summary(0, 1, 0, 0, 0, 0), $p['summary']);
check('first slug not a slug change', [], $p['slugChanges']);
// Unchanged, rejected and new rows list no slug change; several changes are all listed in order
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif', 'description' => 'Texte']])]);
check('unchanged no slug changes', [], $p['slugChanges']);
$p = $plan([$row(3, 9, ['fr' => ['slug' => str_repeat('s', 501)]]), $row(2, 7, ['fr' => ['slug' => 'neuf']])]);
check('rejected and new lines', [[3, 'fr', 'error'], [2, 'fr', 'new']], $types($p));
check('rejected and new no slug changes', [], $p['slugChanges']);
$twoStored = [9 => ['fr' => ["{$t}_name" => 'Objectif', "{$t}_slug" => 'objectif', "{$t}_sourceHash" => 'old'], 'de' => ["{$t}_name" => 'Linse', "{$t}_slug" => 'linse', "{$t}_sourceHash" => 'old']]];
$p = $plan([$row(3, 9, ['fr' => ['slug' => 'objectif-2'], 'de' => ['slug' => 'linse-2']])], 'assetTypes', null, $twoStored);
check('two slug changes', [
    ['id' => 9, 'language' => 'fr', 'old' => 'objectif', 'new' => 'objectif-2'],
    ['id' => 9, 'language' => 'de', 'old' => 'linse', 'new' => 'linse-2'],
], $p['slugChanges']);

// A validation error blocks only that language of that row
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Objectif', 'slug' => str_repeat('s', 501)], 'de' => ['name' => 'Linse']])]);
check('validation lines', [[2, 'fr', 'error'], [2, 'de', 'new']], $types($p));
check('validation message', 'Slug is too long (maximum 500 characters)', $p['lines'][0]['message']);
check('validation writes', [['parentId' => 7, 'language' => 'de', 'clean' => ['name' => 'Linse', 'slug' => 'Linse'], 'sourceHash' => $hash7]], $p['writes']);
check('validation summary', $summary(1, 0, 0, 0, 0, 1), $p['summary']);
$p = $plan([$row(2, 7, ['fr' => ['description' => "Included:\n- x"]])]);
check('bad description error', [[2, 'fr', 'error']], $types($p));

// Slugs are free text: no format, no reserved words, no uniqueness (the public site normalises
// them and resolves duplicates)
$p = $plan([$row(2, 7, ['fr' => ['slug' => 'search']]), $row(3, 9, ['de' => ['slug' => 'Bad Slug!']])]);
check('any text is a slug', [[2, 'fr', 'new'], [3, 'de', 'new']], $types($p));
check('any text is a slug writes', [['slug' => 'search'], ['slug' => 'Bad Slug!']], array_column($p['writes'], 'clean'));
// Two rows of the sheet may share a slug, and so may a row and a slug stored elsewhere
$p = $plan([$row(2, 7, ['fr' => ['slug' => 'Même slug']]), $row(3, 9, ['fr' => ['slug' => 'Même slug']])]);
check('shared slug lines', [[2, 'fr', 'new'], [3, 'fr', 'updated'], [3, 'fr', 'slugChange']], $types($p));
check('shared slug writes', [[7, 'Même slug'], [9, 'Même slug']], array_map(fn($w) => [$w['parentId'], $w['clean']['slug']], $p['writes']));
check('shared slug no errors', 0, $p['summary']['errors']);
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif']])]);
check('slug stored on another row', [[2, 'fr', 'new']], $types($p));

// Categories and groups: the same slug in one group is fine too
$cats = [
    1 => ['id' => 1, 'name' => 'A', 'instances_id' => 1, 'parentId' => 10],
    2 => ['id' => 2, 'name' => 'B', 'instances_id' => 1, 'parentId' => 11],
    3 => ['id' => 3, 'name' => 'C', 'instances_id' => 1, 'parentId' => 10],
];
$p = $plan([$row(2, 1, ['fr' => ['slug' => 'x']]), $row(3, 2, ['fr' => ['slug' => 'x']]), $row(4, 3, ['fr' => ['slug' => 'x']])], 'assetCategories', $cats, []);
check('category same slug', [[2, 'fr', 'new'], [3, 'fr', 'new'], [4, 'fr', 'new']], $types($p));
check('category hash', translationSource('assetCategories', $cats[1]), $p['writes'][0]['sourceHash']);
$p = $plan([$row(2, 1, ['fr' => ['name' => 'Groupe A']])], 'assetCategoriesGroups', [1 => ['id' => 1, 'name' => 'A', 'instances_id' => 1, 'parentId' => null]], []);
check('group new copies the name', [['parentId' => 1, 'language' => 'fr', 'clean' => ['name' => 'Groupe A', 'slug' => 'Groupe A'], 'sourceHash' => translationSource('assetCategoriesGroups', ['name' => 'A'])]], $p['writes']);

// A language that is not configured is an error
$p = $plan([$row(2, 7, ['it' => ['name' => 'Obiettivo']])]);
check('unconfigured language plan', [[2, 'it', 'error']], $types($p));
check('unconfigured language no writes', [], $p['writes']);

// Writes follow the order of the sheet
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Same']]), $row(3, 9, ['de' => ['slug' => 'same']])]);
check('write order', [[7, 'fr'], [9, 'de']], array_map(fn($w) => [$w['parentId'], $w['language']], $p['writes']));

// Summary always matches the lines
$p = $plan([
    $row(2, 7, ['fr' => ['name' => 'N', 'slug' => str_repeat('s', 501)], 'de' => ['name' => 'Linse']]),
    $row(3, 9, ['fr' => ['slug' => 'objectif-2'], 'de' => ['name' => '']]),
    $row(4, 99, ['fr' => ['name' => 'X']]),
]);
$counted = ['new' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'slugChanges' => 0, 'errors' => 0];
$map = ['new' => 'new', 'updated' => 'updated', 'unchanged' => 'unchanged', 'skipped' => 'skipped', 'slugChange' => 'slugChanges', 'error' => 'errors'];
foreach ($p['lines'] as $l) $counted[$map[$l['type']]]++;
check('summary matches lines', $counted, $p['summary']);
check('mixed summary', $summary(1, 1, 0, 1, 1, 2), $p['summary']);

// Stale file: a stored row changed after the file was exported is never overwritten by it
$exportedAt = 1_800_000_000;
$changedLater = [9 => ['fr' => [
    "{$t}_name" => 'Objectif', "{$t}_slug" => 'objectif', "{$t}_description" => 'Texte', "{$t}_sourceHash" => 'old',
    "{$t}_updatedUnix" => (string)($exportedAt + 60),
]]];
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif ancien']])], $parentsById, $changedLater, $codes, ['exportedAt' => $exportedAt]);
check('changed since export line', [['row' => 3, 'id' => 9, 'language' => 'fr', 'type' => 'error', 'message' => 'Row 3, FR: changed since this file was exported (export the sheet again)']], $p['lines']);
check('changed since export no writes', [], $p['writes']);
check('changed since export summary', $summary(0, 0, 0, 0, 0, 1), $p['summary']);
// ... a slug change too
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif-ancien']])], $parentsById, $changedLater, $codes, ['exportedAt' => $exportedAt]);
check('changed since export slug', [[3, 'fr', 'error']], $types($p));
check('changed since export slug no writes', [], $p['writes']);
// The same values as stored would overwrite nothing: unchanged, not an error
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif', 'description' => 'Texte']])], $parentsById, $changedLater, $codes, ['exportedAt' => $exportedAt]);
check('changed since export but same values', [[3, 'fr', 'unchanged']], $types($p));
// Other languages of the row, and languages without a stored row, are still imported
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif ancien'], 'de' => ['name' => 'Linse']])], $parentsById, $changedLater, $codes, ['exportedAt' => $exportedAt]);
check('changed since export other language', [[3, 'fr', 'error'], [3, 'de', 'new']], $types($p));
// Stored before (or at) the export time: written as usual
foreach ([$exportedAt, $exportedAt - 3600] as $when) {
    $changedLater[9]['fr']["{$t}_updatedUnix"] = (string)$when;
    $p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif 5']])], $parentsById, $changedLater, $codes, ['exportedAt' => $exportedAt]);
    check("stored at export - " . ($exportedAt - $when) . " s is updated", [[3, 'fr', 'updated']], $types($p));
}
// A file without an export time is not checked
$changedLater[9]['fr']["{$t}_updatedUnix"] = (string)($exportedAt + 60);
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif 5']])], $parentsById, $changedLater, $codes, ['exportedAt' => null]);
check('no export time no check', [[3, 'fr', 'updated']], $types($p));
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif 5']])], $parentsById, $changedLater, $codes);
check('no options no check', [[3, 'fr', 'updated']], $types($p));
check('no English writes by default', [], $p['englishWrites']);

// ---------- English text (option updateEnglish) ----------

// The reader returns the English cells only when asked
$r = translationReadWorkbook(save($typeBook()), 'assetTypes', $codes, TRANSLATION_IMPORT_MAX_ROWS, true);
check('english read no errors', [], $r['errors']);
check('english read row 7', ['name' => 'Lens', 'slug' => 'Lens', 'description' => 'Desc'], $r['rows'][0]['english']);
check('english read row 9', ['name' => 'Cable', 'slug' => 'Cable', 'description' => ''], $r['rows'][1]['english']);
check('english read keeps the languages', $typeRows[9]['fr']["{$t}_name"], $r['rows'][1]['langs']['fr']['name']);
$r = translationReadWorkbook(save($typeBook()), 'assetTypes', $codes);
check('english not read by default', false, isset($r['rows'][0]['english']));
$r = translationReadWorkbook(save($catBook), 'assetCategories', $codes, TRANSLATION_IMPORT_MAX_ROWS, true);
check('english read category', ['name' => 'Light', 'slug' => '', 'description' => ''], $r['rows'][0]['english']);
// The reader does not judge English text (the planner checks only what would change)
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('B2', "Lens \u{1F4F7}", DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes, TRANSLATION_IMPORT_MAX_ROWS, true);
check('english emoji read', [], $r['errors']);
check('english emoji text', "Lens \u{1F4F7}", $r['rows'][0]['english']['name']);
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('D2', "## Description\r\nTwo\r\nlines", DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes, TRANSLATION_IMPORT_MAX_ROWS, true);
check('english description lines', "## Description\nTwo\nlines", $r['rows'][0]['english']['description']);

// Shortened text for the preview: whitespace collapsed, cut with "..."
check('shorten short', 'Lens 50 mm', translationImportShorten("Lens\n 50   mm"));
check('shorten long', str_repeat('é', 100) . '...', translationImportShorten(str_repeat('é', 150)));
check('shorten custom', 'abc...', translationImportShorten('abcdef', 3));

$erow = fn(int $n, int $id, array $english, array $langs = []) => $row($n, $id, $langs) + ['english' => $english + ['name' => '', 'description' => '']];
$eplan = fn(array $rows, array $options = [], ?array $stored = null, ?array $parents = null, string $entity = 'assetTypes') =>
    translationImportPlan($entity, $rows, $parents ?? $parentsById, $stored ?? $existing, $codes, $options + ['updateEnglish' => true, 'canEditShared' => true, 'instanceId' => 1]);
$esummary = fn(int $new, int $updated, int $unchanged, int $skipped, int $slugChanges, int $errors, int $englishChanges, int $warnings) =>
    $summary($new, $updated, $unchanged, $skipped, $slugChanges, $errors) + ['englishChanges' => $englishChanges, 'warnings' => $warnings];
$hashOf = fn(string $name, string $description) => translationSource('assetTypes', ['name' => $name, 'description' => $description]);

// Option off: English cells change nothing, the plan is the same as without them
$withEnglish = [$erow(2, 7, ['name' => 'Lens 50 mm', 'slug' => 'Other slug', 'description' => 'Other'], ['fr' => ['name' => 'Objectif']]), $erow(3, 9, ['name' => '', 'slug' => ''], ['fr' => ['name' => 'Objectif 2']])];
$plain = [$row(2, 7, ['fr' => ['name' => 'Objectif']]), $row(3, 9, ['fr' => ['name' => 'Objectif 2']])];
foreach ([[], ['updateEnglish' => false]] as $i => $options) {
    $off = translationImportPlan('assetTypes', $withEnglish, $parentsById, $existing, $codes, $options);
    $base = translationImportPlan('assetTypes', $plain, $parentsById, $existing, $codes);
    check("off $i lines", $base['lines'], $off['lines']);
    check("off $i summary", $base['summary'], $off['summary']);
    check("off $i writes", $base['writes'], $off['writes']);
    check("off $i no English writes", [], $off['englishWrites']);
}
// Option on, but rows read without English cells: nothing English happens
$p = $eplan([$row(2, 7, ['fr' => ['name' => 'Objectif']])]);
check('on without english cells', [[2, 'fr', 'new']], $types($p));
check('on without english cells writes', [], $p['englishWrites']);
check('on summary has the English counts', $esummary(1, 0, 0, 0, 0, 0, 0, 0), $p['summary']);

// Same English after trimming and CRLF normalisation: no change
$p = $eplan([$erow(2, 7, ['name' => "  Lens ", 'description' => "Desc\r\n"])]);
check('same english no lines', [], $p['lines']);
check('same english no writes', [], $p['englishWrites']);

// Name change: one line "old -> new", one English write, no translation write
$p = $eplan([$erow(2, 7, ['name' => ' Lens 50 mm ', 'description' => 'Desc'])]);
check('name change line', [['row' => 2, 'id' => 7, 'language' => null, 'type' => 'englishChange', 'message' => 'English name: "Lens" -> "Lens 50 mm"']], $p['lines']);
check('name change write', [['parentId' => 7, 'changes' => ['name' => ['old' => 'Lens', 'new' => 'Lens 50 mm']]]], $p['englishWrites']);
check('name change no translation writes', [], $p['writes']);
check('name change summary', $esummary(0, 0, 0, 0, 0, 0, 1, 0), $p['summary']);
// A change of case only is a change
$p = $eplan([$erow(2, 7, ['name' => 'LENS', 'description' => 'Desc'])]);
check('case change', [['parentId' => 7, 'changes' => ['name' => ['old' => 'Lens', 'new' => 'LENS']]]], $p['englishWrites']);

// Description change in the ## format: no warning; the stored text is the trimmed, LF version
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'description' => "## Description\r\nA new text.\n"])]);
check('description change write', [['parentId' => 7, 'changes' => ['description' => ['old' => 'Desc', 'new' => "## Description\nA new text."]]]], $p['englishWrites']);
check('description change line', 'English description: "Desc" -> "## Description A new text."', $p['lines'][0]['message']);
check('description change summary', $esummary(0, 0, 0, 0, 0, 0, 1, 0), $p['summary']);
// Name and description: two lines, one write
$p = $eplan([$erow(2, 7, ['name' => 'Lens 2', 'description' => '## Description' . "\n" . 'X'])]);
check('both lines', [[2, null, 'englishChange'], [2, null, 'englishChange']], $types($p));
check('both write', ['name', 'description'], array_keys($p['englishWrites'][0]['changes']));
// Long texts are shortened in the line, never in the write
$long = "## Description\n" . str_repeat('word ', 300);
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'description' => $long])]);
check('long description line shortened', 'English description: "Desc" -> "' . translationImportShorten(trim($long)) . '"', $p['lines'][0]['message']);
check('long description written whole', trim($long), $p['englishWrites'][0]['changes']['description']['new']);
// Format problems are warnings: the change is still planned
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'description' => "Included:\n- Cable"])]);
check('legacy description planned', "Included:\n- Cable", $p['englishWrites'][0]['changes']['description']['new']);
check('legacy description warning lines', true, count(array_filter($p['lines'], fn($l) => $l['type'] === 'warning')) >= 1);
check('legacy description warning text', true, str_starts_with(array_values(array_filter($p['lines'], fn($l) => $l['type'] === 'warning'))[0]['message'], 'Row 2: English description: '));
check('legacy description no errors', 0, $p['summary']['errors']);
check('summary counts warnings', count(array_filter($p['lines'], fn($l) => $l['type'] === 'warning')), $p['summary']['warnings']);

// Too long a description: an error, nothing planned
$p = $eplan([$erow(2, 7, ['name' => 'Lens 2', 'description' => str_repeat('a', ASSET_DESCRIPTION_MAX + 1)])]);
check('description too long', [['row' => 2, 'id' => 7, 'language' => null, 'type' => 'error', 'message' => 'Row 2: English description: The description is too long (maximum 2000 characters)']], $p['lines']);
check('description too long no writes', [], $p['englishWrites']);
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'description' => str_repeat('a', ASSET_DESCRIPTION_MAX - 2) . "\r\nb"])]);
check('description at the limit after CRLF', 1, count($p['englishWrites']));

// An empty English name is refused; an empty description keeps the stored one (warning)
$p = $eplan([$erow(2, 7, ['name' => '  ', 'description' => 'Desc'])]);
check('empty name', [['row' => 2, 'id' => 7, 'language' => null, 'type' => 'error', 'message' => 'Row 2: English name is empty: a name cannot be removed']], $p['lines']);
check('empty name no writes', [], $p['englishWrites']);
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'description' => ''])]);
check('empty description', [['row' => 2, 'id' => 7, 'language' => null, 'type' => 'warning', 'message' => 'Row 2: English description is empty in the sheet: the stored description is kept']], $p['lines']);
check('empty description no writes', [], $p['englishWrites']);
check('empty description summary', $esummary(0, 0, 0, 0, 0, 0, 0, 1), $p['summary']);
// ... while an empty description over an empty stored one is no change at all
$p = $eplan([$erow(3, 9, ['name' => 'Cable', 'description' => ''])]);
check('empty over empty', [], $p['lines']);

// Name length follows the column: 500 for asset types, 200 for categories and groups
$p = $eplan([$erow(2, 7, ['name' => str_repeat('n', 500), 'description' => 'Desc'])]);
check('type name 500 ok', 1, count($p['englishWrites']));
$p = $eplan([$erow(2, 7, ['name' => str_repeat('n', 501), 'description' => 'Desc'])]);
check('type name 501', 'Row 2: English name is too long (maximum 500 characters)', $p['lines'][0]['message']);
$catParents = [4 => ['id' => 4, 'name' => 'Light', 'instances_id' => 1, 'parentId' => 2]];
$p = $eplan([$erow(2, 4, ['name' => str_repeat('n', 201)])], [], [], $catParents, 'assetCategories');
check('category name 201', 'Row 2: English name is too long (maximum 200 characters)', $p['lines'][0]['message']);
$p = $eplan([$erow(2, 4, ['name' => 'Lighting', 'description' => 'ignored'])], [], [], $catParents, 'assetCategories');
check('category name change', [['parentId' => 4, 'changes' => ['name' => ['old' => 'Light', 'new' => 'Lighting']]]], $p['englishWrites']);
$groupParents = [5 => ['id' => 5, 'name' => 'Camera', 'instances_id' => 1, 'parentId' => null]];
$p = $eplan([$erow(2, 5, ['name' => str_repeat('n', 201)])], [], [], $groupParents, 'assetCategoriesGroups');
check('group name 201', 'Row 2: English name is too long (maximum 200 characters)', $p['lines'][0]['message']);

// Text that cannot be stored is refused when it would be written, not when it is unchanged
$p = $eplan([$erow(2, 7, ['name' => "Lens \u{1F4F7}", 'description' => 'Desc'])]);
check('emoji name', 'Row 2: English name contains a character that is not supported (such as an emoji): remove it', $p['lines'][0]['message']);
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'description' => "## Description\nA\x0Bb"])]);
check('control char description', 'Row 2: English description contains a control character (often pasted from Word): remove it', $p['lines'][0]['message']);
$emojiParents = [7 => ['id' => 7, 'name' => "Lens \u{1F4F7}", 'description' => 'Desc', 'instances_id' => 1, 'parentId' => 3]];
$p = $eplan([$erow(2, 7, ['name' => "Lens \u{1F4F7}", 'description' => 'Desc'])], [], [], $emojiParents);
check('emoji unchanged ok', [], $p['lines']);

// Scope: shared parents need the shared right, another business's parent is never changed
$p = $eplan([$erow(3, 9, ['name' => 'Cable 2'])], ['canEditShared' => false]);
check('shared without right', [['row' => 3, 'id' => 9, 'language' => null, 'type' => 'error', 'message' => 'Row 3: id 9 is shared by all businesses: its English text can only be changed with the permission to edit any asset type']], $p['lines']);
check('shared without right no writes', [], $p['englishWrites']);
$p = $eplan([$erow(3, 9, ['name' => 'Cable 2'])]);
check('shared with right', [['parentId' => 9, 'changes' => ['name' => ['old' => 'Cable', 'new' => 'Cable 2']]]], $p['englishWrites']);
$p = translationImportPlan('assetTypes', [$erow(3, 9, ['name' => 'Cable 2'])], $parentsById, $existing, $codes, ['updateEnglish' => true]);
check('shared right off by default', 'error', $p['lines'][0]['type']);
$foreign = [7 => ['id' => 7, 'name' => 'Lens', 'description' => 'Desc', 'instances_id' => 2, 'parentId' => 3]];
$p = $eplan([$erow(2, 7, ['name' => 'Lens 2', 'description' => 'Desc'])], [], [], $foreign);
check('other business', [['row' => 2, 'id' => 7, 'language' => null, 'type' => 'error', 'message' => 'Row 2: id 7 is not available to you']], $p['lines']);
// ... but an unchanged English text on a shared row is no error
$p = $eplan([$erow(3, 9, ['name' => 'Cable'])], ['canEditShared' => false]);
check('shared unchanged ok', [], $p['lines']);
// An id outside the scope is reported once, as before
$p = $eplan([$erow(5, 99, ['name' => 'X'], ['fr' => ['name' => 'X']])]);
check('unavailable with english', [[5, null, 'error']], $types($p));

// Translations of a parent whose English changes are written against the NEW English
$new7 = $hashOf('Lens 50 mm', 'Desc');
$p = $eplan([$erow(2, 7, ['name' => 'Lens 50 mm', 'description' => 'Desc'], ['fr' => ['name' => 'Objectif 50 mm'], 'de' => ['description' => '## Description' . "\n" . 'Text']])]);
check('new english hash lines', [[2, null, 'englishChange'], [2, 'fr', 'new'], [2, 'de', 'new']], $types($p));
check('new english hash writes', [$new7, $new7], array_column($p['writes'], 'sourceHash'));
// A new translation without a name is stored with the NEW English name, and takes it as its slug
check('new english name copied as slug', ['Objectif 50 mm', 'Lens 50 mm'], array_map(fn($w) => $w['clean']['slug'], $p['writes']));
// An English error leaves the hash alone (the file cannot be applied anyway)
$p = $eplan([$erow(2, 7, ['name' => '', 'description' => 'Desc'], ['fr' => ['name' => 'Objectif']])]);
check('english error old hash', $hash7, $p['writes'][0]['sourceHash']);
check('english error blocks', 1, $p['summary']['errors']);

// Kept translations: a current one follows the new English, a stale one stays stale
$old9 = $hash9;
$new9 = $hashOf('Cable 2', '');
$current = [9 => ['fr' => ["{$t}_name" => 'Câble', "{$t}_slug" => 'cable', "{$t}_description" => null, "{$t}_sourceHash" => $old9],
                  'de' => ["{$t}_name" => 'Kabel', "{$t}_slug" => 'kabel', "{$t}_description" => null, "{$t}_sourceHash" => 'stale-hash']]];
$p = $eplan([$erow(3, 9, ['name' => 'Cable 2'], ['fr' => ['name' => 'Câble', 'slug' => 'cable'], 'de' => ['name' => 'Kabel', 'slug' => 'kabel']])], [], $current);
check('kept lines', [[3, null, 'englishChange'], [3, 'fr', 'unchanged'], [3, 'de', 'unchanged']], $types($p));
check('kept current message', 'Kept as the translation of the new English', $p['lines'][1]['message']);
check('kept stale message', '', $p['lines'][2]['message']);
check('kept current moves its hash only', [['parentId' => 9, 'language' => 'fr', 'clean' => [], 'sourceHash' => $new9]], $p['writes']);
check('kept summary', $esummary(0, 0, 2, 0, 0, 0, 1, 0), $p['summary']);
// A slug-only edit follows the same rule
$p = $eplan([$erow(3, 9, ['name' => 'Cable 2'], ['fr' => ['slug' => 'cable-2'], 'de' => ['slug' => 'kabel-2']])], [], $current);
check('slug only current', $new9, $p['writes'][0]['sourceHash']);
check('slug only stale', 'stale-hash', $p['writes'][1]['sourceHash']);
// A changed translation always gets the new hash, a language left empty keeps its stale state
$p = $eplan([$erow(3, 9, ['name' => 'Cable 2'], ['fr' => ['name' => '', 'slug' => ''], 'de' => ['name' => 'Kabel neu']])], [], $current);
check('changed and empty lines', [[3, null, 'englishChange'], [3, 'fr', 'skipped'], [3, 'de', 'updated']], $types($p));
check('changed and empty writes', [['parentId' => 9, 'language' => 'de', 'clean' => ['name' => 'Kabel neu'], 'sourceHash' => $new9]], $p['writes']);
// Without an English change, unchanged rows are still not written
$p = $eplan([$erow(3, 9, ['name' => 'Cable'], ['fr' => ['name' => 'Câble', 'slug' => 'cable']])], [], $current);
check('no english change no hash move', [], $p['writes']);

// The untouched pre-fill is recognised against the old and the new English name
$p = $eplan([$erow(2, 7, ['name' => 'Lens 50 mm', 'description' => 'Desc'], ['fr' => ['name' => 'Lens'], 'de' => ['name' => 'Lens 50 mm']])]);
check('prefill old and new english', [[2, null, 'englishChange'], [2, 'fr', 'skipped'], [2, 'de', 'skipped']], $types($p));
$p = $eplan([$erow(2, 7, ['name' => 'Lens 50 mm', 'description' => 'Desc'], ['de' => ['name' => 'Lens 50 mm']])], ['acceptEnglishNames' => true]);
check('prefill accepted', [[2, null, 'englishChange'], [2, 'de', 'new']], $types($p));
check('prefill accepted hash', $new7, $p['writes'][0]['sourceHash']);

// English slug (column "English slug"): changed like the name, never part of the source text
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => ' Lens ', 'description' => 'Desc'])]);
check('same english slug no lines', [], $p['lines']);
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => ' Objectifs / Lenses ', 'description' => 'Desc'])]);
check('english slug change line', [['row' => 2, 'id' => 7, 'language' => null, 'type' => 'englishChange', 'message' => 'English slug: "Lens" -> "Objectifs / Lenses"']], $p['lines']);
check('english slug change write', [['parentId' => 7, 'changes' => ['slug' => ['old' => 'Lens', 'new' => 'Objectifs / Lenses']]]], $p['englishWrites']);
check('english slug change summary', $esummary(0, 0, 0, 0, 0, 0, 1, 0), $p['summary']);
// Name and slug together: name first, then slug
$p = $eplan([$erow(2, 7, ['name' => 'Lens 2', 'slug' => 'Lens 2', 'description' => 'Desc'])]);
check('english name and slug', ['name', 'slug'], array_keys($p['englishWrites'][0]['changes']));
check('english name and slug lines', ['English name: "Lens" -> "Lens 2"', 'English slug: "Lens" -> "Lens 2"'], array_column($p['lines'], 'message'));
// A slug-only English change leaves every translation's hash alone (no "kept" hash move)
$p = $eplan([$erow(3, 9, ['name' => 'Cable', 'slug' => 'Câble / Cable'], ['fr' => ['name' => 'Câble', 'slug' => 'cable'], 'de' => ['name' => 'Kabel', 'slug' => 'kabel']])], [], $current);
check('english slug only lines', [[3, null, 'englishChange'], [3, 'fr', 'unchanged'], [3, 'de', 'unchanged']], $types($p));
check('english slug only no kept message', ['', ''], [$p['lines'][1]['message'], $p['lines'][2]['message']]);
check('english slug only no hash move', [], $p['writes']);
$p = $eplan([$erow(3, 9, ['name' => 'Cable', 'slug' => 'Câble / Cable'], ['de' => ['name' => 'Kabel neu']])], [], $current);
check('english slug only, changed translation keeps the current hash', [['parentId' => 9, 'language' => 'de', 'clean' => ['name' => 'Kabel neu'], 'sourceHash' => $hash9]], $p['writes']);
// An empty slug cell keeps the stored slug (warning); empty over empty is no change; a slug over none is a change
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => '  ', 'description' => 'Desc'])]);
check('empty english slug', [['row' => 2, 'id' => 7, 'language' => null, 'type' => 'warning', 'message' => 'Row 2: English slug is empty in the sheet: the stored slug is kept']], $p['lines']);
check('empty english slug no writes', [], $p['englishWrites']);
$noEnglishSlug = [7 => ['slug' => ''] + $parentsById[7]];
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => '', 'description' => 'Desc'])], [], [], $noEnglishSlug);
check('empty over empty english slug', [], $p['lines']);
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => 'Lens', 'description' => 'Desc'])], [], [], $noEnglishSlug);
check('english slug over none', [['parentId' => 7, 'changes' => ['slug' => ['old' => '', 'new' => 'Lens']]]], $p['englishWrites']);
// Column length: 500 for asset types, 200 for categories and groups
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => str_repeat('s', 500), 'description' => 'Desc'])]);
check('type slug 500 ok', 1, count($p['englishWrites']));
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => str_repeat('s', 501), 'description' => 'Desc'])]);
check('type slug 501', [['row' => 2, 'id' => 7, 'language' => null, 'type' => 'error', 'message' => 'Row 2: English slug is too long (maximum 500 characters)']], $p['lines']);
check('type slug 501 no writes', [], $p['englishWrites']);
$p = $eplan([$erow(2, 4, ['name' => 'Light', 'slug' => str_repeat('s', 201)])], [], [], $catParents, 'assetCategories');
check('category slug 201', 'Row 2: English slug is too long (maximum 200 characters)', $p['lines'][0]['message']);
$p = $eplan([$erow(2, 5, ['name' => 'Camera', 'slug' => 'Caméras & Co'])], [], [], $groupParents, 'assetCategoriesGroups');
check('group slug change', [['parentId' => 5, 'changes' => ['slug' => ['old' => '', 'new' => 'Caméras & Co']]]], $p['englishWrites']);
// Text that cannot be stored, when it would be written
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => "Lens \u{1F4F7}", 'description' => 'Desc'])]);
check('emoji english slug', 'Row 2: English slug contains a character that is not supported (such as an emoji): remove it', $p['lines'][0]['message']);
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => "Le\x0Bns", 'description' => 'Desc'])]);
check('control char english slug', 'Row 2: English slug contains a control character (often pasted from Word): remove it', $p['lines'][0]['message']);
// Scope: like the name
$p = $eplan([$erow(3, 9, ['name' => 'Cable', 'slug' => 'Kabel'])], ['canEditShared' => false]);
check('shared english slug without right', 'error', $p['lines'][0]['type']);
check('shared english slug without right no writes', [], $p['englishWrites']);
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => 'Other', 'description' => 'Desc'])], [], [], $foreign);
check('other business english slug', 'Row 2: id 7 is not available to you', $p['lines'][0]['message']);
// A new translation with an empty slug copies its own name, not the English slug
$p = $eplan([$erow(2, 7, ['name' => 'Lens', 'slug' => 'Objectifs', 'description' => 'Desc'], ['fr' => ['name' => 'Objectif']])]);
check('new translation slug with english slug change', ['name' => 'Objectif', 'slug' => 'Objectif'], $p['writes'][0]['clean']);
check('new translation hash with english slug change', $hash7, $p['writes'][0]['sourceHash']);

// Summary always matches the lines, English lines included
$p = $eplan([
    $erow(2, 7, ['name' => 'Lens 2', 'description' => "Included:\n- x"], ['fr' => ['name' => 'Objectif']]),
    $erow(3, 9, ['name' => ''], ['fr' => ['slug' => 'objectif-2']]),
    $erow(4, 99, ['name' => 'X']),
]);
$counted = ['new' => 0, 'updated' => 0, 'unchanged' => 0, 'skipped' => 0, 'slugChanges' => 0, 'errors' => 0, 'englishChanges' => 0, 'warnings' => 0];
$map += ['englishChange' => 'englishChanges', 'warning' => 'warnings'];
foreach ($p['lines'] as $l) $counted[$map[$l['type']]]++;
check('english summary matches lines', $counted, $p['summary']);

echo "OK\n";
