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

// Slugs are free text: an empty slug is the title itself, trimmed and otherwise untouched
check('slug from title is the title', 'Appareils photo / Caméras', translationSlugFromTitle('Appareils photo / Caméras'));
check('slug from title trimmed', 'Größe + Ü', translationSlugFromTitle("  Größe + Ü \t\n"));
check('slug from title keeps case and inner spaces', 'Collections  API', translationSlugFromTitle('Collections  API'));
check('slug from blank title', null, translationSlugFromTitle(" \t "));
check('slug from empty title', null, translationSlugFromTitle(''));

// English slugs to fill before an export: only parents whose slug is empty, copied from the name
check('missing english slugs', [2 => 'Lamp', 3 => 'Stand', 5 => 'Cable'], translationMissingEnglishSlugs([
    ['id' => 1, 'name' => 'Lens', 'slug' => 'Lens'],
    ['id' => 2, 'name' => ' Lamp ', 'slug' => ''],
    ['id' => 3, 'name' => 'Stand', 'slug' => '   '],
    ['id' => 4, 'name' => '  ', 'slug' => ''],
    ['id' => 5, 'name' => 'Cable'],
    ['id' => 6, 'name' => 'Other name', 'slug' => 'kept as it is'],
]));
check('missing english slugs none', [], translationMissingEnglishSlugs([['id' => 1, 'name' => 'Lens', 'slug' => 'lens']]));
check('missing english slugs empty list', [], translationMissingEnglishSlugs([]));
// Save-warning lines: one line per problem kind, upper-case codes, nothing when all is ok
check('warning lines none', [], translationWarningLines([]));
check('warning lines missing', ['Missing translation for FR, DE'], translationWarningLines(['fr' => 'missing', 'de' => 'missing']));
check('warning lines grouped in fixed order', ['Missing translation for DE', 'Stale translation for FR, IT', 'Incomplete translation (description missing) for ES'],
    translationWarningLines(['fr' => 'stale', 'de' => 'missing', 'it' => 'stale', 'es' => 'incomplete']));
check('warning lines skip ok', ['Stale translation for IT'], translationWarningLines(['fr' => 'ok', 'it' => 'stale']));
check('warning lines keep language order', ['Missing translation for DE, FR'], translationWarningLines(['de' => 'missing', 'fr' => 'missing']));
echo "OK\n";
