<?php
/**
 * Asset type descriptions: parsing, validation and conversion of the legacy plain-text layout.
 * Pure functions with no database access, so they can be tested in tests/assetDescription_test.php.
 *
 * A description is plain text with optional "## Included", "## Description" and
 * "## Specification" sections. Text before the first heading belongs to the description.
 */
const ASSET_DESCRIPTION_MAX = 2000;
const ASSET_DESCRIPTION_SECTIONS = ['Included', 'Description', 'Specification'];

/** Splits text into lines after normalising "\r\n" to "\n". */
function assetDescriptionSplitLines(string $text): array {
    return explode("\n", str_replace("\r\n", "\n", $text));
}

/** Canonical capitalisation of a section name matched case-insensitively, or null. */
function assetDescriptionCanonicalSection(string $name): ?string {
    foreach (ASSET_DESCRIPTION_SECTIONS as $section) {
        if (strcasecmp($section, $name) === 0) return $section;
    }
    return null;
}

/** Text of a "- item" line without the dash, or null when the line is not a list item. */
function assetDescriptionListItem(string $line): ?string {
    if (preg_match('/^-[ \t]+(.*)$/', $line, $m)) return trim($m[1]);
    return null;
}

/** True when a line inside a list section is neither blank nor a "- " item (it would be ignored). */
function assetDescriptionIsStrayLine(string $line): bool {
    return trim($line) !== '' && assetDescriptionListItem($line) === null;
}

/**
 * Parses a description into its sections. Returns ['included' => string[], 'description' => string,
 * 'specification' => array<array{key:string,value:string}>, 'errors' => string[]].
 * Errors are near-miss header lines, unknown "## Foo" headings, HTML tags and non-list lines
 * inside "## Included" or "## Specification" (which would otherwise be dropped).
 */
function parseAssetDescription(string $text): array {
    $included = [];
    $specification = [];
    $errors = [];
    $lead = [];
    $body = [];
    $section = 'lead';
    $lines = assetDescriptionSplitLines($text);

    foreach ($lines as $line) {
        if (preg_match('/^## (Included|Description|Specification)[ \t]*$/', $line, $m)) {
            $section = $m[1];
            continue;
        }
        if (preg_match('/^(Included|Description|Specification)[ \t]*:[ \t]*$/i', $line)) {
            $errors[] = 'Header "' . trim($line) . '" must be written as a heading, for example "## '
                . assetDescriptionCanonicalSection(trim(explode(':', $line)[0])) . '"';
            continue;
        }
        if (preg_match('/^(#+)[ \t]*(.*?)[ \t]*$/', $line, $m)) {
            $hashes = strlen($m[1]);
            $name = $m[2];
            $canonical = assetDescriptionCanonicalSection($name);
            if ($hashes === 2) {
                $errors[] = $canonical !== null
                    ? 'Heading "' . trim($line) . '" must be written exactly as "## ' . $canonical . '"'
                    : 'Unknown heading "' . trim($line) . '"; use ## Included, ## Description or ## Specification';
                $section = 'ignored';
                continue;
            }
            if ($canonical !== null) {
                $errors[] = 'Heading "' . trim($line) . '" must be written as "## ' . $canonical . '"';
                continue;
            }
        }
        if ($section === 'lead') {
            $lead[] = $line;
        } elseif ($section === 'Description') {
            $body[] = $line;
        } elseif ($section === 'Included') {
            $item = assetDescriptionListItem($line);
            if ($item !== null) {
                if ($item !== '') $included[] = $item;
            } elseif (assetDescriptionIsStrayLine($line)) {
                $errors[] = 'Line "' . trim($line) . '" in the Included section must be a list item starting with "- "';
            }
        } elseif ($section === 'Specification') {
            $item = assetDescriptionListItem($line);
            if ($item === null) {
                if (assetDescriptionIsStrayLine($line)) {
                    $errors[] = 'Line "' . trim($line) . '" in the Specification section must be a list item starting with "- "';
                }
            } elseif ($item !== '') {
                $pos = strpos($item, ':');
                $specification[] = $pos === false
                    ? ['key' => '', 'value' => $item]
                    : ['key' => trim(substr($item, 0, $pos)), 'value' => trim(substr($item, $pos + 1))];
            }
        }
    }

    if (preg_match('/<\/?[a-z][^>]*>/i', $text)) {
        $errors[] = 'HTML tags are not allowed';
    }

    $parts = array_values(array_filter([trim(implode("\n", $lead)), trim(implode("\n", $body))], fn($p) => $p !== ''));
    return [
        'included' => $included,
        'description' => implode("\n\n", $parts),
        'specification' => $specification,
        'errors' => $errors,
    ];
}

/** Returns the parser's errors plus a length error when the text exceeds $max characters. */
function validateAssetDescription(string $text, int $max = ASSET_DESCRIPTION_MAX): array {
    $errors = parseAssetDescription($text)['errors'];
    if (mb_strlen(str_replace("\r\n", "\n", $text)) > $max) {
        $errors[] = 'Description is too long (maximum ' . $max . ' characters)';
    }
    return $errors;
}

/**
 * Check of an English description before it is saved (editAssetType.php, newAssetType.php).
 * Returns ['error' => ?string, 'warnings' => string[]]: an error when the text is longer than
 * $max characters once "\r\n" is normalised (the save is refused), otherwise the format problems
 * as warnings only. The format never blocks a save: legacy text fails it until it is converted.
 */
function assetDescriptionSaveCheck(?string $text, int $max = ASSET_DESCRIPTION_MAX): array {
    $text = str_replace("\r\n", "\n", (string)$text);
    if (mb_strlen($text) > $max) return ['error' => 'The description is too long (maximum ' . $max . ' characters)', 'warnings' => []];
    if (trim($text) === '') return ['error' => null, 'warnings' => []];
    return ['error' => null, 'warnings' => validateAssetDescription($text, $max)];
}

/** Formatting clean-up for converted text: bullets, trailing spaces and runs of blank lines. */
function assetDescriptionNormaliseBlock(array $lines): string {
    $out = [];
    foreach ($lines as $line) {
        $line = rtrim($line, " \t");
        // No /u flag: the bullet matches as bytes, and invalid UTF-8 must never empty a line.
        $converted = preg_replace('/^(?:•|\*) /', '- ', $line);
        $out[] = $converted ?? $line;
    }
    $joined = implode("\n", $out);
    $block = preg_replace('/\n{4,}/', "\n\n", $joined) ?? $joined;
    return trim($block, "\n");
}

/**
 * Converts a legacy description ("Included:" style headers) to the "## " layout and tidies the
 * formatting. Wording is never changed. Returns ['text' => string, 'changed' => bool,
 * 'unrecognised' => string[]]: stray labels found and legacy-looking lines that were left alone.
 */
function convertLegacyDescription(string $text, array $strayLabels = ['Lensrentals']): array {
    $lines = assetDescriptionSplitLines($text);

    $unrecognised = [];
    foreach ($strayLabels as $label) {
        $quoted = preg_quote($label, '/');
        $found = preg_match('/(?<![\p{L}\p{N}_])' . $quoted . '(?![\p{L}\p{N}_])/u', $text);
        if ($found === false) { // invalid UTF-8: fall back to a byte-wise whole-word check
            $found = preg_match('/(?<![A-Za-z0-9_\x80-\xFF])' . $quoted . '(?![A-Za-z0-9_\x80-\xFF])/', $text);
        }
        if ($found) {
            $unrecognised[] = $label;
        }
    }
    foreach ($lines as $line) {
        if (preg_match('/^[A-Z][A-Za-z ]{1,30}:\s*$/', $line)
            && !preg_match('/^(Included|Description|Specification)\s*:\s*$/i', $line)) {
            $unrecognised[] = trim($line);
        }
    }
    $unrecognised = array_values(array_unique($unrecognised));

    foreach ($lines as $line) {
        if (strncmp($line, '## ', 3) === 0) {
            return ['text' => $text, 'changed' => false, 'unrecognised' => $unrecognised];
        }
    }

    $blocks = [['heading' => null, 'lines' => []]];
    foreach ($lines as $line) {
        if (preg_match('/^(Included|Description|Specification)\s*:\s*$/i', $line, $m)) {
            $blocks[] = ['heading' => assetDescriptionCanonicalSection($m[1]), 'lines' => []];
        } else {
            $blocks[count($blocks) - 1]['lines'][] = $line;
        }
    }

    $out = [];
    foreach ($blocks as $block) {
        $content = assetDescriptionNormaliseBlock($block['lines']);
        if ($block['heading'] === 'Included' || $block['heading'] === 'Specification') {
            foreach (assetDescriptionSplitLines($content) as $line) {
                if (assetDescriptionIsStrayLine($line)) $unrecognised[] = trim($line);
            }
        }
        if ($block['heading'] === null) {
            if ($content !== '') $out[] = $content;
        } else {
            $out[] = '## ' . $block['heading'] . ($content !== '' ? "\n" . $content : '');
        }
    }
    $unrecognised = array_values(array_unique($unrecognised));
    $result = implode("\n\n", $out);
    return ['text' => $result, 'changed' => $result !== $text, 'unrecognised' => $unrecognised];
}
