<?php
require __DIR__ . '/../src/common/libs/bCMS/translationCatalog.php';

function check($label, $expected, $actual) {
    if (json_encode($expected) !== json_encode($actual)) { echo "FAIL $label: " . json_encode($actual) . " (expected " . json_encode($expected) . ")\n"; exit(1); }
}

$languages = [['code' => 'fr', 'required' => true], ['code' => 'de', 'required' => false]];

// Slug: the stored one, else the name (trimmed); a stored slug is returned as stored
check('slug stored', 'Appareils photo / Caméras', translationCatalogSlug('Appareils photo / Caméras', 'Caméras'));
check('slug null falls back to the name', 'Cable', translationCatalogSlug(null, ' Cable '));
check('slug empty falls back to the name', 'Cable', translationCatalogSlug('', 'Cable'));
check('slug blank falls back to the name', 'Cable', translationCatalogSlug('   ', 'Cable'));

// Asset types: raw description, English slug, translations only for stored configured languages
$parents = [
    ['id' => 1, 'name' => 'Cable', 'slug' => 'Cable XLR / 3 pin', 'description' => "Intro\n##Spec##\nx", 'instances_id' => 5, 'parentId' => 9],
    ['id' => 2, 'name' => ' Lamp ', 'slug' => '', 'description' => '', 'instances_id' => null, 'parentId' => null],
];
$rows = [
    1 => [
        'fr' => ['assetTypesTranslations_name' => 'Câble', 'assetTypesTranslations_slug' => 'Câble XLR', 'assetTypesTranslations_description' => null],
        'de' => ['assetTypesTranslations_name' => 'Kabel ', 'assetTypesTranslations_slug' => null, 'assetTypesTranslations_description' => 'Text'],
        'xx' => ['assetTypesTranslations_name' => 'Zed', 'assetTypesTranslations_slug' => 'zed', 'assetTypesTranslations_description' => 'z'],
    ],
];
$out = translationCatalogShape($parents, $rows, $languages, 'assetTypes');
check('types count', 2, count($out));
check('type 1', ['id' => 1, 'name' => 'Cable', 'slug' => 'Cable XLR / 3 pin', 'categoryId' => 9, 'description' => "Intro\n##Spec##\nx",
    'translations' => [
        'fr' => ['name' => 'Câble', 'slug' => 'Câble XLR', 'description' => ''],
        'de' => ['name' => 'Kabel ', 'slug' => 'Kabel', 'description' => 'Text'],
    ]], $out[0]);
check('type 2 key order and null category', ['id', 'name', 'slug', 'categoryId', 'description', 'translations'], array_keys($out[1]));
check('type 2 null category', null, $out[1]['categoryId']);
check('type 2 English slug falls back to the name', 'Lamp', $out[1]['slug']);
check('empty translations is an object', '{}', json_encode($out[1]['translations']));
check('json of type 1 omits internal', false, str_contains(json_encode($out[0]), 'instances_id'));
// A parent without a slug key (no English slug column read) falls back to the name too
$out = translationCatalogShape([['id' => 3, 'name' => 'Stand', 'description' => '', 'instances_id' => 5, 'parentId' => 9]], [], $languages, 'assetTypes');
check('no slug key falls back', 'Stand', $out[0]['slug']);

// Categories: groupId, no description
$out = translationCatalogShape(
    [['id' => 3, 'name' => 'Audio', 'slug' => 'Audio', 'instances_id' => 5, 'parentId' => null]],
    [3 => ['de' => ['assetCategoriesTranslations_name' => 'Ton', 'assetCategoriesTranslations_slug' => null]]],
    $languages, 'assetCategories');
check('category', ['id' => 3, 'name' => 'Audio', 'slug' => 'Audio', 'groupId' => null, 'translations' => ['de' => ['name' => 'Ton', 'slug' => 'Ton']]], $out[0]);

// Groups: no parent key
$out = translationCatalogShape([['id' => 4, 'name' => 'Sound', 'slug' => null, 'instances_id' => null, 'parentId' => null]], [], $languages, 'assetCategoriesGroups');
check('group', ['id', 'name', 'slug', 'translations'], array_keys($out[0]));
check('group slug falls back', 'Sound', $out[0]['slug']);
echo "OK\n";
