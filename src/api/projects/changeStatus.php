<?php
require_once __DIR__ . '/../apiHeadSecure.php';
require_once __DIR__ . '/../../common/libs/bCMS/blockedPeriodStore.php';


if (!$AUTH->instancePermissionCheck("PROJECTS:EDIT:STATUS") or !isset($_POST['projects_id'])) die("404");

$DBLIB->where("instances_id", $AUTH->data['instance']['instances_id']);
$projectsStatuses = $DBLIB->get("projectsStatuses");
$projectsStatusesWithKeys = [];
foreach ($projectsStatuses as $projectStatus) {
    $projectsStatusesWithKeys[$projectStatus['projectsStatuses_id']] = $projectStatus;
}

function changeStatus($projectID, $status) {
    global $DBLIB, $AUTH, $bCMS, $projectsStatusesWithKeys;
    $DBLIB->where("projects.instances_id", $AUTH->data['instance']['instances_id']);
    $DBLIB->where("projects.projects_deleted", 0);
    $DBLIB->where("projects.projects_id", $projectID);
    $project = $DBLIB->getone("projects", ["projects_id", "projectsStatuses_id","projects_dates_use_start","projects_dates_use_end","projects_dates_deliver_start","projects_dates_deliver_end"]);
    if (!$project) finish(false);

    $thisStatus = $projectsStatusesWithKeys[$project['projectsStatuses_id']];
    $newStatus = $projectsStatusesWithKeys[$status];
    if (!$newStatus) finish(false, ["code"=>"UNKNOWN", "message"=> "Status not found"]);

    //Only going from released to locked down can create a clash: otherwise the assets are blocked already
    if ($newStatus["projectsStatuses_assetsReleased"] == 0 and (!$thisStatus or $thisStatus["projectsStatuses_assetsReleased"] == 1)) {
        $unavailableAssets = projectAssetClashes($project['projects_id'], blockedPeriod($project));
        if (count($unavailableAssets) > 0) finish(true, null, ["changed" => false, "assets" => $unavailableAssets]);
    }

    $DBLIB->where("projects.projects_id", $project['projects_id']);
    $projectupdate =  $DBLIB->update("projects", ["projects.projectsStatuses_id" => $status]);
    if (!$projectupdate) finish(false);
    $bCMS->auditLog("UPDATE-STATUS", "projects", "Set the status to ". $newStatus['projectsStatuses_name'], $AUTH->data['users_userid'],null, $projectID);
}

//update this project
changeStatus($_POST['projects_id'],$_POST['projectsStatuses_id']);

//Update any sub-projects that follow their parent project's status
$DBLIB->where("projects.instances_id", $AUTH->data['instance']['instances_id']);
$DBLIB->where("projects.projects_deleted", 0);
$DBLIB->where("projects.projects_parent_project_id", $_POST['projects_id']);
$DBLIB->where("projects.projects_status_follow_parent", 1);
$subProjects = $DBLIB->get("projects", null, ["projects_id"]);

foreach ($subProjects as $key => $value) {
    changeStatus($value['projects_id'],$_POST['projectsStatuses_id']);
}

finish(true, null, ["changed" => true]);

/** @OA\Post(
 *     path="/projects/changeStatus.php", 
 *     summary="Change Status", 
 *     description="Change the status of a project  
Requires Instance Permission PROJECTS:EDIT:STATUS
", 
 *     operationId="changeStatus", 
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
 *         name="projects_status",
 *         in="query",
 *         description="Project Status",
 *         required="true", 
 *         @OA\Schema(
 *             type="number"), 
 *         ), 
 * )
 */