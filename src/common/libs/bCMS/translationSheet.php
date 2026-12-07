<?php
/**
 * Validation of one translation import row (one spreadsheet row for one language).
 * Pure function with no database access, so it can be tested in tests/translationSheet_test.php.
 */
require_once __DIR__ . '/translationRules.php';
require_once __DIR__ . '/assetDescription.php';

const TRANSLATION_NAME_MAX = 500;
const TRANSLATION_SLUG_MAX = 100;

/** A cell as trimmed text; missing, null and array values give an empty string. */
function translationSheetCell(array $row, string $key): string {
    $value = $row[$key] ?? null;
    return is_scalar($value) ? trim((string)$value) : '';
}

/**
 * Validates a row with the keys name, slug and description (any may be missing, null or a number).
 * Returns ['clean' => array, 'errors' => string[]]. "clean" holds only the non-empty fields that
 * passed validation, so an empty cell can never wipe existing data. The caller rejects the row
 * when there are errors. A name is never compared with the English name here.
 */
function validateTranslationRow(array $row, bool $hasDescription): array {
    $clean = [];
    $errors = [];

    $name = translationSheetCell($row, 'name');
    if ($name !== '') {
        if (mb_strlen($name) > TRANSLATION_NAME_MAX) {
            $errors[] = 'Name is too long (maximum ' . TRANSLATION_NAME_MAX . ' characters)';
        } else {
            $clean['name'] = $name;
        }
    }

    $slug = translationSheetCell($row, 'slug');
    if ($slug !== '') {
        if (!preg_match('/^[a-z0-9]+(-[a-z0-9]+)*$/', $slug)) {
            $errors[] = 'Slug "' . $slug . '" may only contain lower-case letters, digits and single hyphens between them';
        } elseif (mb_strlen($slug) > TRANSLATION_SLUG_MAX) {
            $errors[] = 'Slug is too long (maximum ' . TRANSLATION_SLUG_MAX . ' characters)';
        } elseif (in_array($slug, TRANSLATION_RESERVED_SLUGS, true)) {
            $errors[] = 'Slug "' . $slug . '" is reserved and cannot be used';
        } else {
            $clean['slug'] = $slug;
        }
    }

    $description = str_replace("\r\n", "\n", translationSheetCell($row, 'description'));
    if ($description !== '') {
        if (!$hasDescription) {
            $errors[] = 'Description is not supported for this item';
        } else {
            $descriptionErrors = validateAssetDescription($description);
            foreach ($descriptionErrors as $error) {
                $errors[] = 'Description: ' . $error;
            }
            if (!$descriptionErrors) $clean['description'] = $description;
        }
    }

    return ['clean' => $clean, 'errors' => $errors];
}
