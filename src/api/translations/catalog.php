<?php
require_once __DIR__ . '/../apiHeadSecure.php';
require_once __DIR__ . '/../../common/libs/bCMS/translationStore.php';
require_once __DIR__ . '/../../common/libs/bCMS/translationCatalog.php';

if (!$AUTH->instancePermissionCheck("ASSETS:ASSET_CATEGORIES:VIEW")) finish(false, ["code" => "AUTH-ERROR", "message" => "No auth for action"]);

$languages = parseTranslationLanguages(getenv('TRANSLATION_LANGUAGES') ?: null);
$instanceId = (int)$AUTH->data['instance']['instances_id'];
// By default only asset types with a live asset, and the categories and groups holding them
$includeInactive = (string)($_POST['includeInactive'] ?? $_GET['includeInactive'] ?? '0') === '1';

// Own plus shared parents, always read-only; one translation query per entity
$entities = ['groups' => 'assetCategoriesGroups', 'categories' => 'assetCategories', 'assetTypes' => 'assetTypes'];
$parentsOf = [];
foreach ($entities as $entityName) $parentsOf[$entityName] = translationParents($entityName, $instanceId, true);
$active = $includeInactive ? null : translationActiveSets(translationActiveTypeIds($instanceId), $parentsOf['assetTypes'], $parentsOf['assetCategories']);
$result = ['languages' => array_column($languages, 'code')];
foreach ($entities as $key => $entityName) {
    $parents = $active === null ? $parentsOf[$entityName] : translationOnlyActive($parentsOf[$entityName], $active[$entityName]);
    $rowsByParent = translationRows($entityName, array_column($parents, 'id'));
    $result[$key] = translationCatalogShape($parents, $rowsByParent, $languages, $entityName);
}
finish(true, null, $result);

/** @OA\Post(
 *     path="/translations/catalog.php",
 *     summary="Read Translation Catalogue",
 *     description="Returns the English catalogue (groups, categories, asset types) of the current business plus shared entries, each with its stored translations keyed by language code. Every item has a slug (the stored English slug, else the name) and so has every translation (the stored slug, else the translated name). Slugs are free text, not URL-ready and not unique: the public site normalises them (accents, case, length), resolves duplicates and ends asset type URLs with the id. By default only asset types with at least one asset (not deleted, no end date in the past; for a shared type the assets of any business count) are listed, with the categories and groups that hold them; includeInactive=1 lists everything. Read-only. Needs the instance permission ASSETS:ASSET_CATEGORIES:VIEW.",
 *     operationId="readTranslationCatalog",
 *     tags={"translations"},
 *     @OA\Parameter(name="includeInactive", in="query", description="1 to also list asset types without assets, and the categories and groups holding none (POST field or query string)", required="false", @OA\Schema(type="integer")),
 *     @OA\Response(
 *         response="200",
 *         description="Success",
 *         @OA\MediaType(
 *             mediaType="application/json",
 *             @OA\Schema(
 *                 @OA\Property(property="result", type="boolean", description="Whether the request was successful"),
 *                 @OA\Property(property="response", type="object", description="languages (the configured codes), and the groups, categories and assetTypes lists: id, name, slug, groupId (categories) or categoryId (asset types), description (asset types, raw), translations ({code: {name, slug, description (asset types)}}, only languages with a stored translation)"),
 *             )
 *         ),
 *     ),
 * )
 */
