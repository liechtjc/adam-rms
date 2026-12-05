<?php
/**
 * Rules for the "My Maintenance Jobs" list on the dashboard.
 */

/**
 * @param array $jobs  Open maintenance jobs with maintenanceJobs_id, _priority (1 is the most urgent), _timestamp_due and _assets
 * @param int   $now   Current timestamp
 * @param int   $limit Number of jobs shown, overdue ones included
 * @return array Jobs in display order, each with board_urgent, board_overdue, board_assetId and board_moreAssets
 */
function buildMaintenanceBoard(array $jobs, int $now, int $limit = 5): array
{
    $key = function ($job) {
        $due = $job['maintenanceJobs_timestamp_due'] ? strtotime($job['maintenanceJobs_timestamp_due']) : PHP_INT_MAX;
        return [(int) $job['maintenanceJobs_priority'], $due, (int) $job['maintenanceJobs_id']];
    };
    usort($jobs, function ($a, $b) use ($key) {
        return $key($a) <=> $key($b);
    });

    $rows = [];
    foreach (array_slice($jobs, 0, $limit) as $job) {
        $assets = array_values(array_filter(array_map('intval', explode(",", (string) $job['maintenanceJobs_assets']))));
        $job['board_urgent'] = in_array((int) $job['maintenanceJobs_priority'], [1, 2]); //Emergency and Business Critical
        $job['board_overdue'] = $job['maintenanceJobs_timestamp_due'] && strtotime($job['maintenanceJobs_timestamp_due']) < $now;
        $job['board_assetId'] = $assets[0] ?? null;
        $job['board_moreAssets'] = max(count($assets) - 1, 0);
        $rows[] = $job;
    }
    return $rows;
}
