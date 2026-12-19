# Car Business Jobs

A U.S. automotive job board built with Laravel 13, Livewire 4, Flux, Tailwind CSS 4 and Fortify. The current foundation covers registration, email verification, account settings and permission-based dashboard access.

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

The roles seeder gives employers permission to submit their own listings for review. Admins can moderate, publish and feature listings. Future listing policies must also check ownership. The jobs table belongs to the Laravel queue. Use job_listings for employment postings.

To apply the default web role permissions to an existing database, run the following command after reviewing the seeder. It replaces the permissions on admin, employer and candidate roles while preserving their user assignments.

```sh
php artisan db:seed --class=RolesAndPermissionsSeeder
```

## Checks

```sh
composer validate --strict
npm run build
composer test
composer audit --locked
npm audit
```

Composer test runs Pint and the Pest suite. Feature tests migrate an in-memory SQLite database. GitHub Actions checks formatting and runs the application tests on PHP 8.4 and 8.5.
