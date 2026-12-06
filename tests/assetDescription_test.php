<?php
require __DIR__ . '/../src/common/libs/bCMS/assetDescription.php';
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
check('non-list lines ignored in lists', ['A'], parseAssetDescription("## Included\nnote\n- A\nmore")['included']);
check('paragraphs kept', "One.\n\nTwo.", parseAssetDescription("## Description\r\nOne.\r\n\r\nTwo.\r\n")['description']);
check('heading trailing spaces allowed', ['A'], parseAssetDescription("## Included  \n- A")['included']);
check('empty parses', '', parseAssetDescription("")['description']);
check('empty no errors', [], parseAssetDescription("")['errors']);
check('blank parses', '', parseAssetDescription("   ")['description']);
check('blank no errors', [], parseAssetDescription("   ")['errors']);
check('tabs are not errors', [], parseAssetDescription("## Included\n- A\tB\n\tindented")['errors']);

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
echo "OK\n";
