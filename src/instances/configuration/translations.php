<?php
require_once __DIR__ . '/../../common/headSecure.php';
require_once __DIR__ . '/../../common/libs/bCMS/translationStore.php';

$PAGEDATA['pageConfig'] = ["TITLE" => "Translations", "BREADCRUMB" => false];

$canTypes = $AUTH->instancePermissionCheck("ASSETS:ASSET_TYPES:EDIT");
$canCategories = $AUTH->instancePermissionCheck("ASSETS:ASSET_CATEGORIES:EDIT");
if (!$canTypes && !$canCategories) die($TWIG->render('404.twig', $PAGEDATA));

// The endpoints do the real authorisation: the page only hides what this user cannot use
$canShared = (bool)$AUTH->serverPermissionCheck("ASSETS:EDIT:ANY_ASSET_TYPE");
$instanceId = (int)$AUTH->data['instance']['instances_id'];

$PAGEDATA['translationLanguages'] = parseTranslationLanguages(getenv('TRANSLATION_LANGUAGES') ?: null);
$PAGEDATA['translationTabs'] = ['assetTypes' => $canTypes, 'assetCategories' => $canCategories, 'assetCategoriesGroups' => $canCategories];
$PAGEDATA['translationCanShared'] = $canShared;

// Groups and categories holding no asset type with assets are marked inactive: the page lists
// them only while "Include asset types without assets" is ticked
$active = translationActive($instanceId);
$listParents = function (string $entity) use ($instanceId, $active) {
    return array_map(fn($p) => ['id' => $p['id'], 'name' => $p['name'], 'shared' => $p['instances_id'] === null, 'active' => isset($active[$entity][$p['id']])],
        translationParents($entity, $instanceId, true));
};
// Dropdown sources: categories are filtered by group, asset types by category or group. Shared
// groups and categories are listed for everyone: they only filter, the export stays in scope
$PAGEDATA['translationGroups'] = $canTypes || $canCategories ? $listParents('assetCategoriesGroups') : [];
$PAGEDATA['translationCategories'] = $canTypes ? $listParents('assetCategories') : [];

echo $TWIG->render('instances/configuration/instances_configuration_translations.twig', $PAGEDATA);
?>
