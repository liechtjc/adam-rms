<?php
require __DIR__ . '/../src/common/libs/bCMS/translationRules.php';
function check($label, $expected, $actual) {
    if ($expected !== $actual) { echo "FAIL $label: " . json_encode($actual) . "\n"; exit(1); }
}

// Source hash ignores surrounding whitespace and line ending style
check('hash ignores whitespace', translationSourceHash("A ", "B"), translationSourceHash("A", "B\r\n"));
check('hash ignores CRLF inside', translationSourceHash("A\nB"), translationSourceHash("A\r\nB"));
check('hash differs on text', true, translationSourceHash("A", "B") !== translationSourceHash("A", "C"));
check('hash separates parts', true, translationSourceHash("A\nB") !== translationSourceHash("A", "B"));
check('hash is md5 length', 32, strlen(translationSourceHash("A")));

// Status
$hash = translationSourceHash("Lens", "Desc");
$row = ['assetTypesTranslations_sourceHash' => $hash, 'assetTypesTranslations_name' => 'Objectif', 'assetTypesTranslations_description' => 'Texte'];
check('no row is missing', 'missing', translationStatus(null, $hash, true));
check('different hash is stale', 'stale', translationStatus($row, translationSourceHash("Other"), true));
check('ok', 'ok', translationStatus($row, $hash, true));
$empty = $row; $empty['assetTypesTranslations_description'] = '';
check('empty description is incomplete', 'incomplete', translationStatus($empty, $hash, true));
check('null description is incomplete', 'incomplete', translationStatus(array_merge($empty, ['assetTypesTranslations_description' => null]), $hash, true));
check('no description needed is ok', 'ok', translationStatus($empty, $hash, false));
check('stale beats incomplete', 'stale', translationStatus($empty, translationSourceHash("Other"), true));
$same = $row; $same['assetTypesTranslations_name'] = 'Lens';
check('name equal to English is ok', 'ok', translationStatus($same, $hash, true));
$bare = ['sourceHash' => $hash, 'description' => 'Texte'];
check('bare row ok', 'ok', translationStatus($bare, $hash, true));
check('bare row with different hash is stale', 'stale', translationStatus($bare, translationSourceHash("Other"), true));
$withShort = $row; $withShort['assetTypesTranslations_short_description'] = 'Court';
$withShortEmpty = $empty; $withShortEmpty['x_short_description'] = 'Court';
check('short_description key ignored', 'incomplete', translationStatus($withShortEmpty, $hash, true));
check('prefixed row with extra key ok', 'ok', translationStatus($withShort, $hash, true));
$extra = $empty; $extra['assetTypesTranslations_descriptionExtra'] = 'More';
check('descriptionExtra key ignored', 'incomplete', translationStatus($extra, $hash, true));

// A translated description is needed only when the entity has one and the English one is not empty
check('needs description', true, translationNeedsDescription(true, "## Included\n- Lens cap"));
check('empty English description needs none', false, translationNeedsDescription(true, ''));
check('blank English description needs none', false, translationNeedsDescription(true, " \r\n\t "));
check('null English description needs none', false, translationNeedsDescription(true, null));
check('no description column needs none', false, translationNeedsDescription(false, 'Text'));
check('empty English description: empty translation is ok', 'ok', translationStatus($empty, $hash, translationNeedsDescription(true, '')));

// Languages
check('unset is fr and de required', [['code' => 'fr', 'required' => true], ['code' => 'de', 'required' => true]], parseTranslationLanguages(null));
check('empty is fr and de required', [['code' => 'fr', 'required' => true], ['code' => 'de', 'required' => true]], parseTranslationLanguages(' '));
check('three entries', [['code' => 'fr', 'required' => true], ['code' => 'de', 'required' => true], ['code' => 'it', 'required' => false]], parseTranslationLanguages('fr:required,de:required,it:optional'));
check('bare code, invalid dropped, lowercased', [['code' => 'fr', 'required' => true], ['code' => 'it', 'required' => false]], parseTranslationLanguages('FR,xx1,it:optional'));
check('spaces trimmed', [['code' => 'es', 'required' => false]], parseTranslationLanguages(' es : optional '));

// Slugs
check('plain', 'objectifs', proposeSlug('Objectifs', []));
check('accents and symbols', 'eclairage-support', proposeSlug('Éclairage + Support', []));
check('eszett', 'grosse', proposeSlug('Größe', []));
check('italian and spanish', 'perche-nino-citta', proposeSlug('Perché Niño Città', []));
check('taken', 'camera-2', proposeSlug('Caméra', ['camera']));
check('taken twice', 'camera-3', proposeSlug('Caméra', ['camera', 'camera-2']));
check('reserved', 'collections-2', proposeSlug('Collections', []));
check('blank', 'item', proposeSlug('   ', []));
$long = proposeSlug(str_repeat('abcd ', 60), []);
check('long name capped', true, strlen($long) <= 100 && substr($long, -1) !== '-');
$longTaken = proposeSlug(str_repeat('abcd ', 60), [$long]);
check('long name with suffix still capped', true, strlen($longTaken) <= 100 && substr($longTaken, -2) === '-2');
// Save-warning lines: one line per problem kind, upper-case codes, nothing when all is ok
check('warning lines none', [], translationWarningLines([]));
check('warning lines missing', ['Missing translation for FR, DE'], translationWarningLines(['fr' => 'missing', 'de' => 'missing']));
check('warning lines grouped in fixed order', ['Missing translation for DE', 'Stale translation for FR, IT', 'Incomplete translation (description missing) for ES'],
    translationWarningLines(['fr' => 'stale', 'de' => 'missing', 'it' => 'stale', 'es' => 'incomplete']));
check('warning lines skip ok', ['Stale translation for IT'], translationWarningLines(['fr' => 'ok', 'it' => 'stale']));
check('warning lines keep language order', ['Missing translation for DE, FR'], translationWarningLines(['de' => 'missing', 'fr' => 'missing']));
echo "OK\n";
