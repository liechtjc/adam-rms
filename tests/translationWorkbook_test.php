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

check('headers asset types', ['id', 'English name', 'English description', 'name_fr', 'slug_fr', 'description_fr', 'name_de', 'slug_de', 'description_de'],
    translationWorkbookHeaders('assetTypes', $languages));
check('headers categories', ['id', 'English name', 'name_fr', 'slug_fr', 'name_de', 'slug_de'], translationWorkbookHeaders('assetCategories', $languages));
check('headers groups', ['id', 'English name', 'name_fr', 'slug_fr', 'name_de', 'slug_de'], translationWorkbookHeaders('assetCategoriesGroups', $languages));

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
    ['id' => 7, 'name' => '=SUM(1,1) Lens', 'description' => "- item\n@x", 'instances_id' => 1, 'parentId' => 3],
    ['id' => 9, 'name' => 'Câble é ü ß', 'description' => 'Desc', 'instances_id' => 1, 'parentId' => 3],
];
$rows = [9 => ['fr' => [
    'assetTypesTranslations_name' => 'Câble stocké', 'assetTypesTranslations_slug' => 'cable-stocke',
    'assetTypesTranslations_description' => '- élément',
]]];
$book = roundTrip('assetTypes', $parents, $rows, $languages);
$sheet = $book->getSheetByName('Translations');
check('visible sheet', Worksheet::SHEETSTATE_VISIBLE, $sheet->getSheetState());
check('header row', translationWorkbookHeaders('assetTypes', $languages), array_slice($sheet->toArray(null, false, false, false)[0], 0, 9));
check('formula name text', '=SUM(1,1) Lens', $sheet->getCell('B2')->getValue());
check('formula name type', DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
check('description text', "- item\n@x", $sheet->getCell('C2')->getValue());
check('description type', DataType::TYPE_STRING, $sheet->getCell('C2')->getDataType());
check('id string', '7', $sheet->getCell('A2')->getValue());
check('id type', DataType::TYPE_STRING, $sheet->getCell('A2')->getDataType());
check('name_fr prefilled', '=SUM(1,1) Lens', $sheet->getCell('D2')->getValue());
check('name_fr prefilled type', DataType::TYPE_STRING, $sheet->getCell('D2')->getDataType());
check('slug_fr empty', '', (string)$sheet->getCell('E2')->getValue());
check('description_fr empty', '', (string)$sheet->getCell('F2')->getValue());
check('name_fr stored', 'Câble stocké', $sheet->getCell('D3')->getValue());
check('slug_fr stored', 'cable-stocke', $sheet->getCell('E3')->getValue());
check('description_fr stored', '- élément', $sheet->getCell('F3')->getValue());
check('name_de prefilled', 'Câble é ü ß', $sheet->getCell('G3')->getValue());
check('accents', 'Câble é ü ß', $sheet->getCell('B3')->getValue());
check('protection on', true, $sheet->getProtection()->getSheet());
check('name_fr unlocked', \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('D2')->getProtection()->getLocked());
check('slug_fr unlocked', \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED, $sheet->getStyle('E3')->getProtection()->getLocked());
check('English name locked', true, $sheet->getStyle('B2')->getProtection()->getLocked() !== \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED);
check('id locked', true, $sheet->getStyle('A3')->getProtection()->getLocked() !== \PhpOffice\PhpSpreadsheet\Style\Protection::PROTECTION_UNPROTECTED);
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
    $parents = [['id' => 2, 'name' => '=1+1', 'instances_id' => 1, 'parentId' => null], ['id' => 4, 'name' => 'Éclairage', 'instances_id' => 1, 'parentId' => null]];
    $rows = [4 => ['de' => ["{$t}_name" => 'Beleuchtung', "{$t}_slug" => 'beleuchtung']]];
    $sheet = roundTrip($entity, $parents, $rows, $languages)->getSheetByName('Translations');
    check("$entity name", '=1+1', $sheet->getCell('B2')->getValue());
    check("$entity name type", DataType::TYPE_STRING, $sheet->getCell('B2')->getDataType());
    check("$entity name_fr prefilled", 'Éclairage', $sheet->getCell('C3')->getValue());
    check("$entity name_de stored", 'Beleuchtung', $sheet->getCell('E3')->getValue());
    check("$entity slug_de stored", 'beleuchtung', $sheet->getCell('F3')->getValue());
    check("$entity meta", $entity, roundTrip($entity, $parents, $rows, $languages)->getSheetByName('meta')->getCell('B1')->getValue());
}
echo "OK\n";
