# Car Business Jobs

A U.S. automotive job board built with Laravel 13, Livewire 4, Flux, Tailwind CSS 4 and Fortify. The public board lists featured jobs first, then other direct listings and separately attributed partner listings. Accounts include email verification, settings and permission-based dashboards.

## Local development

Use the latest PHP 8.5 patch, Composer 2, Node.js 22.12+ and npm. Enable PDO SQLite for the test suite. Install the matching PDO driver if using MySQL locally.

With **Laravel Herd**, run the following from this project directory to select PHP 8.5 for this site and check the active version.

```sh
herd isolate 8.5
herd php -v
herd composer --version
```

If your shell uses a different PHP version, prefix the PHP and Composer commands below with `herd`, for example `herd php artisan migrate` and `herd composer test`. When Herd serves the site, use `npm run dev` for frontend changes.

On a **fresh checkout**, run these commands.

```sh
composer setup
composer dev
```

Setup installs locked dependencies, copies the example environment if needed, generates an application key, migrates and seeds the database, and builds assets. The example environment uses SQLite and logs mail to storage/logs. For Herd, set APP_URL to the site’s exact HTTPS address.

For an **existing installation**, preserve the application key and local environment. Use composer install, npm ci, php artisan migrate and npm run build. The bundled Predis client supports Redis sessions, queues and cache without a PHP extension.

## Production runtime

Use PHP 8.5 for PHP-FPM, Composer, queue workers and scheduled tasks. Install the PDO driver for the production database. Run `composer check-platform-reqs --no-dev` after installing dependencies. Reload PHP-FPM and restart long-running workers when changing PHP versions.

## Access and permissions

Public registration accepts employer and candidate accounts. A verified email and dashboard access permission are required for /dashboard. Administrators are assigned privately. No admin account or default password is created.

The roles seeder gives employers permission to submit their own listings for review. Admin permissions cover moderation, publication and featuring. Employer actions check both permissions and ownership. The jobs table belongs to the Laravel queue. Direct employment postings use job_listings.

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

## Free employer posting

Run `php artisan storage:link` once on each local installation to serve uploaded company logos. Verified employers manage their own profiles at `/companies` on the app host. Start at `/jobs/create` to add a company and continue straight to the job editor. New companies and changes to a company name or logo require approval. Jobs for a company awaiting approval are hidden from the public board.

- Select a category, employment type and workplace. On-site and hybrid jobs use a U.S. ZIP code. Remote jobs can be nationwide or limited to specific states. Pay is entered in dollars and stored in cents.
- Provide a public application or job details URL. The confidential option hides the name and logo on the board. Review the text and destination link for identifying details.
- Save and preview a draft. The preview opens the destination without recording a click. Submit for review at no charge. The 30-day term starts on publication.
- Use `/dashboard` to filter by status, see outbound clicks, withdraw a pending job, or close a published job. Editing a rejected, expired or closed job returns it to draft. Resubmit it for review.

## Admin moderation

Run `php artisan migrate` to add the moderation history table. Sign in with a verified administrator account. The admin dashboard opens at the root of the admin subdomain, or at `/admin` for a single-host installation. The queue shows the oldest five pending companies and jobs. Use Companies and Review jobs to search all records by status. Private drafts and partner jobs stay out of the queue.

1. Open a pending company. Confirm its identity and contact details. Approve it or request changes with a reason. The employer can revise the rejected profile and resubmit from Companies.
2. Review each job separately. Inspect the actual destination and the candidate preview. Preview clicks do not affect analytics. Only an active company can have a job published. The destination and taxonomy are checked again at publication.
3. Publish the job for 30 days or request changes. Closing a published job requires a reason. Employers see feedback in their portal and can edit and resubmit. Suspending a company blocks edits and hides its jobs immediately. Reinstatement restores only jobs with time left.
4. Each decision records the reviewer, time, status change and feedback. If the underlying submission changes before a decision, the reviewer must check the refreshed details. Reviewers cannot decide their own submissions.

Access requires `admin.access` and `employers.view`. Company decisions require `employers.update`. Job review requires `jobs.view` and `jobs.moderate`. Publication additionally requires `jobs.publish`. No email is sent by moderation. Payments, provider feeds and alerts are planned for later phases.

## Public board and local preview

The homepage uses checkbox menus with draft selections. Apply commits the choices and Cancel discards them. Find jobs opens the full `/jobs` sidebar with the same search. The old `/jobs/department/{slug}` links redirect to this board. Multiple choices within a group match any selected value. Different groups narrow the results together. Counts include featured, direct and eligible partner jobs once, and exclude the options selected within the group being counted.

Search terms match across job titles, summaries, descriptions, cities, state codes, categories and public employer names. Use the pay filter to find jobs with numeric pay or a minimum starting rate in the selected unit. Hourly and annual amounts are kept separate. URLs preserve search and filter choices, for example `/jobs?department=service,technicians&states=CA,CO`.

ZIP codes and unambiguous cities use a 25-mile radius by default. Distance is straight-line between ZIP coordinates, using the mean ZIP position for a city. Nearest sorts by distance within each listing section before pagination. Jobs with a matching city and no ZIP follow the measured results. Choose Exact for the entered ZIP or city. Add a state to disambiguate cities. State searches include eligible remote jobs. The board rechecks visibility before recording a click and redirecting to the employer or provider.

After seeding reference data and roles, opt in to sample data locally with these commands.

```sh
php artisan users:demo
php artisan jobs:demo
```

Open `storage/app/private/demo-logins.txt` for three verified accounts with generated passwords. Keep this file private. The preview employer owns 13 direct jobs including five featured and one highlighted. Four fictional partner jobs follow them. Sample application links are disabled. Running `jobs:demo` again refreshes the listings.

Remove the examples in this order. Stop after the first command to retain the test accounts.

```sh
php artisan jobs:demo --remove
php artisan users:demo --remove
```

### Optional subdomains

With Herd, serve the project over HTTPS on all three hosts. Use the following local environment values.

```dotenv
APP_URL=https://carbizjobs.test
PORTAL_DOMAIN=carbizjobs.test
SESSION_SECURE_COOKIE=true
```

The main host serves the board. The app subdomain serves sign-in, registration, settings and candidate and employer dashboards. The admin subdomain requires a verified account with the admin.access permission. All three use one session cookie scoped to the parent domain. Enable this only when all subdomains are trusted. Omit PORTAL_DOMAIN for single-host development. Clear Laravel’s config and route caches after changing hosts.

## Checks

```sh
composer validate --strict
npm run build
composer test
composer audit --locked
npm audit
```

Composer test runs Pint and the Pest suite. Feature tests migrate an in-memory SQLite database. GitHub Actions checks formatting and runs the application tests on PHP 8.5.
