<?php
require __DIR__ . '/../src/common/libs/bCMS/projectBoard.php';
date_default_timezone_set('Europe/Zurich');
$now = strtotime('2026-12-04 12:00:00');
function p($id, $status, $start, $end = null) {
    return ["projects_id" => $id, "projectsStatuses_name" => $status, "projects_dates_use_start" => $start, "projects_dates_use_end" => $end];
}
function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . "\n"; exit(1); }
}
function ids($rows) { return array_column($rows, 'projects_id'); }

$set = [
    p(1, 'Confirmed', '2026-12-04 17:00:00'),
    p(2, 'Confirmed', '2026-12-05 09:00:00'),
    p(3, ' prep ', '2026-12-10 09:00:00'),
    p(4, 'Confirmed', '2026-12-01 09:00:00'),
    p(5, 'Quote Sent', '2026-12-04 00:00:00'),
    p(6, 'Added to RMS', '2026-12-03 09:00:00'),
    p(7, 'Prep', null),
    p(8, 'Cancelled', '2026-12-06 09:00:00'),
];
$deliver = buildProjectBoard($set, 'deliver', $now);
check('deliver order', [4, 1, 3], ids($deliver));
check('deliver overdue', [true, false, false], array_column($deliver, 'board_overdue'));
$follow = buildProjectBoard($set, 'followup', $now);
check('followup order', [5, 2], ids($follow));
check('followup never overdue', [false, false], array_column($follow, 'board_overdue'));

$back = buildProjectBoard([
    p(1, 'Dispatched', null, '2026-12-18 17:30:00'),
    p(2, 'Dispatched', null, '2026-12-04 11:00:00'),
    p(3, 'Prep', null, '2026-12-05 11:00:00'),
], 'return', $now);
check('return order', [2, 1], ids($back));
check('return overdue', [true, false], array_column($back, 'board_overdue'));

$many = [];
for ($i = 1; $i <= 7; $i++) $many[] = p($i, 'Prep', "2026-11-0$i 09:00:00");
for ($i = 11; $i <= 17; $i++) $many[] = p($i, 'Prep', "2026-12-$i 09:00:00");
check('all overdue plus five', [1, 2, 3, 4, 5, 6, 7, 11, 12, 13, 14, 15], ids(buildProjectBoard($many, 'deliver', $now)));

check('missing', ['Prep'], missingProjectBoardStatuses('deliver', ['confirmed ', 'Dispatched']));
function c($project, $text) {
    return ["projects_id" => $project, "auditLog_actionData" => $text, "auditLog_timestamp" => "2026-12-01 10:00:00", "users_name1" => "Ada", "users_name2" => "Example"];
}
$comments = groupProjectBoardComments([
    c(1, "<p>Client collects</p><p>at <b>9</b> &amp; pays</p>"),
    c(1, "two<br />lines"), c(1, "third"), c(1, "fourth"),
    c(2, "&lt;script&gt;x&lt;/script&gt;"),
    c(3, "   <br> "),
]);
check('comment count', 4, $comments[1]['count']);
check('newest three', ["Client collects\nat 9 & pays", "two\nlines", "third"], array_column($comments[1]['latest'], 'text'));
check('author', 'Ada Example', $comments[1]['latest'][0]['author']);
check('timestamp', '2026-12-01 10:00:00', $comments[1]['latest'][0]['timestamp']);
check('entities stay text', '<script>x</script>', $comments[2]['latest'][0]['text']);
check('blank comment ignored', false, isset($comments[3]));
echo "OK\n";
