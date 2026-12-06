<?php
require __DIR__ . '/../src/common/libs/bCMS/maintenanceBoard.php';
date_default_timezone_set('Europe/Zurich');
$now = strtotime('2026-12-05 12:00:00');
function j($id, $priority, $due, $assets = "") {
    return ["maintenanceJobs_id" => $id, "maintenanceJobs_priority" => $priority, "maintenanceJobs_timestamp_due" => $due, "maintenanceJobs_assets" => $assets];
}
function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . "\n"; exit(1); }
}
$rows = buildMaintenanceBoard([
    j(1, 5, '2026-12-01 09:00:00'),
    j(2, 1, null),
    j(3, 1, '2026-12-20 09:00:00', "7,9,12"),
    j(4, 2, '2026-12-02 09:00:00'),
    j(5, 3, '2026-12-06 09:00:00', "4"),
    j(6, 10, '2026-11-01 09:00:00'),
    j(7, 1, '2026-12-05 11:59:00'),
], $now);
check('priority then due date, no date last, five including overdue', [7, 3, 2, 4, 5], array_column($rows, 'maintenanceJobs_id'));
check('red lines are Emergency and Business Critical only', [true, true, true, true, false], array_column($rows, 'board_urgent'));
check('overdue', [true, false, false, true, false], array_column($rows, 'board_overdue'));
check('first asset', [null, 7, null, null, 4], array_column($rows, 'board_assetId'));
check('further assets', [0, 2, 0, 0, 0], array_column($rows, 'board_moreAssets'));
echo "OK\n";
