<?php
/**
 * Database access for catalogue translations. Entity-specific names come from
 * translationEntity(); the rules from translationRules.php. Uses the global $DBLIB.
 */
require_once __DIR__ . '/translationEntities.php';
require_once __DIR__ . '/translationRules.php';
require_once __DIR__ . '/translationActive.php';

/**
 * Non-deleted parents, normalised to id, name, slug (the English slug, '' when none),
 * description (asset types only), instances_id and parentId (group id of a category, category id
 * of an asset type, null for a group).
 * Own business only, plus shared rows (instances_id NULL) when $includeShared. Ordered by id.
 * Rows whose referenced parent is soft-deleted (a category in a deleted group) are excluded.
 * With $onlyId, only that parent is returned, and only when it passes the same scope rules.
 */
function translationParents(string $entity, int $instanceId, bool $includeShared, ?int $onlyId = null): array {
    global $DBLIB;
    $e = translationEntity($entity);
    $p = $e['parentTable'];
    if ($onlyId !== null) $DBLIB->where("$p.{$e['parentIdColumn']}", $onlyId);
    if ($e['refDeletedColumn']) {
        $DBLIB->join($e['refTable'], "$p.{$e['parentRefColumn']} = {$e['refTable']}.{$e['parentRefColumn']}", 'LEFT');
        $DBLIB->where("({$e['refTable']}.{$e['refDeletedColumn']} IS NULL OR {$e['refTable']}.{$e['refDeletedColumn']} = 0)");
    }
    if ($e['deletedColumn']) $DBLIB->where("$p.{$e['deletedColumn']}", 0);
    if ($includeShared) $DBLIB->where("($p.{$e['scopeColumn']} IS NULL OR $p.{$e['scopeColumn']} = ?)", [$instanceId]);
    else $DBLIB->where("$p.{$e['scopeColumn']}", $instanceId);
    $DBLIB->orderBy("$p.{$e['parentIdColumn']}", 'ASC');
    return array_map(fn($row) => translationNormaliseParent($e, $row), $DBLIB->get($p, null, "$p.*") ?: []);
}

/**
 * Ids of the active asset types among the shared ones and those of $instanceId, in one query. A
 * type is active when it has at least one asset with assets_deleted = 0 and no end date in the
 * past; linked assets count too. A shared type (instances_id NULL) counts the assets of every
 * business, a private type only the assets of its own business (the rule of api/assets/list.php
 * in all-instances mode).
 *
 * @return int[]
 */
function translationActiveTypeIds(int $instanceId): array {
    global $DBLIB;
    $DBLIB->join('assetTypes', 'assetTypes.assetTypes_id = assets.assetTypes_id', 'INNER');
    $DBLIB->where('assets.assets_deleted', 0);
    $DBLIB->where('(assets.assets_endDate IS NULL OR assets.assets_endDate >= CURRENT_TIMESTAMP())');
    $DBLIB->where('(assetTypes.instances_id IS NULL OR assets.instances_id = assetTypes.instances_id)');
    $DBLIB->where('(assetTypes.instances_id IS NULL OR assetTypes.instances_id = ?)', [$instanceId]);
    $DBLIB->groupBy('assets.assetTypes_id');
    return array_map('intval', array_column($DBLIB->get('assets', null, ['assets.assetTypes_id']) ?: [], 'assetTypes_id'));
}

/**
 * Active asset types, categories and groups visible to $instanceId (own plus shared), as sets of
 * id => true keyed by entity name (see translationActiveSets()). Three queries.
 */
function translationActive(int $instanceId): array {
    return translationActiveSets(
        translationActiveTypeIds($instanceId),
        translationParents('assetTypes', $instanceId, true),
        translationParents('assetCategories', $instanceId, true)
    );
}

/** One parent by id, normalised like translationParents (no scope check: callers scope first). Used by translationUpsert for the English name. */
function translationParent(string $entity, int $parentId): ?array {
    global $DBLIB;
    $e = translationEntity($entity);
    $DBLIB->where($e['parentIdColumn'], $parentId);
    $row = $DBLIB->getOne($e['parentTable']);
    return $row ? translationNormaliseParent($e, $row) : null;
}

function translationNormaliseParent(array $e, array $row): array {
    $parent = [
        'id' => (int)$row[$e['parentIdColumn']],
        'name' => (string)$row[$e['nameColumn']],
        'slug' => (string)($row[$e['slugColumn']] ?? ''),
        'instances_id' => $row[$e['scopeColumn']] === null ? null : (int)$row[$e['scopeColumn']],
        'parentId' => ($e['parentRefColumn'] && $row[$e['parentRefColumn']] !== null) ? (int)$row[$e['parentRefColumn']] : null,
    ];
    if ($e['hasDescription']) $parent['description'] = (string)($row[$e['descriptionColumn']] ?? '');
    return $parent;
}

/**
 * Raw translation rows (table-prefixed keys) as [parentId][language], plus "<t>_updatedUnix":
 * the last change as a Unix time (the TIMESTAMP column converted by MySQL, so it does not depend
 * on the connection's time zone), compared with an import file's export time.
 *
 * No scope or soft-delete filtering here: ids must come from translationParents(entity, <instance>,
 * includeShared); writing shared parents needs the server permission ASSETS:EDIT:ANY_ASSET_TYPE,
 * checked by the caller.
 */
function translationRows(string $entity, array $parentIds): array {
    global $DBLIB;
    $e = translationEntity($entity);
    $t = $e['transTable'];
    $rows = [];
    foreach (array_chunk(array_map('intval', $parentIds), 1000) as $chunk) {
        $DBLIB->where($e['parentIdColumn'], $chunk, 'IN');
        foreach ($DBLIB->get($t, null, ["$t.*", "UNIX_TIMESTAMP({$t}_updated) AS {$t}_updatedUnix"]) ?: [] as $row) {
            $rows[(int)$row[$e['parentIdColumn']]][$row["{$e['transTable']}_language"]] = $row;
        }
    }
    return $rows;
}

/** Current sourceHash of a normalised parent: name, plus description for asset types. */
function translationSource(string $entity, array $parent): string {
    $parts = [$parent['name']];
    if (translationEntity($entity)['hasDescription']) $parts[] = (string)($parent['description'] ?? '');
    return translationSourceHash(...$parts);
}

/**
 * Inserts or updates one translation. $clean holds the supplied fields (name, slug,
 * description). On insert the name falls back to the English one and a missing slug is copied
 * from that name (translationSlugFromTitle; the import already supplies it); on an existing row
 * only supplied fields change and the stored slug is frozen unless a slug is supplied. Slugs are
 * free text: no format or uniqueness check. The sourceHash is always set. Null and '' entries of
 * $clean are ignored. Throws RuntimeException when the insert fails.
 *
 * No scope or soft-delete filtering here: ids must come from translationParents(entity, <instance>,
 * includeShared); writing shared parents needs the server permission ASSETS:EDIT:ANY_ASSET_TYPE,
 * checked by the caller.
 */
function translationUpsert(string $entity, int $parentId, string $language, array $clean, string $sourceHash): void {
    global $DBLIB;
    $clean = array_filter($clean, fn($v) => $v !== null && $v !== '');
    $e = translationEntity($entity);
    $t = $e['transTable'];
    $idCol = $e['parentIdColumn'];
    $parent = translationParent($entity, $parentId);
    if ($parent === null) throw new InvalidArgumentException("Unknown $entity id $parentId");

    $name = $clean['name'] ?? $parent['name'];
    $data = [
        $idCol => $parentId,
        "{$t}_language" => $language,
        "{$t}_name" => $name,
        // Only used on insert: on an existing row the slug is written only when supplied
        "{$t}_slug" => $clean['slug'] ?? translationSlugFromTitle($name),
        "{$t}_sourceHash" => $sourceHash,
    ];
    if ($e['hasDescription']) $data["{$t}_description"] = $clean['description'] ?? null;

    $update = ["{$t}_sourceHash"];
    foreach (['name', 'slug', 'description'] as $field) {
        if (array_key_exists($field, $clean) && ($field !== 'description' || $e['hasDescription'])) $update[] = "{$t}_$field";
    }
    $DBLIB->onDuplicate($update);
    if ($DBLIB->insert($t, $data) === false) throw new RuntimeException($DBLIB->getLastError());
}

/**
 * Overwrites the English text of one parent (import option updateEnglish). $values holds 'name',
 * 'slug' and/or 'description' (asset types only). The update repeats the scope (own business or shared,
 * not soft-deleted) and must change exactly one row, else it throws, so the caller's transaction
 * is rolled back. Permission checks (shared parents need ASSETS:EDIT:ANY_ASSET_TYPE) are the
 * caller's: ids must come from translationParents(entity, <instance>, includeShared).
 */
function translationUpdateEnglish(string $entity, int $parentId, array $values, int $instanceId): void {
    global $DBLIB;
    $e = translationEntity($entity);
    $columns = ['name' => $e['nameColumn'], 'slug' => $e['slugColumn'], 'description' => $e['descriptionColumn']];
    $data = [];
    foreach ($values as $field => $value) {
        if (($columns[$field] ?? null) === null) throw new InvalidArgumentException("No English $field for $entity");
        $data[$columns[$field]] = (string)$value;
    }
    if (!$data) return;
    $DBLIB->where($e['parentIdColumn'], $parentId);
    $DBLIB->where("({$e['scopeColumn']} IS NULL OR {$e['scopeColumn']} = ?)", [$instanceId]);
    if ($e['deletedColumn']) $DBLIB->where($e['deletedColumn'], 0);
    if (!$DBLIB->update($e['parentTable'], $data)) throw new RuntimeException($DBLIB->getLastError() ?: "Could not update $entity $parentId");
    if ($DBLIB->count !== 1) throw new RuntimeException("$entity $parentId was not updated");
}

/**
 * Fills the empty English slugs of the parents about to be exported: each one in
 * translationMissingEnglishSlugs($parents) gets the slug copied from its name. Every update repeats
 * the export's scope (own business; shared rows only with $includeShared, which needs the server
 * permission ASSETS:EDIT:ANY_ASSET_TYPE, checked by the caller; not soft-deleted) and only writes
 * a slug that is still empty, so a slug set meanwhile is never overwritten. Returns id => slug for
 * the rows actually filled. Throws RuntimeException when an update fails. No transaction and no
 * audit entry here: the caller wraps both around this.
 *
 * @param array[] $parents Normalised parents from translationParents($entity, $instanceId, $includeShared)
 * @return array<int, string>
 */
function translationFillEnglishSlugs(string $entity, array $parents, int $instanceId, bool $includeShared): array {
    global $DBLIB;
    $e = translationEntity($entity);
    $filled = [];
    foreach (translationMissingEnglishSlugs($parents) as $id => $slug) {
        $DBLIB->where($e['parentIdColumn'], $id);
        $DBLIB->where("({$e['slugColumn']} IS NULL OR TRIM({$e['slugColumn']}) = '')");
        if ($includeShared) $DBLIB->where("({$e['scopeColumn']} IS NULL OR {$e['scopeColumn']} = ?)", [$instanceId]);
        else $DBLIB->where($e['scopeColumn'], $instanceId);
        if ($e['deletedColumn']) $DBLIB->where($e['deletedColumn'], 0);
        if (!$DBLIB->update($e['parentTable'], [$e['slugColumn'] => $slug])) throw new RuntimeException($DBLIB->getLastError() ?: "Could not fill the slug of $entity $id");
        if ($DBLIB->count === 1) $filled[$id] = $slug;
    }
    return $filled;
}

/**
 * The lines of the save notice for the required languages that are missing, stale or incomplete,
 * for example ["Missing translation for FR, DE", "Stale translation for IT"] (see
 * translationWarningLines); empty array when nothing to report. Optional languages are never listed.
 *
 * Scoped like translationParents($entity, $instanceId, true): a parent of another business, a
 * soft-deleted one or one under a deleted group gives an empty array (no status leaks out).
 *
 * @return string[]
 */
function translationWarnings(string $entity, int $parentId, int $instanceId): array {
    $parent = translationParents($entity, $instanceId, true, $parentId)[0] ?? null;
    if ($parent === null) return [];
    $hash = translationSource($entity, $parent);
    $rows = translationRows($entity, [$parentId])[$parentId] ?? [];
    $needsDescription = translationNeedsDescription(translationEntity($entity)['hasDescription'], $parent['description'] ?? null);
    $statuses = [];
    foreach (parseTranslationLanguages(getenv('TRANSLATION_LANGUAGES') ?: null) as $language) {
        if (!$language['required']) continue;
        $statuses[$language['code']] = translationStatus($rows[$language['code']] ?? null, $hash, $needsDescription);
    }
    return translationWarningLines($statuses);
}

/**
 * Finds the asset types of asset tags among the non-deleted assets of the given businesses (the
 * ones the user belongs to, like the asset search). One tag can exist in several businesses, so
 * each tag maps to a list of type ids. Tags compare case-insensitively, and spaces around a stored
 * tag are ignored.
 *
 * Case-insensitive matching relies on the assets_tag column collation (utf8mb4_0900_ai_ci, which
 * also ignores accents). That collation is NO PAD: a trailing space counts, so the stored tag is
 * trimmed on both sides of the comparison. Tags the collation matches but whose PHP keys differ
 * match nothing (fails safe). Which of the types the user may export is decided by the caller with
 * translationClassifyTags().
 *
 * @param int[] $instanceIds
 * @return array<string, int[]> lower-case tag => asset type ids
 */
function translationTagTypes(array $tags, array $instanceIds): array {
    global $DBLIB;
    $instanceIds = array_values(array_unique(array_map('intval', $instanceIds)));
    if (!$instanceIds || !$tags) return [];
    $typesByTag = [];
    foreach (array_chunk(array_values(array_unique(array_map('strval', $tags))), 1000) as $chunk) {
        $DBLIB->where('instances_id', $instanceIds, 'IN');
        $DBLIB->where('assets_deleted', 0);
        $DBLIB->where('TRIM(assets_tag)', $chunk, 'IN');
        foreach ($DBLIB->get('assets', null, ['assets_tag', 'assetTypes_id']) ?: [] as $row) {
            $key = mb_strtolower(trim((string)$row['assets_tag']), 'UTF-8');
            $typesByTag[$key][(int)$row['assetTypes_id']] = (int)$row['assetTypes_id'];
        }
    }
    return array_map('array_values', $typesByTag);
}
