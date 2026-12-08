<?php
require __DIR__ . '/../src/common/libs/bCMS/translationTags.php';
function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . "\n"; exit(1); }
}
// Every entry is a literal tag; there are no ranges and no required shape
check('single tag', ['tags' => ['A-0094'], 'errors' => []], parseTagInput("A-0094"));
check('any shape is accepted', ['Zebra-xy245', '1295-xx-27', 'CAM_12/b', '12345'], parseTagInput("Zebra-xy245\n1295-xx-27\nCAM_12/b\n12345")['tags']);
check('case is kept as typed', ['a-0094', 'B-1'], parseTagInput("a-0094, B-1")['tags']);
check('commas, semicolons and newlines separate', ['A-1', 'B-2', 'C-3', 'D-4'], parseTagInput("A-1,B-2 ; C-3\r\nD-4;")['tags']);
check('spaces inside an entry belong to the tag', ['Mic stand 7', 'A-1'], parseTagInput("Mic stand 7\nA-1")['tags']);
check('entries are trimmed', ['A-1', 'A-2'], parseTagInput("  A-1  ,\t A-2 \n")['tags']);
check('duplicates removed ignoring case, first spelling kept', ['A-1', 'B-2'], parseTagInput("A-1, a-1\nB-2\nA-1")['tags']);
check('ranges are not expanded', ['A-0900 to A-0902'], parseTagInput("A-0900 to A-0902")['tags']);
check('dash pairs are one tag', ['A-0900-A-0902', 'A-0900..A-0902'], parseTagInput("A-0900-A-0902\nA-0900..A-0902")['tags']);
check('empty string', ['tags' => [], 'errors' => []], parseTagInput(""));
check('only separators', ['tags' => [], 'errors' => []], parseTagInput(" ,;\n "));
check('unicode kept', ['É-1', 'Ж-2'], parseTagInput("É-1\nЖ-2")['tags']);
$r = parseTagInput(str_repeat('x', 201) . "\nA-1");
check('too long tag is reported', 1, count($r['errors']));
check('too long error is short', true, strlen($r['errors'][0]) < 120);
check('good tags survive a bad entry', ['A-1'], $r['tags']);
check('200 characters is allowed', 1, count(parseTagInput(str_repeat('x', 200))['tags']));
$r = parseTagInput("A-1\x01B");
check('control characters are reported', 1, count($r['errors']));
check('control character entry dropped', [], $r['tags']);

// Classifying tags against the asset types a tag matches (a tag may match several, one per business)
// typesByTag: lower-case tag => type ids; allowed: types the export may include now;
// visible: allowed plus shared types hidden by the unticked box (own and shared types)
$byTag = ['a-1' => [10], 'g-500' => [601], 'p-7' => [900], 'dup-1' => [10, 900], 'mix-1' => [601, 900]];
$c = translationClassifyTags(['A-1', 'Nope-2'], $byTag, [10], [10, 601]);
check('classify: found and unknown', ['types' => [10], 'unknown' => ['Nope-2'], 'hiddenShared' => [], 'otherBusiness' => []], $c);
$c = translationClassifyTags(['G-500'], $byTag, [10], [10, 601]);
check('classify: shared type hidden while unticked', ['types' => [], 'unknown' => [], 'hiddenShared' => ['G-500'], 'otherBusiness' => []], $c);
$c = translationClassifyTags(['G-500'], $byTag, [10, 601], [10, 601]);
check('classify: shared type allowed when ticked', [601], $c['types']);
check('classify: ticked leaves no hidden tags', [], $c['hiddenShared']);
$c = translationClassifyTags(['P-7'], $byTag, [10], [10, 601]);
check('classify: private type of another business', ['types' => [], 'unknown' => [], 'hiddenShared' => [], 'otherBusiness' => ['P-7']], $c);
$c = translationClassifyTags(['DUP-1'], $byTag, [10], [10, 601]);
check('classify: same tag in two businesses keeps the allowed type', ['types' => [10], 'unknown' => [], 'hiddenShared' => [], 'otherBusiness' => []], $c);
$c = translationClassifyTags(['MIX-1'], $byTag, [10], [10, 601]);
check('classify: hidden shared wins over other business', ['types' => [], 'unknown' => [], 'hiddenShared' => ['MIX-1'], 'otherBusiness' => []], $c);
$c = translationClassifyTags(['a-1', 'A-1', 'DUP-1'], $byTag, [10], [10]);
check('classify: types are unique', [10], $c['types']);
check('classify: matching ignores case', [], $c['unknown']);
check('classify: empty input', ['types' => [], 'unknown' => [], 'hiddenShared' => [], 'otherBusiness' => []], translationClassifyTags([], [], [], []));
echo "OK\n";
