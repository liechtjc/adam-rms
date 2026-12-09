<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class AddEnglishSlugs extends AbstractMigration
{
    /** Parent table => length of its name column, which its new slug column copies. */
    private const PARENTS = [
        'assetCategoriesGroups' => 200,
        'assetCategories' => 200,
        'assetTypes' => 500,
    ];

    /** Translation tables: their slug column grows from 100 to the length of their name column. */
    private const TRANSLATION_TABLES = ['assetCategoriesGroupsTranslations', 'assetCategoriesTranslations', 'assetTypesTranslations'];
    private const OLD_SLUG_LENGTH = 100;
    private const NEW_SLUG_LENGTH = 500;

    /**
     * Slugs are free text copied from the title (the public site turns them into URLs). Adds the
     * English slug next to the name of each parent table and fills it for every row, soft-deleted
     * ones included, with the trimmed name (NULL for a blank name, never an empty slug). Widens the
     * translated slug columns so a copied name fits; the translated slugs already stored stay as they
     * are (the site uses them). Changing a column definition does not touch the rows, so the
     * translation tables' "_updated" times are kept.
     */
    public function up(): void
    {
        foreach (self::PARENTS as $table => $length) {
            $this->execute("ALTER TABLE `{$table}` ADD COLUMN `{$table}_slug` VARCHAR({$length}) CHARACTER SET utf8mb4 COLLATE utf8mb4_0900_ai_ci NULL AFTER `{$table}_name`;");
            $this->execute("UPDATE `{$table}` SET `{$table}_slug` = NULLIF(TRIM(`{$table}_name`), '');");
        }
        foreach (self::TRANSLATION_TABLES as $table) {
            $this->execute("ALTER TABLE `{$table}` MODIFY COLUMN `{$table}_slug` VARCHAR(" . self::NEW_SLUG_LENGTH . ") NULL;");
        }
    }

    /**
     * Aborts (does not truncate) if any translated slug is longer than 100 characters, before
     * changing anything. The English slugs are dropped.
     */
    public function down(): void
    {
        foreach (self::TRANSLATION_TABLES as $table) {
            $row = $this->fetchRow("SELECT COUNT(*) AS c FROM `{$table}` WHERE CHAR_LENGTH(`{$table}_slug`) > " . self::OLD_SLUG_LENGTH);
            if ((int) $row['c'] > 0) {
                throw new Exception("AddEnglishSlugs down(): {$row['c']} slug(s) in {$table} exceed " . self::OLD_SLUG_LENGTH . " characters - cannot restore varchar(" . self::OLD_SLUG_LENGTH . ") without truncating. Shorten them manually before rolling back.");
            }
        }
        foreach (self::TRANSLATION_TABLES as $table) {
            $this->execute("ALTER TABLE `{$table}` MODIFY COLUMN `{$table}_slug` VARCHAR(" . self::OLD_SLUG_LENGTH . ") NULL;");
        }
        foreach (array_keys(self::PARENTS) as $table) {
            $this->execute("ALTER TABLE `{$table}` DROP COLUMN `{$table}_slug`;");
        }
    }
}
