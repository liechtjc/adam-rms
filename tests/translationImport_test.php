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
    ['id' => 7, 'name' => 'Lens', 'description' => 'Desc', 'instances_id' => 1, 'parentId' => 3],
    ['id' => 9, 'name' => 'Cable', 'description' => '', 'instances_id' => null, 'parentId' => 3],
];
$typeRows = [9 => ['fr' => ["{$t}_name" => 'Câble é', "{$t}_slug" => 'cable', "{$t}_description" => "- élément"]]];
$typeBook = fn() => buildTranslationWorkbook('assetTypes', $typeParents, $typeRows, [$fr, $de]);

// ---------- Reader ----------

// Valid round trip
$r = translationReadWorkbook(save($typeBook()), 'assetTypes', $codes);
check('valid no errors', [], $r['errors']);
check('valid rows', [
    ['row' => 2, 'id' => 7, 'langs' => [
        'fr' => ['name' => 'Lens', 'slug' => '', 'description' => ''],
        'de' => ['name' => 'Lens', 'slug' => '', 'description' => ''],
    ]],
    ['row' => 3, 'id' => 9, 'langs' => [
        'fr' => ['name' => 'Câble é', 'slug' => 'cable', 'description' => '- élément'],
        'de' => ['name' => 'Cable', 'slug' => '', 'description' => ''],
    ]],
], $r['rows']);

// Categories carry an empty description
$catBook = buildTranslationWorkbook('assetCategories', [['id' => 4, 'name' => 'Light', 'instances_id' => 1, 'parentId' => 2]], [], [$fr]);
$r = translationReadWorkbook(save($catBook), 'assetCategories', $codes);
check('categories no errors', [], $r['errors']);
check('categories rows', [['row' => 2, 'id' => 4, 'langs' => ['fr' => ['name' => 'Light', 'slug' => '', 'description' => '']]]], $r['rows']);

// A language group absent from the sheet is not read
$r = translationReadWorkbook(save(buildTranslationWorkbook('assetTypes', $typeParents, $typeRows, [$de])), 'assetTypes', $codes);
check('absent group no errors', [], $r['errors']);
check('absent group only de', ['de'], array_keys($r['rows'][0]['langs']));

// A language in the sheet that is not configured is rejected
$r = translationReadWorkbook(save(buildTranslationWorkbook('assetTypes', $typeParents, [], [$fr, $it])), 'assetTypes', $codes);
check('unconfigured language error', true, hasError($r['errors'], '"it"'));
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
$book->getSheetByName('Translations')->setCellValueExplicit('C1', 'Notes', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('missing header error', true, hasError($r['errors'], 'English description'));
check('missing header rows', [], $r['rows']);
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('E1', 'slugfr', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('partial language group error', true, hasError($r['errors'], 'slug_fr'));
check('partial language group rows', [], $r['rows']);
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('G1', 'name_fr', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('duplicate column error', true, hasError($r['errors'], 'name_fr'));
check('duplicate column rows', [], $r['rows']);
$book = buildTranslationWorkbook('assetCategories', [['id' => 4, 'name' => 'Light', 'instances_id' => 1, 'parentId' => 2]], [], [$fr]);
$book->getSheetByName('Translations')->setCellValueExplicit('E1', 'description_fr', DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetCategories', $codes);
check('description column on categories rejected', true, hasError($r['errors'], '"description_fr" is not expected'));

// Formula cell (never evaluated)
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValue('D2', '=1+1');
check('fixture is a formula', DataType::TYPE_FORMULA, $book->getSheetByName('Translations')->getCell('D2')->getDataType());
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('formula error', true, hasError($r['errors'], 'Cell D2 contains a formula: formulas are not accepted, type the text instead'));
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
$book->getSheetByName('Translations')->setCellValueExplicit('D2', "Cam \u{1F4F7}", DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('emoji error', ['Cell D2 contains a character that is not supported (such as an emoji): remove it'], $r['errors']);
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
$book->getSheetByName('Translations')->setCellValueExplicit('E3', "ca\u{1F4F7}ble", DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('emoji in slug error', ['Cell E3 contains a character that is not supported (such as an emoji): remove it'], $r['errors']);
// A column that is never read may hold anything
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('K1', 'Notes', DataType::TYPE_STRING);
$book->getSheetByName('Translations')->setCellValueExplicit('K2', "\u{1F4F7}", DataType::TYPE_STRING);
$r = translationReadWorkbook(save($book), 'assetTypes', $codes);
check('unread column emoji ok', [], $r['errors']);

// Control characters other than tab, newline and carriage return are rejected (Word pastes _x000B_)
foreach (["Foo\x0Bbar", "Foo\x01bar", "\x0B"] as $i => $bad) {
    $book = $typeBook();
    $book->getSheetByName('Translations')->setCellValueExplicit('F2', $bad, DataType::TYPE_STRING);
    $r = translationReadWorkbook(save($book), 'assetTypes', $codes);
    check("control char $i error", ['Cell F2 contains a control character (often pasted from Word): remove it'], $r['errors']);
    check("control char $i rows", [], $r['rows']);
}
// Plain accents, a tab and newlines are fine
$book = $typeBook();
$book->getSheetByName('Translations')->setCellValueExplicit('F2', "Câble é\tà\r\n- ü\n- ñ", DataType::TYPE_STRING);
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
foreach (['A', 'B', 'C', 'D', 'E', 'F'] as $col) $sheet->setCellValueExplicit($col . '3', '', DataType::TYPE_STRING);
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
$calls = [];
$taken = function (string $entity, string $language, int $parentId) use (&$calls) {
    $calls[] = [$entity, $language, $parentId];
    return ['taken-slug'];
};
$row = fn(int $n, int $id, array $langs) => ['row' => $n, 'id' => $id, 'langs' => array_map(fn($c) => $c + ['name' => '', 'slug' => '', 'description' => ''], $langs)];
$plan = fn(array $rows, string $entity = 'assetTypes', ?array $parents = null, ?array $stored = null) =>
    translationImportPlan($entity, $rows, $parents ?? $parentsById, $stored ?? $existing, $codes, $taken);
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

// Valid new row; a name equal to the English name alone is an untouched pre-fill and not imported
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Objectif 50 mm'], 'de' => ['name' => 'Lens']])]);
check('new lines', [[2, 'fr', 'new'], [2, 'de', 'skipped']], $types($p));
check('new writes', [
    ['parentId' => 7, 'language' => 'fr', 'clean' => ['name' => 'Objectif 50 mm'], 'sourceHash' => $hash7],
], $p['writes']);
check('prefill message', 'Row 2, de: name is the English name with no slug or description: not imported', $p['lines'][1]['message']);
check('new summary', $summary(1, 0, 0, 1, 0, 0), $p['summary']);
check('no slug, no lookup', [], $calls);
// ... also when the cell only differs by surrounding spaces
$p = $plan([$row(2, 7, ['fr' => ['name' => '  Lens '], 'de' => ['name' => 'Lens']])]);
check('prefill trimmed', [[2, 'fr', 'skipped'], [2, 'de', 'skipped']], $types($p));
check('prefill no writes', [], $p['writes']);
// ... unless names equal to English are accepted explicitly: then it is a translation like any other
$p = translationImportPlan('assetTypes', [$row(2, 7, ['fr' => ['name' => ' Lens'], 'de' => ['name' => 'Linse']])], $parentsById, $existing, $codes, $taken, ['acceptEnglishNames' => true]);
check('accept english names lines', [[2, 'fr', 'new'], [2, 'de', 'new']], $types($p));
check('accept english names writes', [
    ['parentId' => 7, 'language' => 'fr', 'clean' => ['name' => 'Lens'], 'sourceHash' => $hash7],
    ['parentId' => 7, 'language' => 'de', 'clean' => ['name' => 'Linse'], 'sourceHash' => $hash7],
], $p['writes']);
$p = translationImportPlan('assetTypes', [$row(2, 7, ['fr' => ['name' => 'Lens']])], $parentsById, $existing, $codes, $taken, ['acceptEnglishNames' => false]);
check('accept english names off', [[2, 'fr', 'skipped']], $types($p));
// English name with a slug, or with a description, is written
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Lens', 'slug' => 'lens-fr'], 'de' => ['name' => 'Lens', 'description' => 'Ein Text']])]);
check('english name + slug/description lines', [[2, 'fr', 'new'], [2, 'de', 'new']], $types($p));
check('english name + slug/description writes', [
    ['parentId' => 7, 'language' => 'fr', 'clean' => ['name' => 'Lens', 'slug' => 'lens-fr'], 'sourceHash' => $hash7],
    ['parentId' => 7, 'language' => 'de', 'clean' => ['name' => 'Lens', 'description' => 'Ein Text'], 'sourceHash' => $hash7],
], $p['writes']);
// English name only on an existing stored row follows the normal logic
$sameAsEnglish = [9 => ['fr' => ["{$t}_name" => 'Cable', "{$t}_slug" => 'cable', "{$t}_description" => null, "{$t}_sourceHash" => 'old']]];
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Cable']])], 'assetTypes', null, $sameAsEnglish);
check('english name on stored unchanged', [[3, 'fr', 'unchanged']], $types($p));
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Cable']])]);
check('english name on stored updated', [[3, 'fr', 'updated']], $types($p));
check('english name on stored writes', [['parentId' => 9, 'language' => 'fr', 'clean' => ['name' => 'Cable'], 'sourceHash' => $hash9]], $p['writes']);

// Unchanged row
$calls = [];
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif', 'description' => 'Texte']])]);
check('unchanged lines', [[3, 'fr', 'unchanged']], $types($p));
check('unchanged no writes', [], $p['writes']);
check('unchanged summary', $summary(0, 0, 1, 0, 0, 0), $p['summary']);
check('unchanged slug, no lookup', [], $calls);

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
$calls = [];
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif-neuf']])]);
check('slug change lines', [[3, 'fr', 'updated'], [3, 'fr', 'slugChange']], $types($p));
check('slug change message', true, str_contains($p['lines'][1]['message'], 'objectif') && str_contains($p['lines'][1]['message'], 'objectif-neuf'));
check('slug change writes', [['parentId' => 9, 'language' => 'fr', 'clean' => ['name' => 'Objectif', 'slug' => 'objectif-neuf'], 'sourceHash' => 'old']], $p['writes']);
check('slug change summary', $summary(0, 1, 0, 0, 1, 0), $p['summary']);
check('slug change lookup', [['assetTypes', 'fr', 9]], $calls);
check('slug change listed for the audit', [['id' => 9, 'language' => 'fr', 'old' => 'objectif', 'new' => 'objectif-neuf']], $p['slugChanges']);

// A slug-only change keeps the STORED sourceHash, so a stale translation stays stale
$calls = [];
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif-neuf']])]);
check('slug only keeps stored hash', 'old', $p['writes'][0]['sourceHash']);
check('slug only lines', [[3, 'fr', 'updated'], [3, 'fr', 'slugChange']], $types($p));
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif 3', 'slug' => 'objectif-neuf']])]);
check('name + slug writes current hash', $hash9, $p['writes'][0]['sourceHash']);
$p = $plan([$row(3, 9, ['fr' => ['slug' => 'objectif-neuf', 'description' => 'Autre']])]);
check('description + slug writes current hash', $hash9, $p['writes'][0]['sourceHash']);
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Linse', 'slug' => 'linse']])]);
check('new row carries current hash', $hash7, $p['writes'][0]['sourceHash']);
// Name changed with the same stored slug: updated, no slug lookup, no slugChange line
$calls = [];
$p = $plan([$row(3, 9, ['fr' => ['name' => 'Objectif 4', 'slug' => 'objectif']])]);
check('same slug lines', [[3, 'fr', 'updated']], $types($p));
check('same slug no lookup', [], $calls);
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
$p = $plan([$row(3, 9, ['fr' => ['slug' => 'taken-slug']]), $row(2, 7, ['fr' => ['slug' => 'neuf']])]);
check('rejected and new no slug changes', [], $p['slugChanges']);
$twoStored = [9 => ['fr' => ["{$t}_name" => 'Objectif', "{$t}_slug" => 'objectif', "{$t}_sourceHash" => 'old'], 'de' => ["{$t}_name" => 'Linse', "{$t}_slug" => 'linse', "{$t}_sourceHash" => 'old']]];
$p = $plan([$row(3, 9, ['fr' => ['slug' => 'objectif-2'], 'de' => ['slug' => 'linse-2']])], 'assetTypes', null, $twoStored);
check('two slug changes', [
    ['id' => 9, 'language' => 'fr', 'old' => 'objectif', 'new' => 'objectif-2'],
    ['id' => 9, 'language' => 'de', 'old' => 'linse', 'new' => 'linse-2'],
], $p['slugChanges']);

// A validation error blocks only that language of that row
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Objectif', 'slug' => 'Bad Slug'], 'de' => ['name' => 'Linse']])]);
check('validation lines', [[2, 'fr', 'error'], [2, 'de', 'new']], $types($p));
check('validation message', true, str_contains($p['lines'][0]['message'], 'Bad Slug'));
check('validation writes', [['parentId' => 7, 'language' => 'de', 'clean' => ['name' => 'Linse'], 'sourceHash' => $hash7]], $p['writes']);
check('validation summary', $summary(1, 0, 0, 0, 0, 1), $p['summary']);
$p = $plan([$row(2, 7, ['fr' => ['slug' => 'search']])]);
check('reserved slug error', [[2, 'fr', 'error']], $types($p));
$p = $plan([$row(2, 7, ['fr' => ['description' => "Included:\n- x"]])]);
check('bad description error', [[2, 'fr', 'error']], $types($p));

// Duplicate slug against existing slugs; the message never names another item
$calls = [];
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Objectif', 'slug' => 'taken-slug']])]);
check('taken slug line', [['row' => 2, 'id' => 7, 'language' => 'fr', 'type' => 'error', 'message' => 'Slug "taken-slug" is already in use in language fr']], $p['lines']);
check('taken slug no writes', [], $p['writes']);
check('taken slug lookup', [['assetTypes', 'fr', 7]], $calls);

// Duplicate slug within the sheet (asset types share one scope per language)
$p = $plan([$row(2, 7, ['fr' => ['slug' => 'same']]), $row(3, 9, ['fr' => ['slug' => 'same']])]);
check('sheet duplicate lines', [[2, 'fr', 'new'], [3, 'fr', 'error']], $types($p));
check('sheet duplicate message', 'Slug "same" is already in use in language fr', $p['lines'][1]['message']);
check('sheet duplicate writes', [7], array_column($p['writes'], 'parentId'));
// ... while the same slug in another language is fine
$p = $plan([$row(2, 7, ['fr' => ['slug' => 'same']]), $row(3, 9, ['de' => ['slug' => 'same']])]);
check('other language allowed', [[2, 'fr', 'new'], [3, 'de', 'new']], $types($p));
check('other language writes', 2, count($p['writes']));

// Categories: slugs are scoped by group
$cats = [
    1 => ['id' => 1, 'name' => 'A', 'instances_id' => 1, 'parentId' => 10],
    2 => ['id' => 2, 'name' => 'B', 'instances_id' => 1, 'parentId' => 11],
    3 => ['id' => 3, 'name' => 'C', 'instances_id' => 1, 'parentId' => 10],
    4 => ['id' => 4, 'name' => 'D', 'instances_id' => null, 'parentId' => null],
    5 => ['id' => 5, 'name' => 'E', 'instances_id' => null, 'parentId' => null],
];
$p = $plan([
    $row(2, 1, ['fr' => ['slug' => 'x']]),
    $row(3, 2, ['fr' => ['slug' => 'x']]),
    $row(4, 3, ['fr' => ['slug' => 'x']]),
    $row(5, 4, ['fr' => ['slug' => 'x']]),
    $row(6, 5, ['fr' => ['slug' => 'x']]),
], 'assetCategories', $cats, []);
check('category scopes', [[2, 'fr', 'new'], [3, 'fr', 'new'], [4, 'fr', 'error'], [5, 'fr', 'new'], [6, 'fr', 'error']], $types($p));
check('category hash', translationSource('assetCategories', $cats[1]), $p['writes'][0]['sourceHash']);
// The category lookup receives entity, language and the category id (it works out the group itself)
$calls = [];
$p = $plan([$row(2, 3, ['fr' => ['slug' => 'y']])], 'assetCategories', $cats, []);
check('category lookup arguments', [['assetCategories', 'fr', 3]], $calls);
$calls = [];
$p = $plan([$row(2, 1, ['fr' => ['slug' => 'g']])], 'assetCategoriesGroups', [1 => ['id' => 1, 'name' => 'A', 'instances_id' => 1, 'parentId' => null]], []);
check('group lookup arguments', [['assetCategoriesGroups', 'fr', 1]], $calls);

// Groups: one scope per language
$groups = [1 => ['id' => 1, 'name' => 'A', 'instances_id' => 1, 'parentId' => null], 2 => ['id' => 2, 'name' => 'B', 'instances_id' => 1, 'parentId' => null]];
$p = $plan([$row(2, 1, ['fr' => ['slug' => 'g']]), $row(3, 2, ['fr' => ['slug' => 'g']])], 'assetCategoriesGroups', $groups, []);
check('group scope', [[2, 'fr', 'new'], [3, 'fr', 'error']], $types($p));

// A slug from a row that is not written does not reserve it
$p = $plan([$row(2, 7, ['fr' => ['name' => str_repeat('a', 501), 'slug' => 'same']]), $row(3, 9, ['fr' => ['slug' => 'same']])]);
check('unwritten row frees slug', [[2, 'fr', 'error'], [3, 'fr', 'updated'], [3, 'fr', 'slugChange']], $types($p));

// A language that is not configured is an error
$p = $plan([$row(2, 7, ['it' => ['name' => 'Obiettivo']])]);
check('unconfigured language plan', [[2, 'it', 'error']], $types($p));
check('unconfigured language no writes', [], $p['writes']);

// Writes with a supplied slug come first, so slugs proposed on insert never take them
$p = $plan([$row(2, 7, ['fr' => ['name' => 'Same']]), $row(3, 9, ['de' => ['slug' => 'same']])]);
check('write order', [[9, 'de'], [7, 'fr']], array_map(fn($w) => [$w['parentId'], $w['language']], $p['writes']));

// Summary always matches the lines
$p = $plan([
    $row(2, 7, ['fr' => ['name' => 'N', 'slug' => 'taken-slug'], 'de' => ['name' => 'Linse']]),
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
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif ancien']])], $parentsById, $changedLater, $codes, $taken, ['exportedAt' => $exportedAt]);
check('changed since export line', [['row' => 3, 'id' => 9, 'language' => 'fr', 'type' => 'error', 'message' => 'Row 3, fr: changed since this file was exported (export the sheet again)']], $p['lines']);
check('changed since export no writes', [], $p['writes']);
check('changed since export summary', $summary(0, 0, 0, 0, 0, 1), $p['summary']);
// ... a slug change too
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif-ancien']])], $parentsById, $changedLater, $codes, $taken, ['exportedAt' => $exportedAt]);
check('changed since export slug', [[3, 'fr', 'error']], $types($p));
check('changed since export slug no writes', [], $p['writes']);
// The same values as stored would overwrite nothing: unchanged, not an error
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif', 'slug' => 'objectif', 'description' => 'Texte']])], $parentsById, $changedLater, $codes, $taken, ['exportedAt' => $exportedAt]);
check('changed since export but same values', [[3, 'fr', 'unchanged']], $types($p));
// Other languages of the row, and languages without a stored row, are still imported
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif ancien'], 'de' => ['name' => 'Linse']])], $parentsById, $changedLater, $codes, $taken, ['exportedAt' => $exportedAt]);
check('changed since export other language', [[3, 'fr', 'error'], [3, 'de', 'new']], $types($p));
// Stored before (or at) the export time: written as usual
foreach ([$exportedAt, $exportedAt - 3600] as $when) {
    $changedLater[9]['fr']["{$t}_updatedUnix"] = (string)$when;
    $p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif 5']])], $parentsById, $changedLater, $codes, $taken, ['exportedAt' => $exportedAt]);
    check("stored at export - " . ($exportedAt - $when) . " s is updated", [[3, 'fr', 'updated']], $types($p));
}
// A file without an export time is not checked
$changedLater[9]['fr']["{$t}_updatedUnix"] = (string)($exportedAt + 60);
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif 5']])], $parentsById, $changedLater, $codes, $taken, ['exportedAt' => null]);
check('no export time no check', [[3, 'fr', 'updated']], $types($p));
$p = translationImportPlan('assetTypes', [$row(3, 9, ['fr' => ['name' => 'Objectif 5']])], $parentsById, $changedLater, $codes, $taken);
check('no options no check', [[3, 'fr', 'updated']], $types($p));

echo "OK\n";
