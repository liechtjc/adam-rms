<?php
/**
 * Rules for catalogue translations. Pure functions with no database access, so they can be
 * tested in tests/translationRules_test.php.
 */

/**
 * Fingerprint of the English text a translation was made from. Each part is trimmed and
 * its line endings are normalised, so whitespace differences never mark a translation stale.
 * Parts are joined with the unit separator, so ("A\nB") and ("A", "B") differ.
 * This rule is fixed: changing it would mark every existing translation stale.
 */
function translationSourceHash(string ...$parts): string {
    $clean = array_map(fn($part) => trim(str_replace("\r\n", "\n", $part)), $parts);
    return md5(implode("\x1f", $clean));
}

/**
 * Status of one translation row: 'missing' (no row), 'stale' (English changed since),
 * 'incomplete' (description needed but empty) or 'ok'. A name equal to the English one
 * never affects the status (some names are the same in every language).
 * The row's keys are exactly sourceHash and description, bare or with one table prefix
 * (for example assetTypesTranslations_sourceHash). Other keys, such as short_description,
 * are ignored.
 */
function translationStatus(?array $row, string $currentHash, bool $needsDescription): string {
    if ($row === null) return 'missing';
    $hash = null;
    $description = null;
    foreach ($row as $column => $value) {
        if (!preg_match('/^(?:[A-Za-z]+_)?(sourceHash|description)$/', (string)$column, $m)) continue;
        if ($m[1] === 'sourceHash') $hash = $value;
        else $description = $value;
    }
    if ($hash !== $currentHash) return 'stale';
    if ($needsDescription && trim((string)$description) === '') return 'incomplete';
    return 'ok';
}

/**
 * Whether a translation needs a description to count as complete: only when the entity has a
 * description (asset types) and its English description is not empty. Used for the status only
 * (export "untranslated" mode and the save warning); the source hash does not depend on it.
 */
function translationNeedsDescription(bool $hasDescription, ?string $englishDescription): bool {
    return $hasDescription && trim((string)$englishDescription) !== '';
}

/**
 * Parses the TRANSLATION_LANGUAGES setting, for example "fr:required,de:required,it:optional".
 * A bare code counts as required. Codes are lowercased; entries that are not exactly two
 * letters are dropped. Null or empty gives French and German, both required.
 *
 * @return array<int, array{code: string, required: bool}>
 */
function parseTranslationLanguages(?string $env): array {
    $languages = [];
    foreach (explode(',', (string)$env) as $entry) {
        $parts = explode(':', $entry, 2);
        $code = strtolower(trim($parts[0]));
        if (!preg_match('/^[a-z]{2}$/', $code)) continue;
        $required = strtolower(trim($parts[1] ?? 'required')) !== 'optional';
        $languages[] = ['code' => $code, 'required' => $required];
    }
    if (!$languages) {
        return [['code' => 'fr', 'required' => true], ['code' => 'de', 'required' => true]];
    }
    return $languages;
}

/**
 * The slug of a title that has none: the title itself, trimmed and otherwise unchanged (null for a
 * blank title). Slugs are free text, English and translated alike: AdamRMS checks no format and no
 * uniqueness; the public site turns a slug into a URL (accents, case, length) and resolves
 * duplicates. Once set, a slug is never changed automatically.
 */
function translationSlugFromTitle(string $title): ?string {
    $slug = trim($title);
    return $slug === '' ? null : $slug;
}

/**
 * The English slugs an export fills in: id => slug for every parent whose stored slug is empty
 * (missing, null or blank), copied from its name with translationSlugFromTitle(). A parent with a
 * blank name is left out. Parents keep their order.
 *
 * @param array[] $parents Normalised parents (id, name, slug)
 * @return array<int, string>
 */
function translationMissingEnglishSlugs(array $parents): array {
    $missing = [];
    foreach ($parents as $parent) {
        if (trim((string)($parent['slug'] ?? '')) !== '') continue;
        $slug = translationSlugFromTitle((string)$parent['name']);
        if ($slug !== null) $missing[(int)$parent['id']] = $slug;
    }
    return $missing;
}

/**
 * Turns the statuses of the required languages (code => 'missing'|'stale'|'incomplete'|'ok') into
 * the short lines of the save notice, for example "Missing translation for FR, DE". One line per
 * kind, in a fixed order, language codes in upper case and in the given order; 'ok' is skipped.
 * The caller passes required languages only, so an optional language is never mentioned.
 *
 * @param array<string, string> $statusByLanguage
 * @return string[]
 */
function translationWarningLines(array $statusByLanguage): array {
    $labels = [
        'missing' => 'Missing translation',
        'stale' => 'Stale translation',
        'incomplete' => 'Incomplete translation (description missing)',
    ];
    $lines = [];
    foreach ($labels as $status => $label) {
        $codes = [];
        foreach ($statusByLanguage as $code => $languageStatus) {
            if ($languageStatus === $status) $codes[] = strtoupper((string)$code);
        }
        if ($codes) $lines[] = $label . ' for ' . implode(', ', $codes);
    }
    return $lines;
}

