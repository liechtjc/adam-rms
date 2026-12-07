<?php
require __DIR__ . '/../src/common/libs/bCMS/translationTags.php';
function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . "\n"; exit(1); }
}
$r = parseTagInput("A-0094");
check('single tag', ['A-0094'], $r['tags']);
check('single tag no errors', [], $r['errors']);
check('case, separators and duplicates', ['A-0094', 'A-0095'], parseTagInput("a-0094, A-0095\nA-0094")['tags']);
check('to range keeps padding', ['A-0900', 'A-0901', 'A-0902', 'A-0903'], parseTagInput("A-0900 to A-0903")['tags']);
check('to range is case-insensitive', ['A-0900', 'A-0901'], parseTagInput("a-0900 TO a-0901")['tags']);
check('dot range', ['A-0900', 'A-0901'], parseTagInput("A-0900..A-0901")['tags']);
check('dash range', ['A-0900', 'A-0901', 'A-0902'], parseTagInput("A-0900-A0902")['tags']);
check('dash range with both hyphens', ['A-0900', 'A-0901'], parseTagInput("A-0900-A-0901")['tags']);
check('no padding added', ['A-9', 'A-10', 'A-11'], parseTagInput("A-9 to A-11")['tags']);
check('range mixed with tags', ['B-1', 'A-0900', 'A-0901', 'C-2'], parseTagInput("B-1 A-0900 to A-0901,C-2")['tags']);
check('duplicates inside ranges removed', ['A-0001', 'A-0002', 'A-0003'], parseTagInput("A-0001 to A-0002 A-0002 to A-0003")['tags']);
$r = parseTagInput("A-0910 to A-0900");
check('reversed tags', [], $r['tags']);
check('reversed error count', 1, count($r['errors']));
check('reversed error text', true, str_contains($r['errors'][0], 'reversed'));
$r = parseTagInput("A-0001 to B-0005");
check('prefix tags', [], $r['tags']);
check('prefix error', true, str_contains($r['errors'][0], 'prefix'));
$r = parseTagInput("A-0001 to A-9999");
check('too large tags', [], $r['tags']);
check('too large error', true, str_contains($r['errors'][0], 'too large'));
check('max expansion is honoured', 1, count(parseTagInput("A-1 to A-4", 3)['errors']));
check('max expansion allows exact size', 3, count(parseTagInput("A-1 to A-3", 3)['tags']));
$r = parseTagInput("hello");
check('unknown input tags', [], $r['tags']);
check('unknown input error names it', true, count($r['errors']) === 1 && str_contains($r['errors'][0], 'hello'));
$r = parseTagInput("A-1 hello");
check('good tags survive a bad entry', ['A-1'], $r['tags']);
check('bad entry reported', 1, count($r['errors']));
check('empty string', ['tags' => [], 'errors' => []], parseTagInput(""));
// A hyphen with spaces, an en dash or an em dash between two tags is a range; ";" separates entries
check('spaced hyphen range', ['A-0900', 'A-0901', 'A-0902'], parseTagInput("A-0900 - A-0902")['tags']);
check('spaced hyphen range no errors', [], parseTagInput("A-0900 - A-0902")['errors']);
check('hyphen spaced on one side', ['A-0900', 'A-0901'], parseTagInput("A-0900 -A-0901")['tags']);
check('en dash range', ['A-0900', 'A-0901', 'A-0902'], parseTagInput("A-0900\u{2013}A-0902")['tags']);
check('spaced en dash range', ['A-0900', 'A-0901'], parseTagInput("A-0900 \u{2013} A-0901")['tags']);
check('em dash range', ['A-0900', 'A-0901'], parseTagInput("A-0900\u{2014}A-0901")['tags']);
check('semicolons', ['A-1', 'B-2', 'C-3'], parseTagInput("A-1;B-2 ; C-3;")['tags']);
check('semicolons no errors', [], parseTagInput("A-1;B-2 ; C-3;")['errors']);
check('mixed separators and ranges', ['A-1', 'A-2', 'B-7', 'C-1', 'C-2'], parseTagInput("A-1 - A-2; B-7, C-1\u{2013}C-2")['tags']);
check('hyphen inside a tag untouched', ['A-0094', 'B-0001'], parseTagInput("A-0094 B-0001")['tags']);
echo "OK\n";
