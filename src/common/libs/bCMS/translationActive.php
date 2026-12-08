<?php
/**
 * Which catalogue entries are active. An asset type is active when it has at least one live
 * asset; translationActiveTypeIds() in translationStore.php finds those with one query. A
 * category is active when it holds an active asset type, and a group when it holds an active
 * category. No database access here, so the rules are tested in tests/translationActive_test.php.
 */

/**
 * Active asset types, categories and groups, keyed by entity name, each a set of id => true.
 * Only the visible entries count: an active id missing from $types activates nothing, and an
 * active asset type whose category is missing from $categories (soft-deleted, or under a deleted
 * group) activates no category and no group.
 *
 * @param array $activeTypeIds Ids of asset types with a live asset (ints or numeric strings)
 * @param array[] $types Normalised asset type parents (parentId = category id), the visible ones
 * @param array[] $categories Normalised category parents (parentId = group id), the visible ones
 * @return array{assetTypes: array<int, true>, assetCategories: array<int, true>, assetCategoriesGroups: array<int, true>}
 */
function translationActiveSets(array $activeTypeIds, array $types, array $categories): array {
    $live = array_fill_keys(array_map('intval', $activeTypeIds), true);
    $sets = ['assetTypes' => [], 'assetCategories' => [], 'assetCategoriesGroups' => []];
    $holding = [];
    foreach ($types as $type) {
        if (!isset($live[(int)$type['id']])) continue;
        $sets['assetTypes'][(int)$type['id']] = true;
        if ($type['parentId'] !== null) $holding[(int)$type['parentId']] = true;
    }
    foreach ($categories as $category) {
        if (!isset($holding[(int)$category['id']])) continue;
        $sets['assetCategories'][(int)$category['id']] = true;
        if ($category['parentId'] !== null) $sets['assetCategoriesGroups'][(int)$category['parentId']] = true;
    }
    return $sets;
}

/**
 * The parents whose id is in $activeIds (one set from translationActiveSets()), in their order.
 *
 * @param array[] $parents Normalised parents
 * @param array<int, true> $activeIds
 * @return array[]
 */
function translationOnlyActive(array $parents, array $activeIds): array {
    return array_values(array_filter($parents, fn($parent) => isset($activeIds[(int)$parent['id']])));
}
