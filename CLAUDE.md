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
```

- Nothing runs them automatically: run them after changing the code they cover (`src/common/libs/bCMS/projectBoard.php`, `maintenanceBoard.php`)
- They cover the dashboard list rules only, not templates, database queries or JavaScript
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
