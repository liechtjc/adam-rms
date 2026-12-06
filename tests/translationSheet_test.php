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

// Slug
check('valid slug', ['slug' => 'objectifs-2'], validateTranslationRow(['slug' => ' objectifs-2 '], false)['clean']);
foreach (['Objectifs!', 'Objectifs', '-lens', 'lens-', 'a--b', 'a b', 'é'] as $bad) {
    $r = validateTranslationRow(['slug' => $bad], false);
    check("bad slug '$bad' error", true, hasError($r['errors'], 'Slug'));
    check("bad slug '$bad' not clean", [], $r['clean']);
}
check('slug 100 ok', [], validateTranslationRow(['slug' => str_repeat('a', 100)], false)['errors']);
$r = validateTranslationRow(['slug' => str_repeat('a', 101)], false);
check('slug 101 error', true, hasError($r['errors'], 'too long'));
foreach (TRANSLATION_RESERVED_SLUGS as $reserved) {
    $r = validateTranslationRow(['slug' => $reserved], false);
    check("reserved $reserved", true, hasError($r['errors'], 'reserved'));
}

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
$r = validateTranslationRow(['name' => 'Ok', 'slug' => 'api'], false);
check('partial clean', ['name' => 'Ok'], $r['clean']);
check('partial one error', 1, count($r['errors']));

echo "OK\n";
