<?php
/**
 * Shapes catalogue parents and their stored translations for the read endpoint. No database.
 */
require_once __DIR__ . '/translationEntities.php';

/**
 * Public list items for one entity. Each item has id, name, the parent reference (groupId for
 * categories, categoryId for asset types), the raw English description (asset types only) and
 * translations: an object keyed by language code, holding only configured languages that have a
 * stored row. Internal fields (instances_id, hashes) are never returned.
 *
 * @param array $parents normalised rows from translationParents()
 * @param array $rowsByParent translationRows() result, [parentId][language]
 * @param array $languages configured languages, each with a 'code'
 */
function translationCatalogShape(array $parents, array $rowsByParent, array $languages, string $entity): array {
    $e = translationEntity($entity);
    $t = $e['transTable'];
    $refKey = ['assetTypes' => 'categoryId', 'assetCategories' => 'groupId', 'assetCategoriesGroups' => null][$entity];
    $codes = array_column($languages, 'code');
    $items = [];
    foreach ($parents as $parent) {
        $item = ['id' => $parent['id'], 'name' => $parent['name']];
        if ($refKey !== null) $item[$refKey] = $parent['parentId'];
        if ($e['hasDescription']) $item['description'] = (string)($parent['description'] ?? '');
        $translations = [];
        foreach ($codes as $code) {
            $row = $rowsByParent[$parent['id']][$code] ?? null;
            if ($row === null) continue;
            $translation = ['name' => (string)$row["{$t}_name"], 'slug' => (string)($row["{$t}_slug"] ?? '')];
            if ($e['hasDescription']) $translation['description'] = (string)($row["{$t}_description"] ?? '');
            $translations[$code] = $translation;
        }
        $item['translations'] = (object)$translations;
        $items[] = $item;
    }
    return $items;
}
