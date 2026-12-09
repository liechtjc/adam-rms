<?php
/**
 * Builds the translations export workbook. No database access: the parents and translation rows
 * are passed in, so it can be tested in tests/translationWorkbook_test.php. The header names are
 * read back by the import, so they live only in translationWorkbookHeaders().
 */
require_once __DIR__ . '/translationEntities.php';

use PhpOffice\PhpSpreadsheet\Cell\Coordinate;
use PhpOffice\PhpSpreadsheet\Cell\DataType;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Style\Alignment;
use PhpOffice\PhpSpreadsheet\Style\NumberFormat;
use PhpOffice\PhpSpreadsheet\Style\Protection;
use PhpOffice\PhpSpreadsheet\Worksheet\Worksheet;

const TRANSLATION_WORKBOOK_FORMAT = '1';

/** The current time as written to meta B3: UTC, ISO 8601, whole seconds. */
function translationWorkbookTime(): string {
    return gmdate('Y-m-d\TH:i:s\Z');
}

/**
 * Ordered header row: id, English name, English slug, (asset types) English description, then per
 * language name_<code>, slug_<code> and (asset types) description_<code>. The import accepts files
 * without "English slug" (exported before it was added).
 *
 * @param array<int, array{code: string}> $languages
 * @return string[]
 */
function translationWorkbookHeaders(string $entity, array $languages): array {
    $hasDescription = translationEntity($entity)['hasDescription'];
    $headers = ['id', 'English name', 'English slug'];
    if ($hasDescription) $headers[] = 'English description';
    foreach ($languages as $language) {
        // Upper-case language codes, as everywhere on screen; the import reads either case
        $code = strtoupper($language['code']);
        $headers[] = 'name_' . $code;
        $headers[] = 'slug_' . $code;
        if ($hasDescription) $headers[] = 'description_' . $code;
    }
    return $headers;
}

/**
 * The hidden "meta" sheet holds entity (A1/B1), format (A2/B2) and the export time (A3/B3, UTC,
 * for example 2026-12-07T10:15:30Z), which the import uses to refuse overwriting rows changed
 * since the export. The English columns (name, slug, description) are locked. A translated slug
 * cell holds the stored slug, or the translated name (the English name when untranslated) when there is none.
 *
 * @param array[] $parents Normalised rows from translationParents() (slug: the English slug)
 * @param array $rowsByParent As returned by translationRows(): [parentId][language] => raw row
 * @param array<int, array{code: string}> $languages
 * @param string|null $exportedAt Export time as written to meta B3; null for now. The caller
 *        takes it before reading the rows, so a change made while exporting counts as later.
 */
function buildTranslationWorkbook(string $entity, array $parents, array $rowsByParent, array $languages, ?string $exportedAt = null): Spreadsheet {
    $e = translationEntity($entity);
    $t = $e['transTable'];
    $hasDescription = $e['hasDescription'];
    $readOnlyColumns = $hasDescription ? 4 : 3;

    $book = new Spreadsheet();
    $sheet = $book->getActiveSheet();
    $sheet->setTitle('Translations');

    $put = function (int $column, int $row, $value) use ($sheet) {
        $sheet->setCellValueExplicit([$column, $row], (string)($value ?? ''), DataType::TYPE_STRING);
    };

    $headers = translationWorkbookHeaders($entity, $languages);
    foreach ($headers as $i => $header) $put($i + 1, 1, $header);

    $rowNumber = 1;
    foreach ($parents as $parent) {
        $rowNumber++;
        $column = 1;
        $put($column++, $rowNumber, $parent['id']);
        $put($column++, $rowNumber, $parent['name']);
        $put($column++, $rowNumber, $parent['slug'] ?? '');
        if ($hasDescription) $put($column++, $rowNumber, $parent['description'] ?? '');
        foreach ($languages as $language) {
            $stored = $rowsByParent[$parent['id']][$language['code']] ?? null;
            $name = $stored !== null ? ($stored["{$t}_name"] ?? $parent['name']) : $parent['name'];
            $put($column++, $rowNumber, $name);
            // The slug cell holds the stored slug, or the title when there is none (the slug starts as a copy of the title)
            $storedSlug = (string)($stored["{$t}_slug"] ?? '');
            $put($column++, $rowNumber, trim($storedSlug) !== '' ? $storedSlug : $name);
            if ($hasDescription) $put($column++, $rowNumber, $stored["{$t}_description"] ?? '');
        }
    }

    // Lock the read-only columns: protect the sheet (no password) and unlock the translation cells.
    // Resizing columns and rows stays allowed (false = not protected), so long texts can be read
    $lastColumn = count($headers);
    $lastRow = max($rowNumber, 2);
    $sheet->getProtection()->setSheet(true)->setFormatColumns(false)->setFormatRows(false);
    if ($lastColumn > $readOnlyColumns) {
        $first = Coordinate::stringFromColumnIndex($readOnlyColumns + 1);
        $last = Coordinate::stringFromColumnIndex($lastColumn);
        $editable = $sheet->getStyle("{$first}2:{$last}{$lastRow}");
        $editable->getProtection()->setLocked(Protection::PROTECTION_UNPROTECTED);
        // Text format: Excel would otherwise turn "007" or "1/2" into numbers or dates
        $editable->getNumberFormat()->setFormatCode(NumberFormat::FORMAT_TEXT);
    }
    // Widths: descriptions wide and wrapped, names and slugs medium; data rows aligned to the top
    foreach ($headers as $i => $header) {
        $column = Coordinate::stringFromColumnIndex($i + 1);
        $isDescription = $header === 'English description' || str_starts_with($header, 'description_');
        $isSlug = $header === 'English slug' || str_starts_with($header, 'slug_');
        $width = $header === 'id' ? 10 : ($isDescription ? 60 : ($isSlug ? 30 : 35));
        $sheet->getColumnDimension($column)->setWidth($width);
        if ($isDescription) $sheet->getStyle("{$column}2:{$column}{$lastRow}")->getAlignment()->setWrapText(true);
    }
    $sheet->getStyle('A2:' . Coordinate::stringFromColumnIndex($lastColumn) . $lastRow)->getAlignment()->setVertical(Alignment::VERTICAL_TOP);
    $sheet->getStyle('A1')->getFont()->setBold(true);
    $sheet->getStyle('A1:' . Coordinate::stringFromColumnIndex($lastColumn) . '1')->getFont()->setBold(true);
    $sheet->freezePane('A2');

    $meta = $book->createSheet();
    $meta->setTitle('meta');
    $meta->setCellValueExplicit('A1', 'entity', DataType::TYPE_STRING);
    $meta->setCellValueExplicit('B1', $entity, DataType::TYPE_STRING);
    $meta->setCellValueExplicit('A2', 'format', DataType::TYPE_STRING);
    $meta->setCellValueExplicit('B2', TRANSLATION_WORKBOOK_FORMAT, DataType::TYPE_STRING);
    $meta->setCellValueExplicit('A3', 'exported', DataType::TYPE_STRING);
    $meta->setCellValueExplicit('B3', $exportedAt ?? translationWorkbookTime(), DataType::TYPE_STRING);
    $meta->setSheetState(Worksheet::SHEETSTATE_HIDDEN);

    $book->setActiveSheetIndex(0);
    return $book;
}
