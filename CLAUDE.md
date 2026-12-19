# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Git Workflow

This project is a fork of [adam-rms/adam-rms](https://github.com/adam-rms/adam-rms).
We maintain the ability to sync with upstream when needed.

### Branch Structure
- **`main`** - Pure mirror of upstream adam-rms/adam-rms (NO custom changes here)
- **`stage`** - Our customizations and development (staging environment)
- **`production`** - Live deployment (production environment)

### Release commands
The step-by-step commands (upstream sync, feature branches, hotfix) live in the `release` skill (`.claude/skills/release/SKILL.md`). The rules under "Important Rules" always apply.

### Environment Promotion

#### Deploy to Stage (Testing)
All custom features go to stage first:
```bash
git checkout stage
git push origin stage
```
- Pushing does not deploy: redeploy the staging stack manually in Portainer ("Pull and redeploy")
- Test thoroughly before promoting to production

#### Deploy to Production (Live)
Only after successful testing on stage, promote through a pull request `stage` → `production` on our fork:
```bash
gh pr create --repo liechtjc/adam-rms --base production --head stage \
  --title "Release: <summary>" --body "<what goes live>"
# Wait for CI (reviewdog), then merge with a merge commit
gh pr merge <number> --repo liechtjc/adam-rms --merge
```
- PRs are **only ever opened on `liechtjc/adam-rms`**: `gh` otherwise defaults to the upstream `adam-rms/adam-rms`. Always pass `--repo liechtjc/adam-rms` (and `gh repo set-default liechtjc/adam-rms` once per clone). Never open a PR, issue or comment on upstream.
- Feature branches still merge directly into `stage` (no PR).
- Before opening a release PR, bump the version shown in the app footer in `src/version/TAG.txt` and push it to `stage`.
- Merging does not deploy: redeploy production manually afterwards.

### Deployment Configuration
- Deployment is manual through Portainer: no GitHub Action, webhook or polling deploys `stage` or `production`
- See DEPLOYMENT_NOTES.md for infrastructure-specific details

### Branch Naming Conventions
- Features: `feature/description` (branched from `stage`)
- Bug fixes: `fix/description` (branched from `stage`)
- Hotfixes: `hotfix/description` (branched from `production` in emergencies)

### Important Rules
⚠️ **NEVER commit custom changes to `main`** - it must stay pure for upstream sync  
⚠️ **ALL custom work happens on `stage`** or feature branches from `stage`  
⚠️ **ALWAYS test on `stage` before promoting to `production`**  
⚠️ **NEVER automatically sync with upstream** - only on explicit request  
⚠️ **When syncing upstream, always test thoroughly on `stage` before `production`**  
⚠️ **`production` only changes through a PR on `liechtjc/adam-rms`** - never push to it directly, never target the upstream repo

## Development Commands

```bash
# Start development environment (auto-runs migrations and seeds)
docker-compose -f .devcontainer/docker-compose.yml up
```

## Tests

Test-driven development was started on this fork during the course of development (December 2026). Neither the tests nor this way of working is part of the upstream `adam-rms/adam-rms` project, and older code has no tests.

Tests are plain PHP scripts in `tests/` (no test framework). Each prints `OK`, or the first failure. Run them in the devcontainer (there is no PHP on the host):

```bash
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/projectBoard_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/blockedPeriod_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/maintenanceBoard_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationRules_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationTags_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/assetDescription_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationSheet_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationWorkbook_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationImport_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationCatalog_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationActive_test.php
```

- Nothing runs them automatically: run them after changing the code they cover (`src/common/libs/bCMS/projectBoard.php`, `maintenanceBoard.php`, `blockedPeriod.php`, `assetDescription.php`, `translation*.php`)
- They cover the dashboard list rules, the equipment blocked period and the translation rule libraries (rules, tags, description format, sheet validation, workbook, import planner, catalogue shaping, active entries), not templates, database queries or JavaScript; the translation endpoints, page and JavaScript are checked manually on stage
- For new logic, write the failing test first, and keep the rules in functions that need no database

## Critical Patterns

### Multi-tenancy (Always Required)
```php
$DBLIB->where("instances_id", $AUTH->data['instance']['instances_id']);
```

### Soft Deletes (Always Check)
```php
$DBLIB->where("table_deleted", 0);
```

### Blocked Period (availability and clashes)
Despite the column names, `projects_dates_use_*` is pick-up/return and `projects_dates_deliver_*` is the shoot ("Dates assets in use"). Equipment is blocked from the earlier of pick-up and shoot start to the later of return and shoot end (missing dates ignored; no start or no end blocks nothing; touching periods clash).
- Every availability or clash check uses `blockedPeriod()` / `clashingBookings()` (`src/common/libs/bCMS/blockedPeriod.php`), with the bookings read by `blockedPeriodStore.php`. Never compare one date pair in SQL. The separate `adam-mcp` server applies the same rule.
- A date change is refused only for clashes it creates, and a status change is checked only when it locks released assets again, so bookings that already overlap can still be edited.
- Prices and rental duration still use the shoot dates only. Equipment not yet returned after the period ends counts as free.

### Asset Statuses (Dispatch Board)
The project's instance owns the status set (`assetsAssignmentsStatus`, scoped by `instances_id`): every assignment in a project, including hired-in assets from other instances, uses the project instance's statuses. Validate a status against `$AUTH->data['instance']['instances_id']`, not the asset's instance.
```php
// Group assignments into board columns (by status id; NULL status = first column)
$PAGEDATA['BOARDASSETS'] = buildAssetBoard($statuses, $PAGEDATA['FINANCIALS'], $instanceName); // src/common/libs/bCMS/assetBoard.php
```
- `assetsAssignments.assetsAssignmentsStatus_id` is NULL until an asset is first dispatched; always filter `assetsAssignments_deleted = 0` when looking up assignments by tag.
- Swap (`api/projects/assets/swap.php`) is only allowed for assignments with a NULL status, to keep traceability of dispatched assets.

### Project pages (asset list, PDF export)
Details live in `.claude/rules/project-pages.md`, loaded when working under `src/project/` or `src/api/projects/`.

### Translations
The catalogue is translated for the Astro site (EN canonical; FR and DE, Italian prepared). AdamRMS stays English-only: translations are site content, edited through spreadsheets on the **Translations** page (`instances/configuration/translations.php`, tile in `instances_navigation.twig`).
- Three side tables, one per entity: `assetCategoriesGroupsTranslations`, `assetCategoriesTranslations`, `assetTypesTranslations` (migration `20261207100000`; slugs widened by `20261209100000`). They have no `instances_id` and no `_deleted` on purpose: scope comes from the parent. Ids always come from `translationParents()` (own rows, plus shared `instances_id IS NULL` rows when allowed; soft-deleted parents and categories under a deleted group left out; asset types have no soft delete). `UNIQUE(parent, language)`; `<t>_updated` is a TIMESTAMP that changes whenever a row's values change.
- Slugs are a free-text field next to the title, part of the translation process, not something users manage in AdamRMS:
  - English slug: `assetTypes_slug` (VARCHAR 500), `assetCategories_slug` and `assetCategoriesGroups_slug` (VARCHAR 200), each the length of its name column, nullable. Translated slugs: `<t>_slug`, VARCHAR(500) like the translated name. Migration `20261209100000` added the English columns, filled every existing parent row (soft-deleted ones too) with `TRIM(name)`, and widened the translated columns from 100; the translated slugs already stored (made by the old normalising rule, in use by the site) were kept.
  - An empty slug is copied from the title, exactly the trimmed text (`translationSlugFromTitle()`): English slugs by the export, translated ones by the import for a new row whose slug cell is empty (its translated name, else the English name the row is stored with). The export already shows that copy: a translated slug cell holds the stored slug, or the translated name (the English name for an untranslated language) when none is stored, so every slug cell of the file is filled.
  - Once set, a slug is frozen: nothing changes it automatically, not even a renamed title (the owner decides whether a new title should break the link). It changes only through the sheet: a different translated slug cell, or the English slug with `updateEnglish`. A changed slug changes the page address, and the old URL breaks.
  - No format, reserved-word or uniqueness check in AdamRMS, only sanity limits: trimmed, not empty when set, the column length, no emoji (4-byte) or control characters, valid UTF-8. Two entries may share a slug.
  - The Astro site does the rest when it builds URLs: it normalises the slug (accents, case, special characters, shortening), ends asset type URLs with `-<assetTypeId>`, and de-duplicates groups and categories (`-2`, `-3`) iterating them sorted by id (in the separate `rental-catalog` repository).
- `sourceHash` is the MD5 of the English parts (name, plus description for asset types), each trimmed with line endings normalised, joined with the unit separator `\x1f`; a different hash marks the translation stale. Empty cells never wipe stored data.
- Status (`translationStatus`): missing, stale, incomplete (a description is needed but empty) or ok. A description is needed only when the English one is not empty (`translationNeedsDescription`, used by the export's "untranslated" mode and the save warning). A stored name equal to the English one is a valid translation.
- Languages: env var `TRANSLATION_LANGUAGES`, read with `getenv()` (not the `Config` library), e.g. `fr:required,de:required,it:optional`; unset or empty gives `fr:required,de:required`. Both compose files pass it from the stack environment to the app. Only required languages trigger the save warning.
- Adding a language (e.g. Italian): add `it:optional` to `TRANSLATION_LANGUAGES` in the stack environment and redeploy (no migration or code change); export untranslated for `it`, translate, import all three entities; then the Astro side (`it.json`, static pages, hero/collection JSON, list emails, `PUBLIC_LOCALES` on stage); for production add `it` to `PUBLIC_LOCALES` and change to `it:required`.
- Rules without a database live in `src/common/libs/bCMS/`: `translationRules.php` (hash, status, needs-description rule, language parsing, slug copied from the title, English slugs to fill), `translationTags.php` (tag parsing), `assetDescription.php` (format validator, legacy converter, save check), `translationSheet.php`, `translationWorkbook.php` (.xlsx), `translationImport.php` (reader and planner), `translationCatalog.php`, `translationActive.php` (active categories and groups); `translationEntities.php` holds the entity definitions (data only); database access is in `translationStore.php`.
- Endpoints (`src/api/translations/`): `export.php`, `import.php`, `catalog.php` (read-only JSON of own plus shared entities with their translations, for the Astro build; only active entries unless `includeInactive=1`, POST field or query string). In the catalogue every item has `slug` (the stored English slug, else the name) and so has every translation (the stored slug, else the translated name).
- Active entries: an asset type is active when it has at least one asset with `assets_deleted = 0` and no `assets_endDate` in the past (linked assets count); a shared type counts the assets of every business, a private one only its own business's (the rule of `api/assets/list.php` with `instance=all`). A category is active when it holds an active asset type, a group when it holds an active category (among the visible ones). `translationActiveTypeIds()` is one query; `translationActiveSets()` derives categories and groups. The asset type export (modes all, untranslated, category, group), the asset types tab's dropdowns and `catalog.php` show only active entries by default; on the Asset types tab the export box "Include asset types without assets" (`includeInactive=1`, no extra permission) turns the filter off. The Categories and Groups tabs export and list every category and group (like `instances/customCategories.php`), with no box. Not filtered: the tags mode, the import and the save warnings (a new asset type has no assets yet). When the filter leaves no asset type, the export returns NOT-FOUND "No asset types with assets: tick Include asset types without assets".
- Export: modes all, untranslated, asset tags, a category, a group. The page's group and category dropdowns list shared groups and categories for everyone (they only filter: the exported rows stay in the user's scope, own only unless "Include shared asset types" is ticked). Tags are literal: AdamRMS accepts any text as an asset tag (`assets_tag` is free text, up to 200 characters), so there are no ranges and no required shape. Entries are separated by newlines, commas or semicolons (not spaces, which can belong to a tag); stored tags match case-insensitively and trimmed. Tags are looked up among the live assets of all the user's businesses (`translationTagTypes()`, like the asset search), one tag can match several types, and `translationClassifyTags()` sorts each tag: exported (type of the current business, or shared with the box ticked), unknown, hidden shared (tick "Include shared asset types") or in another of the user's businesses (reported, not exported). An export that selects nothing returns NOT-FOUND "Nothing to export". Before the file is built (not with `dryRun`), each exported row whose English slug is empty gets the trimmed name as its slug (`translationFillEnglishSlugs()`, same scope as the export, only slugs still empty), in one transaction with one `TRANSLATIONS-EXPORT-SLUGS` audit entry on the parent table: `{"filled": [{id, slug}]}`. The workbook: columns id, English name, English slug, (asset types) English description, then per language name, slug, (asset types) description; the translated name is pre-filled with the English name, the translated slug cell holds the stored slug or stays empty (the import then copies the name); hidden `meta` sheet (entity, format `1`, export time in B3, UTC ISO), protected sheet with only the translation cells editable (text format `@`; column and row resizing allowed), wrapped description columns.
- Import: `mode=preview` (writes nothing) or `mode=apply`, all-or-nothing in one transaction, capped at 2 MB and 2,000 rows, rejecting formula cells, 4-byte (emoji) and control characters, serialised by the MySQL lock `adamrms-translations-import`.
  - The preview and result table shows one line per entity (ID, English name, a coloured badge per language, Notes): the response lines carry the entity's English `name` (shortened to 80 characters, escaped), and the page groups them with `groupImportLines()`; entities with an error come first, and "Hide unchanged and skipped" (ticked by default) replaces the entities whose languages are all unchanged or skipped by one line ("16 unchanged or skipped: FR, DE"). The title row stays fixed while the list scrolls. Language codes are upper case everywhere (page, notices, messages, export headers `name_FR`, `slug_FR`, `description_FR`); the English columns of the file stay `English name`, `English slug` and `English description`, and only the preview table's title says "EN name". The import reads language headers in either case and also accepts `EN name`, `EN slug` and `EN description`; a file without the `English slug` column (exported before it was added) is still read. The shared checkbox is labelled per tab: "Include shared asset types", "Include shared categories", "Include shared groups".
  - Stale file: a language whose stored row changed after the file's export time (meta B3) and would be updated is an error ("changed since this file was exported"), so an older file never overwrites newer work; identical values stay unchanged. Files without B3 (exported before this check) are not checked.
  - A name equal to English with no description, and a slug that is empty or the same text, on a language with no stored row is an untouched pre-fill (what the export writes) and is skipped, unless the page's "Accept names equal to English" box is ticked (`acceptEnglishNames=1`, off by default): then it is imported, so an untouched exported file creates English-named rows.
  - Re-importing identical values on a stale row stays "unchanged" and stale; a slug-only edit does not refresh `sourceHash` either. A changed translated slug is a `slugChange` line and is listed in the audit entry.
  - The `TRANSLATIONS-IMPORT` audit entry holds `{"summary": counts, "slugChanges": [{id, language, old, new}]}`.
  - "Update the English text from the sheet" (`updateEnglish=1`, off by default, destructive; off, the English cells are not even read): English cells that differ from the stored ones (trimmed, CRLF as LF) overwrite the parent's name, slug and description in the same transaction, stored trimmed with LF. Same permissions as editing in the app (shared parents need `ASSETS:EDIT:ANY_ASSET_TYPE`, other businesses' parents are never changed). An empty name, a name or slug longer than the name column (500 asset types, 200 categories and groups), a description over 2,000 characters and emoji or control characters are errors; an empty slug or description cell keeps the stored one (warning); a file without the `English slug` column leaves the English slugs alone; `##` format problems are warnings. With the option off, the English slug cell is ignored like the other English cells. The preview lists each change as `old -> new` (100 characters each) and the summary adds `englishChanges` and `warnings`. Each changed parent gets a `TRANSLATIONS-IMPORT-ENGLISH` audit entry (parent table, target id, `{"id", "changes": {field: {old, new}}}`), written inside the transaction. Translations of that parent in the same file follow the new English: new or changed ones get the new hash, kept ones (unchanged or slug-only) only when they were up to date; other languages become stale. The English slug is not part of the source text: an English change of the slug alone moves no hash.
  - The English columns are locked in the export (sheet protection without a password): to edit them, unprotect the sheet (Excel: Review > Unprotect Sheet; LibreOffice: Tools > Protect Sheet). The parent tables have no "updated" column, so a file older than an English edit made in the app is not detected: it would revert that edit, which shows in the preview as an English change whose old text is not the one exported. Export again rather than reuse an old file.
- Save warning: `editAssetType.php`, `newAssetType.php`, `categories/edit.php` and `categories/groups/edit.php` return `translationWarnings` (non-blocking, required languages only, empty for a parent outside the caller's scope): short lines built by `translationWarningLines()`, e.g. `Missing translation for FR, DE`, `Stale translation for IT`. The three pages (`asset.twig`, `newAsset.twig`, `customCategories.twig`) show them with the shared `static-assets/js/translationNotice.js` (included by `assets/template.twig`): a small window top right below the navbar: white title bar ("Saved!", close cross at the right), yellow area with the circled exclamation mark and a table (label, languages), one line per row; it closes by itself after 4 seconds or with the cross. Pages that reload after saving (asset type, categories, groups) reload at once and show the notice on the fresh page (`showTranslationWarningAfterReload()`, kept in sessionStorage for at most a minute); the new-asset page shows it directly. The two asset type endpoints refuse an English description over 2,000 characters (`\r\n` counted once; textareas have `maxlength="2000"`) and return format problems as `descriptionWarnings`, shown in the same toast and never blocking (legacy text fails the format until converted).
- Permissions (no new ones): `ASSETS:ASSET_TYPES:EDIT` for asset types, `ASSETS:ASSET_CATEGORIES:EDIT` for categories and groups, plus server permission `ASSETS:EDIT:ANY_ASSET_TYPE` for shared content (`instances_id IS NULL`, last writer wins; for English text through the import too, although `editAssetType.php` also lets users without it edit shared types of their currency). `catalog.php` needs `ASSETS:ASSET_CATEGORIES:VIEW`, which now also lists the `app-v1` token type.
- Description format: `## Included` (`- ` items), `## Description`, `## Specification` (`Key: value`), plus `**bold**` and `*italic*`; English keys in every language, limit 2000 characters (`ASSET_DESCRIPTION_MAX`). Text without a `##` heading goes under Description; near-misses such as `Included:` or `## included` are rejected.

#### One-time description conversion (local script, not committed)
`scripts/convert_asset_descriptions.php` lives in the untracked `scripts/` folder (deliberately not in git; recreate it from this list if lost). It converts legacy `Included:` / `Description:` / `Specification:` descriptions to the `##` format using the committed `convertLegacyDescription` rules.
- Connects with the app's `DB_*` env vars through a standalone `MysqliDb` (utf8mb4); dry run by default (lists rows that would change with their owner, `unrecognised` text and rows over the limit; writes nothing).
- `--instance <id>` limits it to shared asset types and those of that business; without it every business's asset types are converted. Always pass it, with the id of the business whose catalogue is published.
- `--apply` first checks that `assetTypesTranslations` exists, writes `asset-descriptions-backup-<timestamp>.json` beside the script (`--backup-dir <dir>` to change it), then updates the changed rows in one transaction, each guarded by the original text, and checks the commit. Rows whose converted text fails validation or exceeds the limit are skipped and need hand editing.
- In the same transaction it moves the `sourceHash` of translations that were up to date from hash(name, original) to hash(name, converted), keeping their `_updated` time, so the conversion does not mark them stale. Out-of-date translations are left as they are.
- `--restore <file>` puts the originals back, only for rows still equal to the converted text, and moves those hashes back.
- Convert before the first translations import on each environment: exports made before the conversion show the legacy English text, and translated descriptions must use the `##` format.
- Timing: production is converted only in the combined release with the Astro catalogue work, because the live site still uses the raw description in meta tags and JSON-LD.
- Running it in a deployed container (the image runs as `www-data`, `/var/www/html` is owned by root, and everything copied in is lost on the next redeploy):
  ```bash
  docker exec -u root <app-container> mkdir -p /var/www/html/scripts   # so ../vendor resolves
  docker cp scripts/convert_asset_descriptions.php <app-container>:/var/www/html/scripts/
  docker exec <app-container> php /var/www/html/scripts/convert_asset_descriptions.php --instance <id>
  docker exec <app-container> php /var/www/html/scripts/convert_asset_descriptions.php --instance <id> --apply --backup-dir /tmp
  docker cp <app-container>:/tmp/asset-descriptions-backup-<timestamp>.json .   # right away, then check it opens and lists the rows
  ```
  The app container is named `<project>-app` after the compose project (stacks `dev-adam-rms` and `prod-adam-rms`): check the exact name with `docker ps` first.

#### Rollout (manual steps for the maintainer, not run automatically)
1. Redeploy stage in Portainer (the migration runs on start).
2. Dry run of the conversion script on stage with `--instance`; review the `unrecognised` list and fix stray labels by hand.
3. Take a stage database dump, then `--apply` with `--backup-dir /tmp`, copy the backup out with `docker cp`, and check a few asset pages.
4. Only then start translating on stage (convert before the first import).
5. Production, only in the combined release: take a database dump, dry run, `--apply`, and keep the backup JSON.

## Naming Conventions

- **Database columns**: `snake_case` with table prefix (e.g., `projects_id`, `users_userid`)
- **PHP variables**: `camelCase`
- **Classes**: `PascalCase`
- **Constants**: `UPPERCASE`

## Code Review Checklist

- Authentication and authorization checks present
- Instance scoping on all queries (`instances_id`)
- Soft delete flag checks (`*_deleted = 0`)
- Parameterized queries via `$DBLIB` (no SQL concatenation)
- Proper error handling with `finish()` for APIs
- UK English spelling (enforced by Reviewdog)
