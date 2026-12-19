<?php
/**
 * API
 * \projects\followParentStatus.php
 * Set whether a subproject follows the status of its parent project
 *
 * Arguments:
 *  - projects_id: a project
 *  - follow: boolean to follow or not
 */

require_once __DIR__ . '/../apiHeadSecure.php';
require_once __DIR__ . '/../../common/libs/bCMS/blockedPeriodStore.php';

if (!$AUTH->instancePermissionCheck("PROJECTS:CREATE") or !isset($_POST['projects_id']) or !isset($_POST['follow'])) finish(false);



if ($_POST['follow'] === 'true') {
    // Get project
    $DBLIB->where("projects.instances_id", $AUTH->data['instance']['instances_id']);
    $DBLIB->where("projects.projects_deleted", 0);
    $DBLIB->where("projects.projects_id", $_POST['projects_id']);
    $DBLIB->where("projects.projects_parent_project_id", NULL, 'IS NOT');
    $project = $DBLIB->getone("projects", ["projects_id", "projects_parent_project_id", "projectsStatuses_id", "projects_dates_use_start", "projects_dates_use_end", "projects_dates_deliver_start", "projects_dates_deliver_end"]);
    if (!$project) finish(false);

    //get parent project status
    $DBLIB->where("projects.instances_id", $AUTH->data['instance']['instances_id']);
    $DBLIB->where("projects.projects_deleted", 0);
    $DBLIB->where("projects.projects_id", $project['projects_parent_project_id']);
    $parentProject = $DBLIB->getone("projects", ["projectsStatuses_id"]);
    if (!$parentProject) finish(false);

    //Taking the parent's status can lock down released assets, which must not clash
    $DBLIB->where("instances_id", $AUTH->data['instance']['instances_id']);
    $statuses = array_column($DBLIB->get("projectsStatuses", null, ["projectsStatuses_id", "projectsStatuses_assetsReleased"]), "projectsStatuses_assetsReleased", "projectsStatuses_id");
    if (($statuses[$parentProject['projectsStatuses_id']] ?? null) == 0 and ($statuses[$project['projectsStatuses_id']] ?? 1) == 1) {
        $unavailableAssets = projectAssetClashes($project['projects_id'], blockedPeriod($project));
        if (count($unavailableAssets) > 0) finish(true, null, ["changed" => false, "assets" => $unavailableAssets]);
    }

    //set subproject status to parent project status
    $DBLIB->where("projects.instances_id", $AUTH->data['instance']['instances_id']);
    $DBLIB->where("projects.projects_deleted", 0);
    $DBLIB->where("projects.projects_id", $_POST['projects_id']);
    $DBLIB->update("projects", ["projectsStatuses_id" => $parentProject['projectsStatuses_id'], "projects_status_follow_parent" => 1]);
    
    finish(true, null, ["changed" => true]);
} else {
    //stop following parent status
    $DBLIB->where("projects.instances_id", $AUTH->data['instance']['instances_id']);
    $DBLIB->where("projects.projects_deleted", 0);
    $DBLIB->where("projects.projects_id", $_POST['projects_id']);
    $DBLIB->update("projects", ["projects_status_follow_parent" => 0]);

    finish(true, null, ["changed" => true]);
}

/** @OA\Post(
 *     path="/projects/followParentStatus.php", 
 *     summary="Follow Parent Status", 
 *     description="Change whether a project follows the status of its parent project  
Requires Instance Permission PROJECTS:CREATE
", 
 *     operationId="followParentStatus", 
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
 *         name="follow",
 *         in="query",
 *         description="Follow Parent Status",
 *         required="true", 
 *         @OA\Schema(
 *             type="boolean"), 
 *         ), 
 * )
 */