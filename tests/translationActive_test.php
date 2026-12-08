<?php
require __DIR__ . '/../src/common/libs/bCMS/translationActive.php';

function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . " (expected " . json_encode($expected) . ")\n"; exit(1); }
}

$type = fn(int $id, ?int $category) => ['id' => $id, 'name' => "T$id", 'description' => '', 'instances_id' => null, 'parentId' => $category];
$category = fn(int $id, ?int $group) => ['id' => $id, 'name' => "C$id", 'instances_id' => null, 'parentId' => $group];

// Groups 1 and 2; categories 10, 11 (group 1), 20 (group 2), 30 (no group); types under them
$types = [$type(100, 10), $type(101, 10), $type(110, 11), $type(200, 20), $type(300, 30), $type(400, null)];
$categories = [$category(10, 1), $category(11, 1), $category(20, 2), $category(30, null)];

// Type 101 has a live asset: type, its category and its group are active, nothing else
$active = translationActiveSets([101], $types, $categories);
check('one active type', [101 => true], $active['assetTypes']);
check('its category', [10 => true], $active['assetCategories']);
check('its group', [1 => true], $active['assetCategoriesGroups']);

// No live asset anywhere: nothing is active
$active = translationActiveSets([], $types, $categories);
check('none types', [], $active['assetTypes']);
check('none categories', [], $active['assetCategories']);
check('none groups', [], $active['assetCategoriesGroups']);

// Several types in several categories; a group counts once
$active = translationActiveSets([100, 101, 110, 300], $types, $categories);
check('several types', [100 => true, 101 => true, 110 => true, 300 => true], $active['assetTypes']);
check('several categories', [10 => true, 11 => true, 30 => true], $active['assetCategories']);
check('group of several categories once, no group for a category without one', [1 => true], $active['assetCategoriesGroups']);

// A type without a category is active but activates no category
$active = translationActiveSets([400], $types, $categories);
check('type without category', [400 => true], $active['assetTypes']);
check('type without category no category', [], $active['assetCategories']);

// An active id that is not among the visible types (another business's private type) activates nothing
$active = translationActiveSets([999], $types, $categories);
check('invisible type', [], $active['assetTypes']);
check('invisible type no category', [], $active['assetCategories']);

// An active type whose category is not visible (deleted, or under a deleted group) activates no group
$active = translationActiveSets([200], $types, [$category(10, 1), $category(11, 1)]);
check('hidden category type still active', [200 => true], $active['assetTypes']);
check('hidden category not active', [], $active['assetCategories']);
check('hidden category no group', [], $active['assetCategoriesGroups']);

// Ids read from the database as strings are accepted
$active = translationActiveSets(['110'], $types, $categories);
check('string ids', [110 => true], $active['assetTypes']);
check('string ids group', [1 => true], $active['assetCategoriesGroups']);

// Filtering keeps the order and renumbers the list
$active = translationActiveSets([300, 100], $types, $categories);
check('only active types', [100, 300], array_column(translationOnlyActive($types, $active['assetTypes']), 'id'));
check('only active list is renumbered', [0, 1], array_keys(translationOnlyActive($types, $active['assetTypes'])));
check('only active categories', [10, 30], array_column(translationOnlyActive($categories, $active['assetCategories']), 'id'));
check('only active of nothing', [], translationOnlyActive([], $active['assetTypes']));

echo "OK\n";
