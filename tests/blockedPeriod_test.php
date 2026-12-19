<?php
require __DIR__ . '/../src/common/libs/bCMS/blockedPeriod.php';
date_default_timezone_set('Europe/Zurich');
function p($pickUp, $return, $shootStart, $shootEnd) {
    return ["projects_dates_use_start" => $pickUp, "projects_dates_use_end" => $return, "projects_dates_deliver_start" => $shootStart, "projects_dates_deliver_end" => $shootEnd];
}
function period($start, $end) { return ["start" => strtotime($start), "end" => strtotime($end)]; }
function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . "\n"; exit(1); }
}

//Blocked period
check('pick-up and return surround the shoot', period('2027-03-01 09:00', '2027-03-05 18:00'),
    blockedPeriod(p('2027-03-01 09:00', '2027-03-05 18:00', '2027-03-02 00:00', '2027-03-04 23:00')));
check('shoot reaches outside pick-up and return', period('2027-03-01 08:00', '2027-03-07 20:00'),
    blockedPeriod(p('2027-03-02 09:00', '2027-03-05 18:00', '2027-03-01 08:00', '2027-03-07 20:00')));
check('shoot dates only', period('2027-03-02', '2027-03-04'), blockedPeriod(p(null, null, '2027-03-02', '2027-03-04')));
check('pick-up and return only', period('2027-03-01', '2027-03-05'), blockedPeriod(p('2027-03-01', '2027-03-05', null, null)));
check('one date of each pair', period('2027-03-01', '2027-03-04'), blockedPeriod(p('2027-03-01', null, null, '2027-03-04')));
check('no dates', null, blockedPeriod(p(null, null, null, null)));
check('no end', null, blockedPeriod(p('2027-03-01', null, '2027-03-02', null)));

//Overlap
$a = period('2027-03-01 09:00', '2027-03-05 18:00');
check('partial overlap', true, blockedPeriodsOverlap($a, period('2027-03-04', '2027-03-08')));
check('contained', true, blockedPeriodsOverlap($a, period('2027-03-02', '2027-03-03')));
check('containing', true, blockedPeriodsOverlap($a, period('2027-02-01', '2027-04-01')));
check('touching clashes', true, blockedPeriodsOverlap($a, period('2027-03-05 18:00', '2027-03-08')));
check('after', false, blockedPeriodsOverlap($a, period('2027-03-05 18:15', '2027-03-08')));
check('before', false, blockedPeriodsOverlap($a, period('2027-02-01', '2027-03-01 08:45')));
check('null never overlaps', false, blockedPeriodsOverlap($a, null));
check('null on the other side', false, blockedPeriodsOverlap(null, $a));

//Which bookings clash
$bookings = [
    ["projects_id" => 1] + p('2027-03-06', '2027-03-09', '2027-03-07', '2027-03-08'), //pick-up touches the new return
    ["projects_id" => 2] + p('2027-03-04', '2027-03-06', '2027-03-05', '2027-03-05'),
    ["projects_id" => 3] + p('2027-04-01', '2027-04-02', null, null),
    ["projects_id" => 4] + p(null, null, null, null),
];
$old = period('2027-03-01', '2027-03-05');
$new = period('2027-03-01', '2027-03-06');
check('clashing bookings', [1, 2], array_column(clashingBookings($bookings, $new), 'projects_id'));
check('only clashes the change creates', [1], array_column(clashingBookings($bookings, $new, $old), 'projects_id'));
check('shortening creates none', [], array_column(clashingBookings($bookings, $old, $new), 'projects_id'));
check('no period before means every clash is new', [1, 2], array_column(clashingBookings($bookings, $new, null), 'projects_id'));
check('no new period, no clash', [], clashingBookings($bookings, null));

echo "OK\n";
