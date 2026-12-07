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
echo "OK\n";
