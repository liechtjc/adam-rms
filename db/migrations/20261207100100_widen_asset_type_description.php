<?php
declare(strict_types=1);

use Phinx\Migration\AbstractMigration;

final class WidenAssetTypeDescription extends AbstractMigration
{
    /** Translated descriptions can be longer than 1000 characters, so widen the column to TEXT. */
    public function up(): void
    {
        $this->execute("ALTER TABLE `assetTypes` MODIFY COLUMN `assetTypes_description` TEXT NULL COLLATE utf8mb4_0900_ai_ci;");
    }

    /**
     * Aborts (does not truncate) if any description is longer than 1000 characters.
     */
    public function down(): void
    {
        $row = $this->fetchRow("SELECT COUNT(*) AS c FROM assetTypes WHERE CHAR_LENGTH(assetTypes_description) > 1000");
        if ((int) $row['c'] > 0) {
            throw new Exception("WidenAssetTypeDescription down(): {$row['c']} asset type description(s) exceed 1000 characters - cannot restore varchar(1000) without truncating. Shorten them manually before rolling back.");
        }
        $this->execute("ALTER TABLE `assetTypes` MODIFY COLUMN `assetTypes_description` varchar(1000) NULL COLLATE utf8mb4_0900_ai_ci;");
    }
}
