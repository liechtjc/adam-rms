<?php
require __DIR__ . '/../src/common/libs/bCMS/translationCatalog.php';

function check($label, $expected, $actual) {
    if (json_encode($expected) !== json_encode($actual)) { echo "FAIL $label: " . json_encode($actual) . " (expected " . json_encode($expected) . ")\n"; exit(1); }
}

$languages = [['code' => 'fr', 'required' => true], ['code' => 'de', 'required' => false]];

// Asset types: raw description, translations only for stored configured languages
$parents = [
    ['id' => 1, 'name' => 'Cable', 'description' => "Intro\n##Spec##\nx", 'instances_id' => 5, 'parentId' => 9],
    ['id' => 2, 'name' => 'Lamp', 'description' => '', 'instances_id' => null, 'parentId' => null],
];
$rows = [
    1 => [
        'fr' => ['assetTypesTranslations_name' => 'Câble', 'assetTypesTranslations_slug' => 'cable', 'assetTypesTranslations_description' => null],
        'xx' => ['assetTypesTranslations_name' => 'Zed', 'assetTypesTranslations_slug' => 'zed', 'assetTypesTranslations_description' => 'z'],
    ],
];
$out = translationCatalogShape($parents, $rows, $languages, 'assetTypes');
check('types count', 2, count($out));
check('type 1', ['id' => 1, 'name' => 'Cable', 'categoryId' => 9, 'description' => "Intro\n##Spec##\nx",
    'translations' => ['fr' => ['name' => 'Câble', 'slug' => 'cable', 'description' => '']]], $out[0]);
check('type 2 key order and null category', ['id', 'name', 'categoryId', 'description', 'translations'], array_keys($out[1]));
check('type 2 null category', null, $out[1]['categoryId']);
check('empty translations is an object', '{}', json_encode($out[1]['translations']));
check('json of type 1 omits internal', false, str_contains(json_encode($out[0]), 'instances_id'));

// Categories: groupId, no description
$out = translationCatalogShape(
    [['id' => 3, 'name' => 'Audio', 'instances_id' => 5, 'parentId' => null]],
    [3 => ['de' => ['assetCategoriesTranslations_name' => 'Ton', 'assetCategoriesTranslations_slug' => null]]],
    $languages, 'assetCategories');
check('category', ['id' => 3, 'name' => 'Audio', 'groupId' => null, 'translations' => ['de' => ['name' => 'Ton', 'slug' => '']]], $out[0]);

// Groups: no parent key
$out = translationCatalogShape([['id' => 4, 'name' => 'Sound', 'instances_id' => null, 'parentId' => null]], [], $languages, 'assetCategoriesGroups');
check('group', ['id', 'name', 'translations'], array_keys($out[0]));
echo "OK\n";
