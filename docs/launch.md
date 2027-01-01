# Car Business Jobs launch checklist

## Read the launch report

Open **Administration → System → Launch readiness** on the admin host at `/launch`, or `/admin/launch` on one host. A verified administrator needs `admin.access`, `reports.view` and `settings.manage`. The report shows the current registration, posting, moderation and directory switches. Edit them through **Platform settings** to preserve confirmation and audit history.

Run `php artisan jobs:launch-check --json` as the release user on the target host. A zero exit and `ready: true` mean the automated prerequisites passed. A blocker returns exit code 1. Each check has a stable ID, status and suggested action on failure. Review items such as a paused sitemap or a board without direct openings allow a controlled preview. Manual checks and live service health remain separate. The report reads local configuration, files and database records. It does not contact Stripe or job providers, send email or publish content.

## Rehearse the build

Run `npm ci`, `npm run build` and `composer verify:release` from a development checkout with dependencies installed. CI runs this after its asset build. The command installs the production lockfile without development packages in a private temporary directory, seeds a fresh SQLite database, builds caches and boots the HTTP kernel separately for each synthetic request. It checks the public, app and admin routes and expects the fake domain, missing admin and in-memory mailer to block a real launch. The temporary release is removed on exit. This rehearsal is independent of the MySQL and Redis test suite and the operational restore drill.

## Policy sign-off

The public contact form is the default support channel. Set an optional public phone or email only after checking where requests will go. Read each draft through its dashboard link. Record who approved the exact wording and date in the release notes.

| Page | Decision before publication |
| --- | --- |
| Privacy | Verify the data inventory, providers, contact process and retention periods for support, billing, moderation and backups. Review [FTC guidance on retention](https://www.ftc.gov/business-guidance/resources/protecting-personal-information-guide-business) with the business owner. |
| Terms | Check company billing intervals, renewal terms, recruiting access and account appeals against the enabled features. |
| Posting guidelines | Confirm listing requirements, compensation disclosures, application safety and moderation coverage. |
| Refunds | Decide eligibility for failed placements, duplicate charges, unused time and subscription changes. Add approved request windows, exceptions and response expectations. |

After approval, update [the public copy](../config/information.php), set the corresponding `draft` to `false` and enter `effective_on` as a quoted YYYY-MM-DD date. Deploy and rebuild the caches. Each policy stays labeled as a draft, excluded from the sitemap and marked noindex until the effective date in UTC. Drafts can still be read at their public URLs. Keep private review notes outside these pages.

## Before release

Run the [billing and operational checks](operational-verification.md) from a development checkout. Record the release, date, results and any outstanding staging checks.

1. Use the [project tool versions](../README.md#local-development). Run the [lockfile validation and audits](../README.md#checks) before building in CI. Once they pass, run `composer install`, `composer check-platform-reqs`, `npm ci`, `npm run build` and `composer test`. Install Chromium with `npx --no-install playwright install --with-deps --only-shell chromium` and run `php vendor/bin/pest --configuration=phpunit.browser.xml` against the built assets. Feature tests use the [dedicated MySQL and Redis test services](../README.md#checks). Browser tests use in-memory SQLite. Both isolate mail delivery.
2. On the production release install dependencies with `composer install --no-dev --optimize-autoloader` and verify `composer check-platform-reqs --no-dev`. Include the built assets, exclude `public/hot` and point the web root at `public`.
3. Start with the [production environment template](production.env.example) in the server's secret store. Replace example domains and supply credentials privately. Never copy a development configuration cache to the server. Set `APP_ENV=production`, `APP_DEBUG=false`, a stable application key, the public HTTPS `APP_URL`, and `SESSION_SECURE_COOKIE=true`. For separate portals set `PORTAL_DOMAIN` to the bare public host. Configure TLS and DNS for the public, app and admin hosts. Keep those subdomains under trusted control.
4. Configure the database, cache, sessions, persistent queue and mail transport. Back up the database and uploads and confirm the recovery procedure. Run `php artisan migrate --force` and make uploaded logos and cover images accessible to the public host. On fresh databases use the reference and role seeders in the README and assign a verified administrator privately. Keep local demo accounts and sample jobs out of production.
5. Decide whether to enable paid upgrades. For a free-only launch leave Stripe credentials empty and live mode off. For paid upgrades follow the Stripe setup in the README. Production rejects test checkout. Confirm the webhook endpoint and verify successful, cancelled and refunded flows in staging with test credentials.
6. Review permissions, budgets and email rights for each provider. Check that enabled snapshot feeds have a recent successful import and verify attribution. Provider previews and imports can use credits. The sitemap and launch check only read stored data.
7. Cache configuration, routes and views for this environment. Run `php artisan jobs:launch-check`. The command returns a nonzero exit code for failed checks. It checks configuration and database state without making provider requests, sending mail, charging customers or modifying records.
8. Run `php artisan schedule:run` every minute and supervise Horizon. Restart Horizon on each release. Verify the schedule with `php artisan schedule:list`, inspect due alerts with `php artisan jobs:alerts --dry-run` and monitor failed jobs. Check portal email and reminder counts with `php artisan notifications:deliver --dry-run`, `php artisan listings:maintain --dry-run`, `php artisan notifications:remind --dry-run`, `php artisan hires:remind --dry-run` and `php artisan onboarding:remind --dry-run`. See [notification operations](notifications.md) for retry behavior.

## Cutover and rollback

Keep the new release off public traffic during these steps. Point its web root at `public`. Use persistent shared uploads under `storage/app` and writable, release-specific `bootstrap/cache` and compiled views. Stage configuration before running the commands. Check that web, scheduler and queue processes use the same application key, database and queue names. Keep an encrypted copy of the key separately from the backup.

```sh
composer install --no-dev --no-interaction --prefer-dist --optimize-autoloader
composer check-platform-reqs --no-dev
php artisan migrate:status
php artisan migrate --force
php artisan storage:link
php artisan config:cache
php artisan route:cache
php artisan view:cache
php artisan jobs:launch-check
```

On a blank database, use `php artisan migrate --force --seed` in place of the migration status and migration commands. The seeders install permissions, taxonomy, locations and starter guides. Repeating the roles seeder on an existing site resets role permissions. Establish and verify the first administrator privately before the launch check. Never run local setup, regenerate an existing key or import demo users on production.

Once approved, switch traffic to the verified release. Reload the web runtime, restart workers through the process manager and confirm the scheduler runs from the active release. Check `/up`, login redirects and a real application flow. Keep the last working release, assets and configuration available until the observation period ends.

If critical requests fail, private information appears publicly, or billing or delivery duplicates occur, stop the affected flow immediately. Restrict access at the edge if necessary. Record timestamps and affected references. Pause writes before reverting to the previous compatible build, rebuild its caches and restart workers. If schema compatibility is uncertain, keep traffic paused and use the [restore and reconciliation procedure](operational-verification.md#staging-acceptance). Protect writes received since the backup. Re-run both checks and verify the affected flow before reopening.

## Soft launch

| Stage | Actions and exit criteria |
| --- | --- |
| Private preview | Restrict all three hosts to reviewers using the hosting access controls. Set `PUBLIC_INDEXING_ENABLED=false`, disable scheduled paid imports, use sandbox credentials only in staging and verify the support mailbox. Confirm rollback access. |
| Employer pilot | Choose participating dealerships and shops. Keep company and listing review staffed. Verify company approval, one genuine listing, an external application link, Quick Apply where enabled and the employer receipt. Keep new subscriptions and upgrades off until paid flows are approved. |
| Candidate pilot | Test search by ZIP, alerts, account verification, saved jobs, application withdrawal, profile visibility and a support request. Check worker and email status after the first scheduler ticks. Registration switches affect everyone who can reach the site. Use host access rules for a restricted pilot. |
| Public opening | Approve the four policies, confirm available listings and review all launch warnings. Open the intended registration and posting controls. Set `PUBLIC_INDEXING_ENABLED=true`, rebuild configuration caches, clear stale CDN pages, check robots and the sitemap, then submit the sitemap. |
| First hour and next day | Assign an operator to check application errors, uptime, failed jobs, queue lag, mail delivery, partner freshness, moderation backlog, search results and signed payment events. Recheck after the next scheduled import and digest. Record the outcome and decision to expand or pause. |

On staging, indexing defaults to off. When paused, web pages send a noindex header, robots disallows crawling, job pages omit JobPosting data and sitemap routes return 404. Search directives provide no access control. They cannot revoke access to previously downloaded or indexed content.

## Platform monitoring

Enable PhpRedis (`ext-redis`) for both web and CLI PHP and set `REDIS_CLIENT=phpredis` before caching configuration. Use a standalone Redis connection and PHP 8.5 CLI with PCNTL and POSIX. Set `QUEUE_CONNECTION=redis` and use distinct Redis and Horizon prefixes if sharing Redis between installations. Keep the Redis retry interval (90 seconds by default) above the 60-second worker timeout. The production supervisor scales from one worker per queue to six workers total. Allow memory for both the workers and master.

Adapt the [Supervisor example](horizon.conf.example) to your host and PHP binary. Configure a process manager to keep one `php artisan horizon` master running per worker host in the application directory. Allow active jobs to finish during shutdown. Retire legacy `queue:work` and `queue:listen` processes. Run one scheduler for the deployment using a cron entry such as `* * * * * cd /path/to/carbizjobs && /usr/bin/php artisan schedule:run`. Replace the paths with the deployed project and PHP binary. Keep scheduler output in your process logs.

After deploying migrations and code, run `php artisan horizon:terminate` so the process manager starts fresh workers. Verify `php artisan horizon:status` and `php artisan horizon:supervisors`. Check **Analytics → Platform health** after the next scheduler tick and worker loop. Scheduler and worker signals become overdue after five minutes. Metrics snapshots run every five minutes and retain 24 hours of samples. Each scheduled task has its own grace period from the first scheduler tick. Weekly tasks can show **Waiting** until their first scheduled run.

Run `php artisan health:check` from a monitor independent of the Laravel scheduler. Alert on a nonzero exit or a missing result. The command is read-only and includes open moderation and payment reviews as well as runtime warnings. A stopped scheduler cannot deliver its own warning. Use a separate external availability check for the site.

- For a backlog, inspect worker logs and both queues before scaling or restarting workers. Check `php artisan queue:failed` and preview pending and failed email with `php artisan notifications:deliver --retry --dry-run` before retrying individual deliveries.
- For overdue imports, check the last successful sync and provider limits. Enabled snapshot feeds are overdue after 12 hours. Listings disappear from public results after 36 hours without a refresh.
- For Stripe exceptions, compare the timestamp with signed deliveries and subscription reconciliation logs. Check the affected order or subscription and follow the [recovery steps](operational-verification.md#recover-a-missed-payment-update). A successful retry can still leave the last error visible for 24 hours.

## Public search

The readiness check samples up to 25 newest discoverable direct openings without recording views. In staging, check a local and remote job against [Google's JobPosting guidance](https://developers.google.com/search/docs/appearance/structured-data/job-posting). Compare the canonical URL, title, hiring organization, displayed description, publication and expiry dates, location restrictions and pay with the visible job. Confirm expired and partner listings have no JobPosting markup. Automated checks cannot establish search eligibility or guarantee indexing.

Use `$job->publicUrl()` for candidate links, shares and emails. Old numeric URLs and outdated title or location slugs redirect permanently to the current URL after checking visibility. A removed or expired listing returns 404. Only an explicit application or job details click should follow the outbound route.

| Example | Search behavior |
| --- | --- |
| `/jobs/automotive-technician-denver-co-123` | Visible direct openings have canonical URLs. Eligible listings with full descriptions include JobPosting JSON-LD. |
| `/jobs/partner/service-advisor-denver-co-123` | Readable link with attribution, noindex and no structured posting. |
| `/jobs/in/colorado`, `/jobs/in/colorado/denver` | Physical jobs in the state or city. Remote openings appear in the appropriate category and board searches. |
| `/jobs/department/sales` | The full board filtered to Sales. The clean department URL is canonical. Only active departments with discoverable direct openings are included in the sitemap. Extra filters, empty departments and partner-only results use noindex. |
| `/jobs/category/service-advisor` | Full interactive board with direct and imported jobs. Active categories remain usable when empty. Only unfiltered pages with discoverable direct openings qualify for indexing and the sitemap. Valid `/jobs?category=...` and `/?category=...` links redirect permanently, keeping additional filters. |
| `/jobs/department/service/in/colorado/denver` | State and city department pages require three local direct jobs and at least two employers or titles to qualify for indexing. |
| `/jobs/category/service-advisor/in/colorado`, `/jobs/category/service-advisor/in/colorado/denver` | State and city category pages require two local direct jobs and at least two employers or titles for indexing. Check that the old `/jobs/category/service-advisor/colorado` redirects once with HTTP 301 to the populated state page and preserves campaign parameters. |
| `/jobs/in/colorado/denver?page=2` | Verify the canonical and Open Graph URLs include the page number. Campaign variants should use noindex and the clean canonical. Empty regions and out-of-range pages return 404. |
| `/companies` | Directory of approved companies hiring now. Check combined searches, business types, sorting and the separate employer account route. The single-host directory uses `/hiring-companies`. |
| `/companies/summit-motor-group` | Approved employer profiles appear while a named opening is live. Check that confidential jobs are omitted from both the list and count. |
| `/jobs?q=technician` | Filter results use noindex with the base board as canonical. |

Route `/robots.txt`, `/sitemap.xml` and `/sitemaps/*.xml` through Laravel. Check for any web server rule that overrides the dynamic robots response. At more than 2,500 direct openings the sitemap automatically becomes an index. Eligible company profiles, browse links, the homepage and the job board are included. Demo jobs, imported jobs, private accounts and outbound URLs are excluded.

## Help Center

Run the Help Center migration and review the [starter guides and publishing workflow](../README.md#help-center). Verify the public site on mobile and desktop. Check the candidate and employer FAQ tabs, search, and links to job listings and employer pricing. Confirm draft articles are inaccessible on the public host and that the sitemap only contains published guides and populated categories.

## Security and privacy

Complete the [security and privacy review](security-and-privacy.md). Confirm that private storage is outside the web root, the scheduler runs reset-token cleanup, and production rate limits use the correct client IP and shared cache. Review retention decisions and the draft privacy policy before publication.

## Release verification and recovery

- Confirm `/up`, `/robots.txt`, `/sitemap.xml`, the application login and admin access controls on their final hosts. Verify the live domain in Search Console and submit the public sitemap. Validate a genuine opening with the [Rich Results Test](https://search.google.com/test/rich-results) and review [Google's JobPosting guidance](https://developers.google.com/search/docs/appearance/structured-data/job-posting) and [sitemap guidance](https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap).
- Check the desktop and mobile menus on a public job page. Follow a company as a candidate, check the dashboard and confirm a new public opening delivers once per enabled channel. Pause updates, unfollow and verify confidential listings never appear in employer updates.
- In the candidate tracker, verify a bookmark starts as Saved. Check that visiting the outbound link leaves the status unchanged. Mark it Applied, set a reminder, and test access as a different candidate. Back up the application key and tracker data before any rollback.
- Test a candidate bookmark, a filtered alert and unsubscribe confirmation, employer submission, admin publication and the final application destination. Check real mailbox delivery with an authorized test address. Confirm confidential data is absent from HTML and JSON-LD.
- Run the [job board benchmark](performance.md) and check response times and query counts under representative staging traffic, including a ZIP radius search. Monitor application errors, scheduled runs, queue failures, provider freshness and webhook delivery. A successful configuration check alone cannot verify external services.
- Record the release identifier, operator, backup reference, UTC deployment time, preflight outcome, health check, smoke test evidence and rollback decision in the release log. Exclude credentials, customer content and secret URLs.
