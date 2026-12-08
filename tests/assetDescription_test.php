<?php
require_once __DIR__ . '/../src/common/libs/bCMS/assetDescription.php';
function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . "\n"; exit(1); }
}
function hasError($errors, $needle) {
    foreach ($errors as $e) { if (str_contains($e, $needle)) return true; }
    return false;
}

// Parser
$r = parseAssetDescription("Just a sentence.");
check('plain description', "Just a sentence.", $r['description']);
check('plain no errors', [], $r['errors']);
check('plain no lists', [[], []], [$r['included'], $r['specification']]);
check('lead then section', "Lead.\n\nBody.", parseAssetDescription("Lead.\n\n## Description\nBody.")['description']);
$r = parseAssetDescription("## Included\n- A\n- B\n\n## Specification\n- Weight: 722 g\n- Free item");
check('included items', ['A', 'B'], $r['included']);
check('specification items', [['key' => 'Weight', 'value' => '722 g'], ['key' => '', 'value' => 'Free item']], $r['specification']);
check('sections no description', '', $r['description']);
check('sections no errors', [], $r['errors']);
$r = parseAssetDescription("- only a list");
check('list without heading is description', "- only a list", $r['description']);
check('list without heading no errors', [], $r['errors']);
check('list without heading not included', [], $r['included']);
check('split on first colon only', [['key' => 'Time', 'value' => '10:30: late']], parseAssetDescription("## Specification\n- Time: 10:30: late")['specification']);
$r = parseAssetDescription("## Included\nnote\n- A\nmore");
check('non-list lines not items', ['A'], $r['included']);
check('non-list lines reported', 2, count($r['errors']));
check('non-list error names line and section', true, str_contains($r['errors'][0], 'note') && str_contains($r['errors'][0], 'Included'));
$r = parseAssetDescription("## Specification\nSensor: CMOS\n- Weight: 650 g");
check('spec non-list reported', true, count($r['errors']) === 1 && str_contains($r['errors'][0], 'Sensor: CMOS') && str_contains($r['errors'][0], 'Specification'));
check('spec items still parsed', [['key' => 'Weight', 'value' => '650 g']], $r['specification']);
check('validator reports non-list lines', 1, count(validateAssetDescription("## Included\nBody\n- A")));
check('blank lines in lists are fine', [], parseAssetDescription("## Included\n\n- A\n   \n")['errors']);
check('empty list items skipped', ['A'], parseAssetDescription("## Included\n- \n- A\n-   ")['included']);
check('empty spec items skipped', [['key' => 'A', 'value' => 'b']], parseAssetDescription("## Specification\n- \n- A: b")['specification']);
$r = parseAssetDescription("## Description\nCaf\xE9 cr\xE8me\nLine 2");
check('invalid utf-8 parser keeps lines', "Caf\xE9 cr\xE8me\nLine 2", $r['description']);
check('invalid utf-8 validator no crash', [], validateAssetDescription("Caf\xE9\nx"));
check('paragraphs kept', "One.\n\nTwo.", parseAssetDescription("## Description\r\nOne.\r\n\r\nTwo.\r\n")['description']);
check('heading trailing spaces allowed', ['A'], parseAssetDescription("## Included  \n- A")['included']);
check('empty parses', '', parseAssetDescription("")['description']);
check('empty no errors', [], parseAssetDescription("")['errors']);
check('blank parses', '', parseAssetDescription("   ")['description']);
check('blank no errors', [], parseAssetDescription("   ")['errors']);
check('tabs are not errors', [], parseAssetDescription("## Included\n- A\tB\n\n## Description\n\tindented")['errors']);

// Parser errors
check('Included: alone', true, hasError(parseAssetDescription("Included:\n- A")['errors'], 'Included:'));
check('lowercase description: alone', 1, count(parseAssetDescription("description:  \nText")['errors']));
check('# Included', true, hasError(parseAssetDescription("# Included")['errors'], '# Included'));
check('### Specification', 1, count(parseAssetDescription("### Specification\n- A: b")['errors']));
check('## included', true, hasError(parseAssetDescription("## included")['errors'], '## included'));
check('## Foo', true, hasError(parseAssetDescription("## Foo")['errors'], '## Foo'));
check('# Title is plain text', [], parseAssetDescription("# Title")['errors']);
check('html', 1, count(parseAssetDescription("<b>x</b>")['errors']));
check('html closing tag', 1, count(parseAssetDescription("x </p>")['errors']));
check('less-than is not html', [], parseAssetDescription("Size < 5 and > 3")['errors']);

// Validator
check('validate empty', [], validateAssetDescription(""));
check('validate ok', [], validateAssetDescription("## Included\n- A"));
check('validate max const', 2000, ASSET_DESCRIPTION_MAX);
$e = validateAssetDescription(str_repeat('a', 2001));
check('too long', 1, count($e));
check('too long text', true, str_contains($e[0], '2000'));
check('2000 ok', [], validateAssetDescription(str_repeat('a', 2000)));
check('crlf normalised before counting', [], validateAssetDescription(str_repeat("a\r\n", 1000)));
check('counts characters not bytes', [], validateAssetDescription(str_repeat('é', 2000)));
check('custom max', 1, count(validateAssetDescription("abcdef", 5)));
$e = validateAssetDescription("<b>x</b>\n## Foo");
check('validate returns parser errors', parseAssetDescription("<b>x</b>\n## Foo")['errors'], $e);
$e = validateAssetDescription("## Foo" . str_repeat('a', 2000));
check('parser plus length', 2, count($e));

// Converter
$r = convertLegacyDescription("Description: \n\nFull-frame hybrid.\n\nSpecification:\n\n- Sensor: Full-Frame CMOS, 45 MP\n\nIncluded:\n\n- Body");
check('legacy text', "## Description\nFull-frame hybrid.\n\n## Specification\n- Sensor: Full-Frame CMOS, 45 MP\n\n## Included\n- Body", $r['text']);
check('legacy changed', true, $r['changed']);
check('legacy no unrecognised', [], $r['unrecognised']);
$again = convertLegacyDescription($r['text']);
check('reconvert unchanged', false, $again['changed']);
check('reconvert same text', $r['text'], $again['text']);
$r = convertLegacyDescription("• One  \r\n* Two\n\n\n\nThree");
check('bullets and blanks', "- One\n- Two\n\nThree", $r['text']);
check('bullets changed', true, $r['changed']);
check('bullets stable', false, convertLegacyDescription($r['text'])['changed']);
$r = convertLegacyDescription("*italic* and **bold**");
check('emphasis text', "*italic* and **bold**", $r['text']);
check('emphasis unchanged', false, $r['changed']);
check('star-star-space line untouched', "** bold** here", convertLegacyDescription("** bold** here")['text']);
check('two blank lines kept', "A\n\n\nB", convertLegacyDescription("A\n\n\nB")['text']);
$r = convertLegacyDescription("Nice lens.\n\nSpecification:\n- A: b\n\nLensrentals");
check('stray label reported', ['Lensrentals'], $r['unrecognised']);
check('stray label kept in text', true, str_contains($r['text'], 'Lensrentals'));
check('stray label whole word only', [], convertLegacyDescription("Lensrentalsish")['unrecognised']);
$r = convertLegacyDescription("Notes:\n\nText");
check('unknown header reported', ['Notes:'], $r['unrecognised']);
check('unknown header untouched', "Notes:\n\nText", $r['text']);
$r = convertLegacyDescription("Intro text.\n\nIncluded:\n- Body");
check('lead text kept without heading', "Intro text.\n\n## Included\n- Body", $r['text']);
check('lead only normalised', "Intro text.", convertLegacyDescription("\n\nIntro text.  \n\n")['text']);
$r = convertLegacyDescription("Included:\n- Body\n\nDescription:\nFine.\n\nSpecification:\n- A: b");
check('order preserved', "## Included\n- Body\n\n## Description\nFine.\n\n## Specification\n- A: b", $r['text']);
$r = convertLegacyDescription("included:\n- Body\nSPECIFICATION :\n- A: b");
check('lowercase headers', "## Included\n- Body\n\n## Specification\n- A: b", $r['text']);
check('tabs trimmed', "A\nB", convertLegacyDescription("A\t \nB\t")['text']);
$src = "## Description\nAlready.  \n\n\n\nDone";
$r = convertLegacyDescription($src);
check('already converted unchanged text', $src, $r['text']);
check('already converted unchanged flag', false, $r['changed']);
check('empty convert', ['text' => '', 'changed' => false, 'unrecognised' => []], convertLegacyDescription(""));
check('custom stray labels', ['Acme'], convertLegacyDescription("By Acme", ['Acme'])['unrecognised']);
check('converted output validates', [], validateAssetDescription(convertLegacyDescription("Description:\nX\n\nIncluded:\n• A")['text']));

// Converter: invalid UTF-8 must never shrink the text
$r = convertLegacyDescription("Description:\nCaf\xE9 cr\xE8me lens\nSecond line");
check('invalid utf-8 line kept', "## Description\nCaf\xE9 cr\xE8me lens\nSecond line", $r['text']);
$r = convertLegacyDescription("Caf\xE9\nLensrentals");
check('stray label next to invalid utf-8', ['Lensrentals'], $r['unrecognised']);
check('stray label text kept with invalid utf-8', "Caf\xE9\nLensrentals", $r['text']);
check('bullet still converted beside invalid line', "- Caf\xE9\n- B", convertLegacyDescription("\xE2\x80\xA2 Caf\xE9\n* B")['text']);

// Converter: non-list lines inside Included / Specification are reported, never removed
$src = "Description: \n\nFull-frame hybrid.\n\nIncluded:\n\nBody\nBattery NP-FZ100\nCharger\n\nSpecification:\n\nSensor: CMOS\n- Weight: 650 g";
$r = convertLegacyDescription($src);
foreach (['Body', 'Battery NP-FZ100', 'Charger', 'Sensor: CMOS'] as $line) {
    check("unrecognised names $line", true, in_array($line, $r['unrecognised'], true));
    check("text keeps $line", true, str_contains($r['text'], "\n" . $line . "\n") || str_ends_with($r['text'], "\n" . $line));
}
check('list items not reported', false, in_array('- Weight: 650 g', $r['unrecognised'], true));
check('no extra unrecognised', 4, count($r['unrecognised']));
check('clean lists report nothing', [], convertLegacyDescription("Included:\n- A\n\nSpecification:\n- B: c")['unrecognised']);
check('description text not reported', [], convertLegacyDescription("Description:\nFree text here")['unrecognised']);

// Check before an English description is saved: too long blocks, the format only warns
check('save check null', ['error' => null, 'warnings' => []], assetDescriptionSaveCheck(null));
check('save check empty', ['error' => null, 'warnings' => []], assetDescriptionSaveCheck(''));
check('save check valid', ['error' => null, 'warnings' => []], assetDescriptionSaveCheck("## Included\r\n- Lens cap\r\n\r\n## Description\r\nSharp."));
$legacy = assetDescriptionSaveCheck("Included:\r\n- Lens cap");
check('save check legacy not blocked', null, $legacy['error']);
check('save check legacy warns', true, hasError($legacy['warnings'], 'must be written as a heading'));
// 1,000 lines of "a": 3,000 characters with "\r\n", 2,000 once normalised to "\n"
check('save check CRLF counts once', null, assetDescriptionSaveCheck(str_repeat("a\r\n", 1000))['error']);
check('save check CRLF over the limit', true, assetDescriptionSaveCheck(str_repeat("a\r\n", 1000) . 'b')['error'] !== null);
check('save check at the limit', null, assetDescriptionSaveCheck(str_repeat('é', ASSET_DESCRIPTION_MAX))['error']);
$tooLong = assetDescriptionSaveCheck(str_repeat('é', ASSET_DESCRIPTION_MAX + 1));
check('save check too long', 'The description is too long (maximum 2000 characters)', $tooLong['error']);
check('save check too long no warnings', [], $tooLong['warnings']);
check('save check custom limit', true, assetDescriptionSaveCheck('abcd', 3)['error'] !== null);
echo "OK\n";
