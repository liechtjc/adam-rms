<?php
/**
 * Parser for asset tags typed or scanned into a text box. Pure functions with no database
 * access, so they can be tested in tests/translationTags_test.php.
 */

/**
 * Turns free text into a list of asset tags. Entries are separated by newlines, commas,
 * semicolons or whitespace. A range is written "X to Y", "X..Y", "X-Y", "X - Y" or with an en or
 * em dash (both ends are tags), for example "A-0900 to A-0910", "A-0900 – A-0910" or
 * "A-0900-A0910". Tags are uppercased, de-duplicated and keep their order.
 * Every tag of a range gets the zero-padding width of the range start (no padding is added).
 * Returns ['tags' => string[], 'errors' => string[]]; each error is one string naming its input.
 */
function parseTagInput(string $input, int $maxExpansion = 500): array {
    $tags = [];
    $errors = [];
    $tagShape = '[A-Za-z]+-?\d+';
    // Range words and dashes with spaces would be split apart, so they become "X..Y" first.
    // En and em dashes become hyphens (replaced as bytes, so invalid UTF-8 cannot break it);
    // a hyphen with a space on at least one side is a range
    $input = str_replace(["\u{2013}", "\u{2014}"], '-', $input);
    $input = preg_replace('/\s+to\s+/i', '..', $input);
    $input = preg_replace('/\s+-\s*|\s*-\s+/', '..', $input);
    foreach (preg_split('/[\s,;]+/', $input, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
        if (preg_match("/^($tagShape)(?:\.\.|-)($tagShape)$/", $entry, $m)) {
            $range = expandTagRange($m[1], $m[2], $maxExpansion, $entry);
            if (is_string($range)) $errors[] = $range;
            else array_push($tags, ...$range);
        } elseif (preg_match("/^$tagShape$/", $entry)) {
            [$prefix, $digits] = splitTag($entry);
            $tags[] = "$prefix-$digits";
        } else {
            $errors[] = "Not a valid asset tag or range: $entry";
        }
    }
    return ['tags' => array_values(array_unique($tags)), 'errors' => $errors];
}

/** Splits a tag such as "a0094" or "A-0094" into its prefix ("A") and digits ("0094"). */
function splitTag(string $tag): array {
    preg_match('/^([A-Za-z]+)-?(\d+)$/', $tag, $m);
    return [strtoupper($m[1]), $m[2]];
}

/** Expands one range into tags, or returns the error message as a string. */
function expandTagRange(string $start, string $end, int $maxExpansion, string $label) {
    [$startPrefix, $startDigits] = splitTag($start);
    [$endPrefix, $endDigits] = splitTag($end);
    if ($startPrefix !== $endPrefix) return "Range $label has different prefixes ($startPrefix and $endPrefix)";
    $from = (int)$startDigits;
    $to = (int)$endDigits;
    if ($to < $from) return "Range $label is reversed";
    if ($to - $from + 1 > $maxExpansion) return "Range $label is too large (more than $maxExpansion tags)";
    $width = strlen($startDigits);
    $tags = [];
    for ($n = $from; $n <= $to; $n++) $tags[] = $startPrefix . '-' . str_pad((string)$n, $width, '0', STR_PAD_LEFT);
    return $tags;
}
