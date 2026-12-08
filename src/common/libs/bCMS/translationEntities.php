<?php
/**
 * The three catalogue levels that can be translated, as data. No query code lives here: the
 * queries in translationStore.php are written once and driven by these definitions.
 *
 * Keys: parentTable, parentIdColumn, nameColumn, deletedColumn (null when the table has no
 * soft delete: asset types), transTable, editPermission (instance permission needed to edit),
 * hasDescription, descriptionColumn (null without one), scopeColumn (owner instance, NULL
 * for shared rows), parentRefColumn (column pointing at the parent level, null for groups),
 * refTable and refDeletedColumn (the table parentRefColumn points at and its soft-delete column,
 * or null: rows whose referenced row is deleted are hidden, as elsewhere in the app; the
 * referenced table shares the column name of parentRefColumn, and a NULL reference is kept).
 * Translation columns are named "<transTable>_<field>" and share the parent id column name.
 */
function translationEntity(string $entity): array {
    static $entities = [
        'assetTypes' => [
            'parentTable' => 'assetTypes',
            'parentIdColumn' => 'assetTypes_id',
            'nameColumn' => 'assetTypes_name',
            'deletedColumn' => null,
            'transTable' => 'assetTypesTranslations',
            'editPermission' => 'ASSETS:ASSET_TYPES:EDIT',
            'hasDescription' => true,
            'descriptionColumn' => 'assetTypes_description',
            'scopeColumn' => 'instances_id',
            'parentRefColumn' => 'assetCategories_id',
            'refTable' => null,
            'refDeletedColumn' => null,
        ],
        'assetCategories' => [
            'parentTable' => 'assetCategories',
            'parentIdColumn' => 'assetCategories_id',
            'nameColumn' => 'assetCategories_name',
            'deletedColumn' => 'assetCategories_deleted',
            'transTable' => 'assetCategoriesTranslations',
            'editPermission' => 'ASSETS:ASSET_CATEGORIES:EDIT',
            'hasDescription' => false,
            'descriptionColumn' => null,
            'scopeColumn' => 'instances_id',
            'parentRefColumn' => 'assetCategoriesGroups_id',
            'refTable' => 'assetCategoriesGroups',
            'refDeletedColumn' => 'assetCategoriesGroups_deleted',
        ],
        'assetCategoriesGroups' => [
            'parentTable' => 'assetCategoriesGroups',
            'parentIdColumn' => 'assetCategoriesGroups_id',
            'nameColumn' => 'assetCategoriesGroups_name',
            'deletedColumn' => 'assetCategoriesGroups_deleted',
            'transTable' => 'assetCategoriesGroupsTranslations',
            'editPermission' => 'ASSETS:ASSET_CATEGORIES:EDIT',
            'hasDescription' => false,
            'descriptionColumn' => null,
            'scopeColumn' => 'instances_id',
            'parentRefColumn' => null,
            'refTable' => null,
            'refDeletedColumn' => null,
        ],
    ];
    if (!isset($entities[$entity])) throw new InvalidArgumentException("Unknown translation entity: $entity");
    return $entities[$entity];
}
