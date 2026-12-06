<?php
/**
 * Rules for the project lists on the dashboard: to deliver, to return and follow-up.
 *
 * Statuses are matched by name. "when" says which pick-up (or return) days put a project in the list:
 * "any", "dueByToday", "fromToday" or "afterToday".
 */
function projectBoardRules()
{
    return [
        "deliver" => [
            "date" => "projects_dates_use_start",
            "overdue" => true,
            "statuses" => ["Confirmed" => "dueByToday", "Prep" => "any"],
        ],
        "return" => [
            "date" => "projects_dates_use_end",
            "overdue" => true,
            "statuses" => ["Dispatched" => "any"],
        ],
        "followup" => [
            "date" => "projects_dates_use_start",
            "overdue" => false,
            "statuses" => ["Added to RMS" => "fromToday", "Quote Sent" => "fromToday", "Confirmed" => "afterToday"],
        ],
    ];
}

function projectBoardStatusKey($name)
{
    return strtolower(trim((string) $name));
}

/**
 * @param array  $projects Rows with projects_id, projectsStatuses_name, projects_dates_use_start and projects_dates_use_end
 * @param string $list     deliver, return or followup
 * @param int    $now      Current timestamp
 * @param int    $limit    Number of projects shown after the overdue ones
 * @return array Project rows in display order, each with a boolean board_overdue
 */
function buildProjectBoard(array $projects, string $list, int $now, int $limit = 5): array
{
    $rules = projectBoardRules()[$list];
    $statuses = [];
    foreach ($rules['statuses'] as $name => $when) $statuses[projectBoardStatusKey($name)] = $when;
    $today = date("Y-m-d", $now);

    $matches = [];
    foreach ($projects as $project) {
        $when = $statuses[projectBoardStatusKey($project['projectsStatuses_name'])] ?? null;
        if ($when === null or empty($project[$rules['date']])) continue;
        $timestamp = strtotime($project[$rules['date']]);
        $day = date("Y-m-d", $timestamp);
        if ($when === "dueByToday" and $day > $today) continue;
        if ($when === "fromToday" and $day < $today) continue;
        if ($when === "afterToday" and $day <= $today) continue;
        $project['board_overdue'] = $rules['overdue'] && $timestamp < $now;
        $matches[] = ["timestamp" => $timestamp, "project" => $project];
    }
    usort($matches, function ($a, $b) {
        return [$a['timestamp'], $a['project']['projects_id']] <=> [$b['timestamp'], $b['project']['projects_id']];
    });

    $overdue = [];
    $upcoming = [];
    foreach ($matches as $match) {
        if ($match['project']['board_overdue']) $overdue[] = $match['project'];
        else $upcoming[] = $match['project'];
    }
    return array_merge($overdue, array_slice($upcoming, 0, $limit));
}

/**
 * @return array Status names the list relies on that are not among $statusNames
 */
function missingProjectBoardStatuses(string $list, array $statusNames): array
{
    $present = array_map('projectBoardStatusKey', $statusNames);
    $missing = [];
    foreach (array_keys(projectBoardRules()[$list]['statuses']) as $name) {
        if (!in_array(projectBoardStatusKey($name), $present)) $missing[] = $name;
    }
    return $missing;
}

/**
 * @param array $comments Quick comment audit log rows, newest first
 * @param int   $limit    Number of comments kept per project
 * @return array Keyed by project id: "count" of comments and the "latest" ones as plain text (not yet escaped)
 */
function groupProjectBoardComments(array $comments, int $limit = 3): array
{
    $grouped = [];
    foreach ($comments as $comment) {
        $text = preg_replace('#<br\s*/?>|</(p|div|li)>#i', "\n", (string) $comment['auditLog_actionData']);
        $text = html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = trim(preg_replace('/\n\s*\n+/', "\n", str_replace("\r", "", $text)));
        if ($text === "") continue;

        $id = $comment['projects_id'];
        if (!isset($grouped[$id])) $grouped[$id] = ["count" => 0, "latest" => []];
        $grouped[$id]['count']++;
        if (count($grouped[$id]['latest']) >= $limit) continue;
        $grouped[$id]['latest'][] = [
            "text" => $text,
            "author" => trim($comment['users_name1'] . " " . $comment['users_name2']),
            "timestamp" => $comment['auditLog_timestamp'],
        ];
    }
    return $grouped;
}
