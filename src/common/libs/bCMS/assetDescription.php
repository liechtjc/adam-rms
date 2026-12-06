<?php
/**
 * Asset type descriptions: parsing, validation and conversion of the legacy plain-text layout.
 * Pure functions with no database access, so they can be tested in tests/assetDescription_test.php.
 *
 * A description is plain text with optional "## Included", "## Description" and
 * "## Specification" sections. Text before the first heading belongs to the description.
 */
if (!defined('ASSET_DESCRIPTION_MAX')) {
    define('ASSET_DESCRIPTION_MAX', 2000);
}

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

/**
 * Parses a description into its sections. Returns ['included' => string[], 'description' => string,
 * 'specification' => array<array{key:string,value:string}>, 'errors' => string[]].
 * Errors are near-miss header lines, unknown "## Foo" headings and HTML tags.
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
            if ($item !== null) $included[] = $item;
        } elseif ($section === 'Specification') {
            $item = assetDescriptionListItem($line);
            if ($item !== null) {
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

/** Formatting clean-up for converted text: bullets, trailing spaces and runs of blank lines. */
function assetDescriptionNormaliseBlock(array $lines): string {
    $out = [];
    foreach ($lines as $line) {
        $line = rtrim($line, " \t");
        $out[] = preg_replace('/^(?:•|\*) /u', '- ', $line);
    }
    $block = preg_replace('/\n{4,}/', "\n\n", implode("\n", $out));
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
        if (preg_match('/(?<![\p{L}\p{N}_])' . preg_quote($label, '/') . '(?![\p{L}\p{N}_])/u', $text)) {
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
        if ($block['heading'] === null) {
            if ($content !== '') $out[] = $content;
        } else {
            $out[] = '## ' . $block['heading'] . ($content !== '' ? "\n" . $content : '');
        }
    }
    $result = implode("\n\n", $out);
    return ['text' => $result, 'changed' => $result !== $text, 'unrecognised' => $unrecognised];
}
