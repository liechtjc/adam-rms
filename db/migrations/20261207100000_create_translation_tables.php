<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class CreateTranslationTables extends AbstractMigration
{
    /** Translation table => [parent table, parent id column]. */
    private const TABLES = [
        'assetCategoriesGroupsTranslations' => ['assetCategoriesGroups', 'assetCategoriesGroups_id'],
        'assetCategoriesTranslations' => ['assetCategories', 'assetCategories_id'],
        'assetTypesTranslations' => ['assetTypes', 'assetTypes_id'],
    ];

    /**
     * Creates one translation table per catalogue level. Slug uniqueness is enforced in PHP
     * (translationUpsert and the import), not by an index: category slugs are unique within
     * their group, which these tables do not store.
     */
    public function up(): void
    {
        foreach (self::TABLES as $table => [$parent, $parentId]) {
            $extra = $table === 'assetTypesTranslations' ? "`{$table}_description` TEXT NULL," : '';
            $this->execute("CREATE TABLE `{$table}` (
                `{$table}_id` INT NOT NULL AUTO_INCREMENT,
                `{$parentId}` INT NOT NULL,
                `{$table}_language` CHAR(2) NOT NULL,
                `{$table}_name` VARCHAR(500) NOT NULL,
                {$extra}
                `{$table}_slug` VARCHAR(100) NULL,
                `{$table}_sourceHash` CHAR(32) NULL,
                `{$table}_updated` TIMESTAMP NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
                PRIMARY KEY (`{$table}_id`),
                UNIQUE KEY `{$table}_parent_language` (`{$parentId}`, `{$table}_language`),
                CONSTRAINT `{$table}_parent_fk` FOREIGN KEY (`{$parentId}`) REFERENCES `{$parent}` (`{$parentId}`) ON DELETE CASCADE
            ) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_0900_ai_ci;");
        }
    }

    public function down(): void
    {
        foreach (array_keys(self::TABLES) as $table) {
            $this->execute("DROP TABLE IF EXISTS `{$table}`;");
        }
    }
}
