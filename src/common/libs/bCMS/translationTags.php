<?php
/**
 * Parser for asset tags typed or scanned into a text box. Pure functions with no database
 * access, so they can be tested in tests/translationTags_test.php.
 */

/** Longest tag the assets_tag column holds. */
const TRANSLATION_TAG_MAX_LENGTH = 200;

/**
 * Turns free text into a list of asset tags. AdamRMS accepts any text as a tag, so every entry is
 * taken literally: entries are separated by newlines, commas or semicolons (not by spaces, which can
 * belong to a tag), are trimmed, and keep the case typed. There are no ranges. Duplicates are
 * removed ignoring case (the first spelling stays) and the order is kept.
 * Returns ['tags' => string[], 'errors' => string[]]; each error is one short string.
 */
function parseTagInput(string $input): array {
    $tags = [];
    $errors = [];
    $seen = [];
    foreach (preg_split('/[\r\n,;]+/', $input, -1, PREG_SPLIT_NO_EMPTY) as $entry) {
        $entry = trim($entry);
        if ($entry === '') continue;
        if (preg_match('/[\x00-\x1F\x7F]/', $entry)) {
            $errors[] = "A tag contains a control character: " . substr(preg_replace('/[\x00-\x1F\x7F]/', '?', $entry), 0, 40);
            continue;
        }
        if (!mb_check_encoding($entry, 'UTF-8')) {
            $errors[] = "A tag is not valid UTF-8 text";
            continue;
        }
        if (mb_strlen($entry, 'UTF-8') > TRANSLATION_TAG_MAX_LENGTH) {
            $errors[] = "A tag is longer than " . TRANSLATION_TAG_MAX_LENGTH . " characters: " . mb_substr($entry, 0, 40, 'UTF-8') . "…";
            continue;
        }
        $key = mb_strtolower($entry, 'UTF-8');
        if (isset($seen[$key])) continue;
        $seen[$key] = true;
        $tags[] = $entry;
    }
    return ['tags' => $tags, 'errors' => $errors];
}
