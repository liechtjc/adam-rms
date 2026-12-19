<?php
require_once __DIR__ . '/blockedPeriod.php';

/*
 * Database access for the rules in blockedPeriod.php
 */

/**
 * The live bookings which hold an asset: projects whose status has not released its assets
 *
 * @param int      $assetId
 * @param int|null $ignoreProjectId  A project to leave out
 * @param int|null $includeProjectId A project which counts whatever its status
 */
function assetBookings($assetId, $ignoreProjectId = null, $includeProjectId = null) {
    global $DBLIB;
    $DBLIB->join("projects", "assetsAssignments.projects_id=projects.projects_id", "LEFT");
    $DBLIB->join("projectsStatuses", "projects.projectsStatuses_id=projectsStatuses.projectsStatuses_id", "LEFT");
    $DBLIB->join("assets", "assetsAssignments.assets_id=assets.assets_id", "LEFT");
    $DBLIB->join("assetTypes", "assets.assetTypes_id=assetTypes.assetTypes_id", "LEFT");
    $DBLIB->where("assetsAssignments.assets_id", $assetId);
    $DBLIB->where("assetsAssignments.assetsAssignments_deleted", 0);
    $DBLIB->where("projects.projects_deleted", 0);
    if ($ignoreProjectId !== null) $DBLIB->where("projects.projects_id", $ignoreProjectId, "!=");
    if ($includeProjectId !== null) $DBLIB->where("(projectsStatuses.projectsStatuses_assetsReleased = 0 OR projects.projects_id = ?)", [$includeProjectId]);
    else $DBLIB->where("projectsStatuses.projectsStatuses_assetsReleased", 0);
    return $DBLIB->get("assetsAssignments", null, ["assetsAssignments.assetsAssignments_id", "assetsAssignments.assets_id", "assetsAssignments.projects_id", "projects.projects_name", "projects.projects_dates_use_start", "projects.projects_dates_use_end", "projects.projects_dates_deliver_start", "projects.projects_dates_deliver_end", "assetTypes.assetTypes_name", "assets.assets_tag"]) ?: [];
}

/**
 * The assets of a project which other projects hold during a period: one entry per clashing assignment,
 * naming the other project, with old_assetsAssignments_id as this project's assignment
 *
 * @param int        $projectId
 * @param array|null $period       See clashingBookings
 * @param array|null $periodBefore See clashingBookings
 */
function projectAssetClashes($projectId, $period, $periodBefore = null) {
    global $DBLIB;
    $DBLIB->where("assetsAssignments.assetsAssignments_deleted", 0);
    $DBLIB->where("assetsAssignments.projects_id", $projectId);
    $assignments = $DBLIB->get("assetsAssignments", null, ["assetsAssignments.assets_id", "assetsAssignments.assetsAssignments_id"]) ?: [];
    $clashes = [];
    foreach ($assignments as $assignment) {
        $bookings = clashingBookings(assetBookings($assignment['assets_id'], $projectId), $period, $periodBefore);
        if ($bookings) $clashes[] = $bookings[0] + ["old_assetsAssignments_id" => $assignment['assetsAssignments_id']];
    }
    return $clashes;
}
