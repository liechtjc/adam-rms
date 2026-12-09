<?php
require_once __DIR__ . '/../src/common/libs/bCMS/translationSheet.php';
function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . "\n"; exit(1); }
}
function hasError($errors, $needle) {
    foreach ($errors as $e) { if (str_contains($e, $needle)) return true; }
    return false;
}

// Trimming and dropping empty cells
$r = validateTranslationRow(['name' => '  Objectifs ', 'slug' => '', 'description' => null], false);
check('trimmed name', ['name' => 'Objectifs'], $r['clean']);
check('trimmed no errors', [], $r['errors']);
$r = validateTranslationRow(['name' => '', 'slug' => '   ', 'description' => null], true);
check('all empty clean', [], $r['clean']);
check('all empty no errors', [], $r['errors']);
$r = validateTranslationRow([], true);
check('missing keys clean', [], $r['clean']);
check('missing keys no errors', [], $r['errors']);
$r = validateTranslationRow(['name' => 123], false);
check('integer name', ['name' => '123'], $r['clean']);
$r = validateTranslationRow(['name' => 1.5, 'slug' => 7], false);
check('float name, integer slug', ['name' => '1.5', 'slug' => '7'], $r['clean']);

// Name
check('name 500 ok', [], validateTranslationRow(['name' => str_repeat('é', 500)], false)['errors']);
$r = validateTranslationRow(['name' => str_repeat('a', 501)], false);
check('name 501 error', true, hasError($r['errors'], 'Name'));
check('name 501 not clean', [], $r['clean']);

// Slug: free text (the public site turns it into a URL), trimmed, limited to the column length
check('valid slug', ['slug' => 'objectifs-2'], validateTranslationRow(['slug' => ' objectifs-2 '], false)['clean']);
foreach (['Appareils photo / Caméras', 'Objectifs!', 'Objectifs', '-lens', 'lens-', 'a--b', 'a b', 'é', 'collections', 'search', 'api'] as $free) {
    $r = validateTranslationRow(['slug' => $free], false);
    check("free slug '$free' no error", [], $r['errors']);
    check("free slug '$free' kept as typed", ['slug' => $free], $r['clean']);
}
check('slug 500 ok', [], validateTranslationRow(['slug' => str_repeat('é', 500)], false)['errors']);
$r = validateTranslationRow(['slug' => str_repeat('a', 501)], false);
check('slug 501 error', ['Slug is too long (maximum 500 characters)'], $r['errors']);
check('slug 501 not clean', [], $r['clean']);
check('slug the length of a name', TRANSLATION_NAME_MAX, TRANSLATION_SLUG_MAX);

// Description
$r = validateTranslationRow(['description' => "Text\r\n\r\n## Included\r\n- A"], true);
check('description normalised', ['description' => "Text\n\n## Included\n- A"], $r['clean']);
check('description no errors', [], $r['errors']);
$r = validateTranslationRow(['description' => "Included:\n- A"], true);
check('near-miss prefixed', true, hasError($r['errors'], 'Description: Header'));
$r = validateTranslationRow(['description' => str_repeat('a', ASSET_DESCRIPTION_MAX + 1)], true);
check('too long prefixed', true, hasError($r['errors'], 'Description: Description is too long'));
$r = validateTranslationRow(['description' => "## Included\n- A"], false);
check('description not allowed', true, hasError($r['errors'], 'Description'));
check('description not allowed not clean', [], $r['clean']);
$r = validateTranslationRow(['name' => 'N', 'description' => '  '], false);
check('blank description fine without', [], $r['errors']);

// Valid fields stay in clean next to invalid ones
$r = validateTranslationRow(['name' => 'Ok', 'slug' => str_repeat('s', 501)], false);
check('partial clean', ['name' => 'Ok'], $r['clean']);
check('partial one error', 1, count($r['errors']));

echo "OK\n";
