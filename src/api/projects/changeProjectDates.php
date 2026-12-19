<?php
require_once __DIR__ . '/../apiHeadSecure.php';
require_once __DIR__ . '/../../common/libs/bCMS/blockedPeriodStore.php';

if (!$AUTH->instancePermissionCheck("PROJECTS:EDIT:DATES") or !isset($_POST['projects_id'])) die("404");

$newDates = ["projects_dates_use_start" => date ("Y-m-d H:i:s", strtotime($_POST['projects_dates_use_start'])), "projects_dates_use_end" => date ("Y-m-d H:i:s", strtotime($_POST['projects_dates_use_end']))];

$DBLIB->where("projects.instances_id", $AUTH->data['instance']['instances_id']);
$DBLIB->where("projects.projects_deleted", 0);
$DBLIB->where("projects.projects_id", $_POST['projects_id']);
$project = $DBLIB->getone("projects", ["projects_id","projects_dates_use_start","projects_dates_use_end","projects_dates_deliver_start","projects_dates_deliver_end"]);
if (!$project) finish(false);

//Pick-up and return block equipment too, so look for clashes the new dates would create
$unavailableAssets = projectAssetClashes($project['projects_id'], blockedPeriod(array_merge($project, $newDates)), blockedPeriod($project));
if (count($unavailableAssets) > 0) finish(true, null, ["changed" => false, "assets" => $unavailableAssets]);

$DBLIB->where("projects.projects_id", $project['projects_id']);
if (!$DBLIB->update("projects", $newDates)) finish(false);

$bCMS->auditLog("CHANGE-DATE", "projects", "Set the start date to ". date ("D jS M Y h:i:sa", strtotime($_POST['projects_dates_use_start'])) . "\nSet the end date to ". date ("D jS M Y h:i:sa", strtotime($_POST['projects_dates_use_end'])), $AUTH->data['users_userid'],null, $_POST['projects_id']);
finish(true, null, ["changed" => true]);

/** @OA\Post(
 *     path="/projects/changeProjectDates.php", 
 *     summary="Change Project Dates", 
 *     description="Change the start and end dates of a project  
Requires Instance Permission PROJECTS:EDIT:DATES
", 
 *     operationId="changeProjectDates", 
 *     tags={"projects"}, 
 *     @OA\Response(
 *         response="200", 
 *         description="Success",
 *         @OA\MediaType(
 *             mediaType="application/json", 
 *             @OA\Schema( 
 *                 type="object", 
 *                 @OA\Property(
 *                     property="result", 
 *                     type="boolean", 
 *                     description="Whether the request was successful",
 *                 ),
 *             ),
 *         ),
 *     ), 
 *     @OA\Response(
 *         response="404", 
 *         description="Permission Error",
 *     ), 
 *     @OA\Parameter(
 *         name="projects_id",
 *         in="query",
 *         description="Project ID",
 *         required="true", 
 *         @OA\Schema(
 *             type="number"), 
 *         ), 
 *     @OA\Parameter(
 *         name="projects_dates_use_start",
 *         in="query",
 *         description="Start Date/Time",
 *         required="true", 
 *         @OA\Schema(
 *             type="string"), 
 *         ), 
 *     @OA\Parameter(
 *         name="projects_dates_use_end",
 *         in="query",
 *         description="End Date/Time",
 *         required="true", 
 *         @OA\Schema(
 *             type="string"), 
 *         ), 
 * )
 */