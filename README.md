# Car Business Jobs

A U.S. automotive job board built with Laravel 13, Livewire 4, Flux, Tailwind CSS 4 and Fortify. The current foundation covers registration, email verification, account settings permission-based dashboard access and the job board data model.

## Local development

Use PHP 8.4.1 or newer in the 8.4 or 8.5 series, Composer 2, Node.js 22.12+ and npm. Enable PDO SQLite for the test suite. Install the matching PDO driver if using MySQL locally.

On a **fresh checkout**, run these commands.

```sh
composer setup
composer dev
```

Setup installs locked dependencies, copies the example environment if needed, generates an application key, migrates and seeds the database, and builds assets. The example environment uses SQLite and logs mail to storage/logs. For Herd, set APP_URL to the site’s exact HTTPS address. Use npm run dev for frontend changes when Herd serves PHP.

For an **existing installation**, preserve the application key and local environment. Use composer install, npm ci, php artisan migrate and npm run build. The bundled Predis client supports Redis sessions, queues and cache without a PHP extension.

## Access and permissions

Public registration accepts employer and candidate accounts. A verified email and dashboard access permission are required for /dashboard. Administrators are assigned privately. No admin account or default password is created.

The roles seeder gives employers permission to submit their own listings for review. Admins can moderate, publish and feature listings. Future listing policies must also check ownership. The jobs table belongs to the Laravel queue. Direct employment postings use job_listings.

To apply the default web role permissions to an existing database, run the following command after reviewing the seeder. It replaces the permissions on admin, employer and candidate roles while preserving their user assignments.

```sh
php artisan db:seed --class=RolesAndPermissionsSeeder
```

## Job board data

New installations seed the roles and job board reference tables during setup. Existing installations can apply just the job board changes without resetting role permissions.

```sh
php artisan migrate
php artisan db:seed --class=JobBoardSeeder
```

This seeder updates reference data by stable codes or slugs. Running it again preserves relationships and disabled categories. It creates no users, employers, listings or provider accounts. The direct and external job factories expect the reference data to be loaded.

### U.S. locations and categories

The CSVs in `database/seeders/data` are a standalone snapshot adapted from the cbjobs state and postal data. They cover the 50 states and D.C. Five-character ZIP keys retain leading zeros. The first city for a ZIP is its display name. Additional names are in `aliases`. The 30 ZIPs with missing coordinates have null latitude and longitude. Exclude them from distance calculations. Refresh the snapshot as postal data changes.

Each job category belongs to one automotive department. Both kinds of listing share those categories, employment types and locations. Pay fields store USD cents. A remote job with null `eligible_states` is open nationwide. A nonempty array limits eligibility to the given state codes.

### Listing rules

- A user can own multiple employers. Use the employer relationship to create direct listings and check ownership in every write action. The employer starts pending and listings start as drafts.
- Use `JobListing::visible()` for public queries, counts and outbound links. Publication defaults to 30 days and requires an active employer for public visibility. Use `publicCompanyName()` and `publicLogoPath()` for confidential listings.
- Use `ExternalJob::visible()` for partner results below direct listings. Sources default to disabled. External jobs need publication and expiry dates, and the importer must supply the same non-null deduplication key as a matching direct job for suppression. Each source has its own unique external IDs and import history.
- A free listing needs no order. Each upgrade has a single order and at most one promotion. `JobListing::promoted(PromotionType::Featured)` checks the listing, payment, refund, cancellation and promotion window. Keep the original publication date when applying a bump.
- Create clicks and bookmarks through the relevant job relationship. Each model checks for exactly one target when saved. Use a separate random visitor UUID for analytics. Never store an authentication session ID in this field.
- Use Eloquent saves for validation and publication defaults. Bulk imports bypass model events and must validate records and set dates before writing.

Phase 2 provides storage and queries. Posting screens, feeds, payment processing, click collection and alert delivery are separate features.

## Checks

```sh
composer validate --strict
npm run build
composer test
composer audit --locked
npm audit
```

Composer test runs Pint and the Pest suite. Feature tests migrate an in-memory SQLite database. GitHub Actions checks formatting and runs the application tests on PHP 8.4 and 8.5.
