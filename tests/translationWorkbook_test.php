<?php
require __DIR__ . '/../vendor/autoload.php';
require __DIR__ . '/../src/common/libs/bCMS/translationWorkbook.php';

use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . " (expected " . json_encode($expected) . ")\n"; exit(1); }
}

$languages = [['code' => 'fr', 'required' => true], ['code' => 'de', 'required' => false]];

check('headers asset types', ['id', 'English name', 'English slug', 'English description', 'name_FR', 'slug_FR', 'description_FR', 'name_DE', 'slug_DE', 'description_DE'],
    translationWorkbookHeaders('assetTypes', $languages));
check('headers categories', ['id', 'English name', 'English slug', 'name_FR', 'slug_FR', 'name_DE', 'slug_DE'], translationWorkbookHeaders('assetCategories', $languages));
check('headers groups', ['id', 'English name', 'English slug', 'name_FR', 'slug_FR', 'name_DE', 'slug_DE'], translationWorkbookHeaders('assetCategoriesGroups', $languages));

function roundTrip(string $entity, array $parents, array $rows, array $languages, ?string $exportedAt = null) {
    $book = buildTranslationWorkbook($entity, $parents, $rows, $languages, $exportedAt);
    $file = tempnam(sys_get_temp_dir(), 'tw') . '.xlsx';
    IOFactory::createWriter($book, 'Xlsx')->save($file);
    $loaded = IOFactory::load($file);
    unlink($file);
    return $loaded;
}

// Asset types
$parents = [
    ['id' => 7, 'name' => '=SUM(1,1) Lens', 'slug' => '=SUM(1,1) Lens slug', 'description' => "- item\n@x", 'instances_id' => 1, 'parentId' => 3],
    ['id' => 9, 'name' => 'Câble é ü ß', 'slug' => '', 'description' => 'Desc', 'instances_id' => 1, 'parentId' => 3],
];
$rows = [9 => ['fr' => [
    'assetTypesTranslations_name' => 'Câble stocké', 'assetTypesTranslations_slug' => 'Câble stocké / Kabel',
    'assetTypesTranslations_description' => '- élément',
]]];
$book = roundTrip('assetTypes', $parents, $rows, $languages);
$sheet = $book->getSheetByName('Translations');
check('visible sheet', Worksheet::SHEETSTATE_VISIBLE, $sheet->getSheetState());
check('header row', translationWorkbookHeaders('assetTypes', $languages), array_slice($sheet->toArray(null, false, false, false)[0], 0, 10));
check('formula name text', '=SUM(1,1) Lens', $sheet->getCell('B2')->getValue());
check('formula name type', DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
check('English slug text', '=SUM(1,1) Lens slug', $sheet->getCell('C2')->getValue());
check('English slug type', DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
check('empty English slug', '', (string)$sheet->getCell('C3')->getValue());
check('description text', "- item\n@x", $sheet->getCell('D2')->getValue());
check('description type', DataType::TYPE_STRING, $sheet->getCell('D2')->getDataType());
check('id string', '7', $sheet->getCell('A2')->getValue());
check('id type', DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
check('name_fr prefilled', '=SUM(1,1) Lens', $sheet->getCell('E2')->getValue());
check('name_fr prefilled type', DataType::TYPE_STRING, $sheet->getCell('E2')->getDataType());
check('slug_fr pre-filled with the name when none is stored', '=SUM(1,1) Lens', $sheet->getCell('F2')->getValue());
check('slug_fr pre-filled type', DataType::TYPE_STRING, $sheet->getCell('F2')->getDataType());
check('description_fr empty', '', (string)$sheet->getCell('G2')->getValue());
check('name_fr stored', 'Câble stocké', $sheet->getCell('E3')->getValue());
check('slug_fr stored as typed', 'Câble stocké / Kabel', $sheet->getCell('F3')->getValue());
check('description_fr stored', '- élément', $sheet->getCell('G3')->getValue());
check('name_de prefilled', 'Câble é ü ß', $sheet->getCell('H3')->getValue());
check('slug_de pre-filled with the name', 'Câble é ü ß', $sheet->getCell('I3')->getValue());
check('accents', 'Câble é ü ß', $sheet->getCell('B3')->getValue());
check('protection on', true, $sheet->getProtection()->getSheet());
check('name_fr unlocked', \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('E2')->getProtection()->getLocked());
check('slug_fr unlocked', \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('F3')->getProtection()->getLocked());
check('English name locked', true, $sheet->getStyle('B2')->getProtection()->getLocked() !== \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED);
check('English slug locked', true, $sheet->getStyle('C3')->getProtection()->getLocked() !== \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED);
check('English description locked', true, $sheet->getStyle('D2')->getProtection()->getLocked() !== \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED);
check('id locked', true, $sheet->getStyle('A3')->getProtection()->getLocked() !== \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED);
// Usable in Excel and LibreOffice: widths, wrapped descriptions, text format on the editable cells
foreach (['A' => 10.0, 'B' => 35.0, 'C' => 30.0, 'D' => 60.0, 'E' => 35.0, 'F' => 30.0, 'G' => 60.0, 'H' => 35.0, 'I' => 30.0, 'J' => 60.0] as $column => $width) {
    check("width $column", $width, (float)$sheet->getColumnDimension($column)->getWidth());
}
foreach (['D2', 'D3', 'G2', 'J3'] as $cell) check("wrap $cell", true, $sheet->getStyle($cell)->getAlignment()->getWrapText());
foreach (['B2', 'C2', 'E2', 'F3'] as $cell) check("no wrap $cell", false, $sheet->getStyle($cell)->getAlignment()->getWrapText());
foreach (['E2', 'F2', 'G3', 'J3'] as $cell) check("text format $cell", '@', $sheet->getStyle($cell)->getNumberFormat()->getFormatCode());
foreach (['B2', 'C2', 'D2'] as $cell) check("read-only $cell keeps General", 'General', $sheet->getStyle($cell)->getNumberFormat()->getFormatCode());
// Protection allows resizing columns and rows (false means "not protected" in the file)
$file = tempnam(sys_get_temp_dir(), 'tw') . '.xlsx';
IOFactory::createWriter(buildTranslationWorkbook('assetTypes', $parents, $rows, $languages), 'Xlsx')->save($file);
$zip = new ZipArchive();
$zip->open($file);
$sheetXml = (string)$zip->getFromName('xl/worksheets/sheet1.xml');
$zip->close();
unlink($file);
check('protection xml found', 1, preg_match('/<sheetProtection [^>]*>/', $sheetXml, $protectionTag));
check('protection on in xml', true, str_contains($protectionTag[0], 'sheet="1"'));
check('format columns allowed', true, str_contains($protectionTag[0], 'formatColumns="0"'));
check('format rows allowed', true, str_contains($protectionTag[0], 'formatRows="0"'));
// A parent without a slug key (not read from the database) gets an empty English slug cell
$noSlugKey = roundTrip('assetTypes', [['id' => 3, 'name' => 'Lamp', 'description' => '', 'instances_id' => 1, 'parentId' => 3]], [], $languages)->getSheetByName('Translations');
check('no slug key', '', (string)$noSlugKey->getCell('C2')->getValue());

$meta = $book->getSheetByName('meta');
check('meta hidden', Worksheet::SHEETSTATE_HIDDEN, $meta->getSheetState());
check('meta entity label', 'entity', $meta->getCell('A1')->getValue());
check('meta entity', 'assetTypes', $meta->getCell('B1')->getValue());
check('meta format label', 'format', $meta->getCell('A2')->getValue());
check('meta format', '1', (string)$meta->getCell('B2')->getValue());
check('meta exported label', 'exported', $meta->getCell('A3')->getValue());
check('meta exported is a UTC ISO time', 1, preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}Z$/', (string)$meta->getCell('B3')->getValue()));
check('meta exported type', DataType::TYPE_STRING, $meta->getCell('B3')->getDataType());
check('active sheet is Translations', 'Translations', $book->getActiveSheet()->getTitle());
// The export time can be passed in (export.php takes it before reading the rows)
$stamped = roundTrip('assetTypes', $parents, $rows, $languages, '2026-12-07T10:15:30Z')->getSheetByName('meta');
check('meta exported given', '2026-12-07T10:15:30Z', $stamped->getCell('B3')->getValue());

// Categories and groups
foreach (['assetCategories' => 'assetCategoriesTranslations', 'assetCategoriesGroups' => 'assetCategoriesGroupsTranslations'] as $entity => $t) {
    $parents = [['id' => 2, 'name' => '=1+1', 'slug' => '=1+1', 'instances_id' => 1, 'parentId' => null], ['id' => 4, 'name' => 'Éclairage', 'slug' => 'Lighting', 'instances_id' => 1, 'parentId' => null]];
    $rows = [4 => ['de' => ["{$t}_name" => 'Beleuchtung', "{$t}_slug" => 'Beleuchtung & Licht']]];
    $sheet = roundTrip($entity, $parents, $rows, $languages)->getSheetByName('Translations');
    check("$entity name", '=1+1', $sheet->getCell('B2')->getValue());
    check("$entity name type", DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
    check("$entity English slug", 'Lighting', $sheet->getCell('C3')->getValue());
    check("$entity English slug type", DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
    check("$entity English slug locked", true, $sheet->getStyle('C3')->getProtection()->getLocked() !== \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED);
    check("$entity name_fr prefilled", 'Éclairage', $sheet->getCell('D3')->getValue());
    check("$entity name_fr unlocked", \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('D3')->getProtection()->getLocked());
    check("$entity name_de stored", 'Beleuchtung', $sheet->getCell('F3')->getValue());
    check("$entity slug_de stored", 'Beleuchtung & Licht', $sheet->getCell('G3')->getValue());
    check("$entity widths", [10.0, 35.0, 30.0, 35.0, 30.0], array_map(fn($c) => (float)$sheet->getColumnDimension($c)->getWidth(), ['A', 'B', 'C', 'D', 'E']));
    check("$entity text format", '@', $sheet->getStyle('G3')->getNumberFormat()->getFormatCode());
    check("$entity no wrap", false, $sheet->getStyle('D2')->getAlignment()->getWrapText());
    check("$entity meta", $entity, roundTrip($entity, $parents, $rows, $languages)->getSheetByName('meta')->getCell('B1')->getValue());
}
echo "OK\n";
