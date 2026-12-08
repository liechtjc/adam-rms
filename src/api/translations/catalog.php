<?php
require_once __DIR__ . '/../apiHeadSecure.php';
require_once __DIR__ . '/../../common/libs/bCMS/translationStore.php';
require_once __DIR__ . '/../../common/libs/bCMS/translationCatalog.php';

if (!$AUTH->instancePermissionCheck("ASSETS:ASSET_CATEGORIES:VIEW")) finish(false, ["code" => "AUTH-ERROR", "message" => "No auth for action"]);

$languages = parseTranslationLanguages(getenv('TRANSLATION_LANGUAGES') ?: null);
$instanceId = (int)$AUTH->data['instance']['instances_id'];

// Own plus shared parents, always read-only; one translation query per entity
$result = ['languages' => array_column($languages, 'code')];
foreach (['groups' => 'assetCategoriesGroups', 'categories' => 'assetCategories', 'assetTypes' => 'assetTypes'] as $key => $entityName) {
    $parents = translationParents($entityName, $instanceId, true);
    $rowsByParent = translationRows($entityName, array_column($parents, 'id'));
    $result[$key] = translationCatalogShape($parents, $rowsByParent, $languages, $entityName);
}
finish(true, null, $result);

/** @OA\Post(
 *     path="/translations/catalog.php",
 *     summary="Read Translation Catalogue",
 *     description="Returns the English catalogue (groups, categories, asset types) of the current business plus shared entries, each with its stored translations keyed by language code. Read-only. Needs the instance permission ASSETS:ASSET_CATEGORIES:VIEW.",
 *     operationId="readTranslationCatalog",
 *     tags={"translations"},
 *     @OA\Response(
 *         response="200",
 *         description="Success",
 *         @OA\MediaType(
 *             mediaType="application/json",
 *             @OA\Schema(
 *                 @OA\Property(property="result", type="boolean", description="Whether the request was successful"),
 *                 @OA\Property(property="response", type="object", description="The configured language codes, and the groups, categories and assetTypes lists"),
 *             )
 *         ),
 *     ),
 * )
 */
