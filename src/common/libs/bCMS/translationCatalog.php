<?php
/**
 * Shapes catalogue parents and their stored translations for the read endpoint. No database.
 */
require_once __DIR__ . '/translationEntities.php';

/**
 * The slug the catalogue returns: the stored one, or the name (trimmed) when none is stored. Slugs
 * are free text; the public site turns them into URLs and resolves duplicates.
 */
function translationCatalogSlug(?string $stored, string $name): string {
    return trim((string)$stored) !== '' ? (string)$stored : trim($name);
}

/**
 * Public list items for one entity. Each item has id, name, slug (the stored English slug, else
 * the name), the parent reference (groupId for categories, categoryId for asset types), the raw
 * English description (asset types only) and translations: an object keyed by language code,
 * holding only configured languages that have a stored row, each with name, slug (stored, else the
 * translated name) and (asset types) description. Internal fields (instances_id, hashes) are never
 * returned.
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
        $item = ['id' => $parent['id'], 'name' => $parent['name'], 'slug' => translationCatalogSlug($parent['slug'] ?? null, (string)$parent['name'])];
        if ($refKey !== null) $item[$refKey] = $parent['parentId'];
        if ($e['hasDescription']) $item['description'] = (string)($parent['description'] ?? '');
        $translations = [];
        foreach ($codes as $code) {
            $row = $rowsByParent[$parent['id']][$code] ?? null;
            if ($row === null) continue;
            $name = (string)$row["{$t}_name"];
            $translation = ['name' => $name, 'slug' => translationCatalogSlug($row["{$t}_slug"] ?? null, $name)];
            if ($e['hasDescription']) $translation['description'] = (string)($row["{$t}_description"] ?? '');
            $translations[$code] = $translation;
        }
        $item['translations'] = (object)$translations;
        $items[] = $item;
    }
    return $items;
}
