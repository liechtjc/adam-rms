# CLAUDE.md

This file provides guidance to Claude Code (claude.ai/code) when working with code in this repository.

## Project Overview

AdamRMS is an advanced Rental Management System for Theatre, AV & Broadcast. It provides comprehensive asset management, project tracking, client management, and billing capabilities for rental businesses. Licensed under AGPLv3.

## Technology Stack

- **Backend**: PHP 8.0+ with Twig 3.7 templating
- **Database**: MySQL 8.0 via custom `adam-rms/mysqli-database-class` wrapper
- **Key Libraries**: `moneyphp/money` (currency), `firebase/php-jwt` (auth), `aws/aws-sdk-php` (S3 storage), `robmorgan/phinx` (migrations)
- **Infrastructure**: Docker (PHP 8.3-Apache), GitHub Actions CI/CD

## Git Workflow

This project is a fork of [adam-rms/adam-rms](https://github.com/adam-rms/adam-rms).
We maintain the ability to sync with upstream when needed.

### Branch Structure
- **`main`** - Pure mirror of upstream adam-rms/adam-rms (NO custom changes here)
- **`stage`** - Our customizations and development (staging environment)
- **`production`** - Live deployment (production environment)

### Syncing with Upstream (On-Demand Only)

**Only sync when explicitly needed** (e.g., to get a specific upstream feature or important bug fix):
```bash
# Sync main with upstream (only when explicitly requested)
git checkout main
git fetch upstream
git merge upstream/main
git push origin main

# Merge upstream updates into our custom work
git checkout stage
git merge main
# Resolve conflicts if any (our customizations may conflict with upstream changes)
git push origin stage

# After testing on stage, update production via a PR (see "Deploy to Production")
gh pr create --repo liechtjc/adam-rms --base production --head stage
```

**Important:** Do NOT automatically sync with upstream. Only pull updates when:
- A critical security fix is released upstream
- A specific upstream feature is needed
- Explicitly decided to incorporate upstream changes

### Feature Development

All custom development happens on `stage` or feature branches from `stage`:
```bash
# Create feature branch from stage
git checkout stage
git pull origin stage
git checkout -b feature/description

# Develop and commit
git add .
git commit -m "Description of changes"
git push origin feature/description

# Merge back to stage
git checkout stage
git merge feature/description
git push origin stage

# Cleanup
git branch -d feature/description
git push origin --delete feature/description
```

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
- Docker compose files in `deploy/` directory
  - `deploy/docker-compose.stage.yml` - Staging environment configuration
  - `deploy/docker-compose.prod.yml` - Production environment configuration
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

### Hotfix Workflow (Emergency Only)
If production is broken and needs immediate fix:
```bash
# Create hotfix from production
git checkout production
git checkout -b hotfix/critical-issue
# Make fix and test
git commit -m "Hotfix: critical issue"

# Merge to production via a PR on our fork
git push origin hotfix/critical-issue
gh pr create --repo liechtjc/adam-rms --base production --head hotfix/critical-issue
gh pr merge <number> --repo liechtjc/adam-rms --merge
git checkout production
git pull origin production

# Backport to stage
git checkout stage
git merge production
git push origin stage

# Cleanup
git branch -d hotfix/critical-issue
```

## Development Commands

```bash
# Start development environment (auto-runs migrations and seeds)
docker-compose -f .devcontainer/docker-compose.yml up

# Access points:
# - App: http://localhost:8080
# - phpMyAdmin: http://localhost:8082
# - Mailpit: http://localhost:8083

# Database migrations
php vendor/bin/phinx migrate
php vendor/bin/phinx seed:run

# Install dependencies
composer install
```

## Tests

Test-driven development was started on this fork during the course of development (December 2026). Neither the tests nor this way of working is part of the upstream `adam-rms/adam-rms` project, and older code has no tests.

Tests are plain PHP scripts in `tests/` (no test framework). Each prints `OK`, or the first failure. Run them in the devcontainer (there is no PHP on the host):

```bash
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/projectBoard_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/maintenanceBoard_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationRules_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationTags_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/assetDescription_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationSheet_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationWorkbook_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationImport_test.php
docker exec adam-rms_devcontainer-app-1 php /workspace/tests/translationCatalog_test.php
```

- Nothing runs them automatically: run them after changing the code they cover (`src/common/libs/bCMS/projectBoard.php`, `maintenanceBoard.php`, `assetDescription.php`, `translation*.php`)
- They cover the dashboard list rules and the translation rule libraries (rules, tags, description format, sheet validation, workbook, import planner, catalogue shaping), not templates, database queries or JavaScript; the translation endpoints, page and JavaScript are checked manually on stage
- For new logic, write the failing test first, and keep the rules in functions that need no database

## Architecture

### Request Flow

- **Web Pages**: `*.php` controller → `headSecure.php` → sets `$PAGEDATA` → renders `*.twig`
- **API Endpoints**: `api/**/*.php` → `apiHeadSecure.php` → `finish()` with JSON response
- **Public Pages**: Login pages use `head.php` (no auth required)

### Global Variables

- `$DBLIB` - Database wrapper for parameterized queries
- `$AUTH` - Authentication/authorization with user data and permissions
- `$TWIG` - Template engine instance
- `$CONFIG` - Application configuration
- `$PAGEDATA` - Data array for Twig templates
- `$bCMS` - Business logic helpers (audit logging, S3, sanitization)

### Directory Structure

- `src/` - Main application code
  - `api/` - RESTful API endpoints (~28 modules)
  - `common/` - Shared initialization and utilities
    - `libs/Auth/` - Permission system (serverActions.php, instanceActions.php)
    - `libs/bCMS/` - Business logic helpers
  - Feature modules: `assets/`, `project/`, `clients/`, `instances/`, etc.
- `db/migrations/` - Phinx database migrations (40+)

## Database Patterns

```php
// Always use $DBLIB for parameterized queries
$DBLIB->where("projects.instances_id", $AUTH->data['instance']['instances_id']);
$DBLIB->where("projects_deleted", 0);  // Always check soft delete
$DBLIB->join("clients", "projects.clients_id=clients.clients_id", "LEFT");
$projects = $DBLIB->get("projects", null, ["projects_id", "projects_name"]);

// INSERT
$DBLIB->insert("tableName", ["column1" => $value1]);

// UPDATE
$DBLIB->where("id", $id);
$DBLIB->update("tableName", ["column" => $newValue]);
```

## API Response Format

```php
// Success
finish(true, false, ["data" => $result]);

// Error
finish(false, ["code" => "ERROR_CODE", "message" => "Human readable error"]);
```

## Permission System (Two-Tier)

### Server Permissions
Global permissions across all instances. Defined in `src/common/libs/Auth/serverActions.php`.

```php
if (!$AUTH->serverPermissionCheck("USERS:EDIT")) die($TWIG->render('404.twig', $PAGEDATA));
```

### Instance Permissions
Specific to individual instances/businesses. Defined in `src/common/libs/Auth/instanceActions.php`.

```php
if (!$AUTH->instancePermissionCheck("ASSETS:CREATE")) die($TWIG->render('404.twig', $PAGEDATA));

// API endpoint pattern
if (!$AUTH->instancePermissionCheck("PROJECTS:EDIT"))
    finish(false, ["code" => "AUTH-ERROR", "message" => "No auth for action"]);
```

### Adding New Permissions

Add to `instanceActions.php` or `serverActions.php`:

```php
'CUSTOM:NEW_FEATURE:VIEW' => [
    'Category' => 'Custom',
    'Table' => 'New Feature',
    'Type' => 'View',
    'Combined Text Description' => 'Custom - New Feature: View',
    'Supported Token Types' => ["web-session"],
],
```

## Critical Patterns

### Multi-tenancy (Always Required)
```php
$DBLIB->where("instances_id", $AUTH->data['instance']['instances_id']);
```

### Soft Deletes (Always Check)
```php
$DBLIB->where("table_deleted", 0);
```

### Money Handling
```php
use Money\Currency;
use Money\Money;

$amount = new Money($valueInCents, new Currency($AUTH->data['instance']['instances_config_currency']));
$formatted = apiMoney($amount);
```

### Asset Statuses (Dispatch Board)
The project's instance owns the status set (`assetsAssignmentsStatus`, scoped by `instances_id`): every assignment in a project, including hired-in assets from other instances, uses the project instance's statuses. Validate a status against `$AUTH->data['instance']['instances_id']`, not the asset's instance.
```php
// Group assignments into board columns (by status id; NULL status = first column)
$PAGEDATA['BOARDASSETS'] = buildAssetBoard($statuses, $PAGEDATA['FINANCIALS'], $instanceName); // src/common/libs/bCMS/assetBoard.php
```
- `assetsAssignments.assetsAssignmentsStatus_id` is NULL until an asset is first dispatched; always filter `assetsAssignments_deleted = 0` when looking up assignments by tag.
- Swap (`api/projects/assets/swap.php`) is only allowed for assignments with a NULL status, to keep traceability of dispatched assets.

### Project Asset List (Assets View)
`src/project/project_assets.twig` renders one merged list: `FINANCIALS.assetsAssigned` plus every `FINANCIALS.assetsAssignedSUB[*].assets`, sorted by `assetCategories_rank`. Type groups stay per owner (asset types belong to one instance); `tableItem.twig` shows an owner badge per asset when `ownerName` is passed.
- Totals bar uses `FINANCIALS.prices` and is shown only when `project.projectsTypes_config_finance == 1` (the "Finance" flag on the instance's Project Types page).
- Edits (comment/price/discount/status/swap/remove) still `location.reload()`; collapsed categories/types are kept in `localStorage` (`adamrms-project-{id}-assets-state`) so the view reopens the same way.
- Money is always formatted in the viewing instance's currency; there is no per-owner currency conversion.

### PDF Export (Quote / Invoice / Delivery Note)
`src/project/pdf.twig` builds the pdfmake document; options come from the export modal in `project_index.twig` (`GET[...]` flags). "Client Contact Name" and "Individual Items in Equipment List" are ticked by default.
- Additional Hires, Sales and Staff ledger entries render as group rows inside the equipment table (captured once into `ledgerRows`), followed by a recap line (`12 Items, 1 Additional Hire, ...`).
- Totals block: left = Additional Hires / Sales / Staff + "Other / Additional Total" (`FINANCIALS.extrasTotal`); right = Equipment, Adjustments, Equipment SubTotal, Insurance, Equipment Total (`FINANCIALS.equipmentSubTotal`), then SubTotal excl. VAT, VAT (hidden at 0%) and Grand Total. Quotes stop there; invoices/delivery notes add each payment received, Already Paid and Remaining to be Paid (`payments.total`, which is also the Swiss QR-bill amount).
- Header order: Project Date, Pick-up / Drop-off, then Coeff.

### Translations
The catalogue is translated for the Astro site (EN canonical; FR and DE, Italian prepared). AdamRMS stays English-only: translations are site content, edited through spreadsheets on the **Translations** page (`instances/configuration/translations.php`, tile in `instances_navigation.twig`).
- Three side tables, one per entity: `assetCategoriesGroupsTranslations`, `assetCategoriesTranslations`, `assetTypesTranslations` (migration `20261207100000`). They have no `instances_id` and no `_deleted` on purpose: scope comes from the parent. Ids always come from `translationParents()` (own rows, plus shared `instances_id IS NULL` rows when allowed; soft-deleted parents and categories under a deleted group left out; asset types have no soft delete). `UNIQUE(parent, language)`; `<t>_updated` is a TIMESTAMP that changes whenever a row's values change.
- Slugs are stored and frozen: proposed on first insert, changed later only when the sheet's value differs. `sourceHash` is the MD5 of the English parts (name, plus description for asset types), each trimmed with line endings normalised, joined with the unit separator `\x1f`; a different hash marks the translation stale. Empty cells never wipe stored data.
- Status (`translationStatus`): missing, stale, incomplete (a description is needed but empty) or ok. A description is needed only when the English one is not empty (`translationNeedsDescription`, used by the export's "untranslated" mode and the save warning). A stored name equal to the English one is a valid translation.
- Languages: env var `TRANSLATION_LANGUAGES`, read with `getenv()` (not the `Config` library), e.g. `fr:required,de:required,it:optional`; unset or empty gives `fr:required,de:required`. Both compose files pass it from the stack environment to the app. Only required languages trigger the save warning.
- Adding a language (e.g. Italian): add `it:optional` to `TRANSLATION_LANGUAGES` in the stack environment and redeploy (no migration or code change); export untranslated for `it`, translate, import all three entities; then the Astro side (`it.json`, static pages, hero/collection JSON, list emails, `PUBLIC_LOCALES` on stage); for production add `it` to `PUBLIC_LOCALES` and change to `it:required`.
- Rules without a database live in `src/common/libs/bCMS/`: `translationRules.php` (hash, status, needs-description rule, language parsing, slugs), `translationTags.php` (tag and range parsing), `assetDescription.php` (format validator, legacy converter, save check), `translationSheet.php`, `translationWorkbook.php` (.xlsx), `translationImport.php` (reader and planner), `translationCatalog.php`; `translationEntities.php` holds the entity definitions (data only); database access is in `translationStore.php`.
- Endpoints (`src/api/translations/`): `export.php`, `import.php`, `catalog.php` (read-only JSON of own plus shared entities with their translations, for the Astro build).
- Export: modes all, untranslated, asset tags, a category, a group. The page's group and category dropdowns list shared groups and categories for everyone (they only filter: the exported rows stay in the user's scope, own only unless "Include shared content" is ticked). Tags accept ranges (`X to Y`, `X..Y`, `X-Y`, `X - Y`, en or em dash) separated by spaces, commas, semicolons or newlines; stored tags match case-insensitively and trimmed. An export that selects nothing returns NOT-FOUND "Nothing to export". The workbook: hidden `meta` sheet (entity, format `1`, export time in B3, UTC ISO), protected sheet with only the translation cells editable (text format `@`; column and row resizing allowed), wrapped description columns.
- Import: `mode=preview` (writes nothing) or `mode=apply`, all-or-nothing in one transaction, capped at 2 MB and 2,000 rows, rejecting formula cells, 4-byte (emoji) and control characters, serialised by the MySQL lock `adamrms-translations-import`.
  - Stale file: a language whose stored row changed after the file's export time (meta B3) and would be updated is an error ("changed since this file was exported"), so an older file never overwrites newer work; identical values stay unchanged. Files without B3 (exported before this check) are not checked.
  - A name equal to English alone (no slug, no description) on a language with no stored row is an untouched pre-fill and is skipped, unless the page's "Accept names equal to English" box is ticked (`acceptEnglishNames=1`, off by default): then it is imported, so an untouched exported file creates English-named rows.
  - Re-importing identical values on a stale row stays "unchanged" and stale; a slug-only edit does not refresh `sourceHash` either.
  - The `TRANSLATIONS-IMPORT` audit entry holds `{"summary": counts, "slugChanges": [{id, language, old, new}]}`.
- Save warning: `editAssetType.php`, `newAssetType.php`, `categories/edit.php` and `categories/groups/edit.php` return `translationWarnings` (non-blocking, required languages only, empty for a parent outside the caller's scope). The two asset type endpoints refuse an English description over 2,000 characters (`\r\n` counted once; textareas have `maxlength="2000"`) and return format problems as `descriptionWarnings`, shown in the same toast and never blocking (legacy text fails the format until converted).
- Permissions (no new ones): `ASSETS:ASSET_TYPES:EDIT` for asset types, `ASSETS:ASSET_CATEGORIES:EDIT` for categories and groups, plus server permission `ASSETS:EDIT:ANY_ASSET_TYPE` for shared content (`instances_id IS NULL`, last writer wins). `catalog.php` needs `ASSETS:ASSET_CATEGORIES:VIEW`, which now also lists the `app-v1` token type.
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

### Audit Logging
```php
$bCMS->auditLog($actionType, $table, $data, $userid, $useridTo, $projectid, $targetid);
```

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
