<?php
/*
 * When is a project's equipment away, and which bookings clash. No database access.
 *
 * Despite the column names, projects_dates_use_start/_end are pick-up and return, and
 * projects_dates_deliver_start/_end are the shoot ("Dates assets in use"). Equipment is
 * blocked from the earlier of pick-up and shoot start to the later of return and shoot end.
 * The adam-mcp server applies the same rule: keep them in step.
 */

/**
 * @param array $project A row with the four projects_dates_use_* and projects_dates_deliver_* columns
 * @return array|null ["start" => timestamp, "end" => timestamp], or null when the project blocks nothing
 */
function blockedPeriod(array $project) {
    $starts = array_filter([$project['projects_dates_use_start'], $project['projects_dates_deliver_start']]);
    $ends = array_filter([$project['projects_dates_use_end'], $project['projects_dates_deliver_end']]);
    if (!$starts or !$ends) return null;
    return ["start" => min(array_map('strtotime', $starts)), "end" => max(array_map('strtotime', $ends))];
}

/** Periods that only touch still overlap */
function blockedPeriodsOverlap($a, $b) {
    if ($a === null or $b === null) return false;
    return $a['start'] <= $b['end'] and $a['end'] >= $b['start'];
}

/**
 * The bookings that clash with a period
 *
 * @param array      $bookings     Project rows (see blockedPeriod) which hold the asset
 * @param array|null $period       The period wanted
 * @param array|null $periodBefore For a date change: the current period. Bookings which already
 *                                 clash with it are left out, so only clashes the change creates remain.
 */
function clashingBookings(array $bookings, $period, $periodBefore = null) {
    return array_values(array_filter($bookings, function ($booking) use ($period, $periodBefore) {
        $booked = blockedPeriod($booking);
        return blockedPeriodsOverlap($booked, $period) and !blockedPeriodsOverlap($booked, $periodBefore);
    }));
}
