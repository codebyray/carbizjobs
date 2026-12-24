# Car Business Jobs launch checklist

## Before release

1. Build a clean release from the current lockfiles with PHP 8.5 and the Node version in `.nvmrc`. In CI run `composer validate --strict`, `composer install`, `npm ci`, `npm run build` and `composer test`. The tests use a separate in-memory database and fake external delivery.
2. On the production release install dependencies with `composer install --no-dev --optimize-autoloader` and verify `composer check-platform-reqs --no-dev`. Include the built assets, exclude `public/hot` and point the web root at `public`.
3. Set `APP_ENV=production`, `APP_DEBUG=false`, a stable application key, the public HTTPS `APP_URL`, and `SESSION_SECURE_COOKIE=true`. For separate portals set `PORTAL_DOMAIN` to the bare public host. Configure TLS and DNS for the public, app and admin hosts. Keep those subdomains under trusted control.
4. Configure the database, cache, sessions, persistent queue and mail transport. Back up the database and uploads and confirm the recovery procedure. Run `php artisan migrate --force` and make uploaded logos and cover images accessible to the public host. On fresh databases use the reference and role seeders in the README and assign a verified administrator privately. Keep local demo accounts and sample jobs out of production.
5. Decide whether to enable paid upgrades. For a free-only launch leave Stripe credentials empty and live mode off. For paid upgrades follow the Stripe setup in the README. Production rejects test checkout. Confirm the webhook endpoint and verify successful, cancelled and refunded flows in staging with test credentials.
6. Review permissions, budgets and email rights for each provider. Check that enabled snapshot feeds have a recent successful import and verify attribution. Provider previews and imports can use credits. The sitemap and launch check only read stored data.
7. Cache configuration, routes and views for this environment. Run `php artisan jobs:launch-check`. The command returns a nonzero exit code for failed checks. It checks configuration and database state without making provider requests, sending mail, charging customers or modifying records.
8. Run `php artisan schedule:run` every minute and supervise Horizon. Restart Horizon on each release. Verify the schedule with `php artisan schedule:list`, inspect due alerts with `php artisan jobs:alerts --dry-run` and monitor failed jobs. Check portal email and reminder counts with `php artisan notifications:deliver --dry-run` and `php artisan notifications:remind --dry-run`. See [notification operations](notifications.md) for retry behavior.

## Platform monitoring

Use a standalone Redis connection and PHP 8.5 CLI with PCNTL and POSIX. Set `QUEUE_CONNECTION=redis` and use distinct Redis and Horizon prefixes if sharing Redis between installations. Keep the Redis retry interval (90 seconds by default) above the 60-second worker timeout. The production supervisor scales from one worker per queue to six workers total. Allow memory for both the workers and master.

Configure a process manager to keep one `php artisan horizon` master running per worker host in the application directory. Allow active jobs to finish during shutdown. Retire legacy `queue:work` and `queue:listen` processes. Run one scheduler for the deployment using a cron entry such as `* * * * * cd /path/to/carbizjobs && /usr/bin/php artisan schedule:run`. Replace the paths with the deployed project and PHP binary. Keep scheduler output in your process logs.

After deploying migrations and code, run `php artisan horizon:terminate` so the process manager starts fresh workers. Verify `php artisan horizon:status` and `php artisan horizon:supervisors`. Check **Analytics → Platform health** after the next scheduler tick and worker loop. Scheduler and worker signals become overdue after five minutes. Metrics snapshots run every five minutes and retain 24 hours of samples. Each scheduled task has its own grace period from the first scheduler tick. Weekly tasks can show **Waiting** until their first scheduled run.

Run `php artisan health:check` from a monitor independent of the Laravel scheduler. Alert on a nonzero exit or a missing result. The command is read-only and includes open moderation and payment reviews as well as runtime warnings. A stopped scheduler cannot deliver its own warning. Use a separate external availability check for the site.

- For a backlog, inspect worker logs and both queues before scaling or restarting workers. Check `php artisan queue:failed` and preview pending and failed email with `php artisan notifications:deliver --retry --dry-run` before retrying individual deliveries.
- For overdue imports, check the last successful sync and provider limits. Enabled snapshot feeds are overdue after 12 hours. Listings disappear from public results after 36 hours without a refresh.
- For Stripe exceptions, compare the timestamp with signed deliveries in Stripe and check the upgrade order before taking action. The dashboard only records the last processing error for a matching order. A successful retry can still leave that error visible for 24 hours.

## Public search

Use `$job->publicUrl()` for candidate links, shares and emails. Old numeric URLs and outdated title or location slugs redirect permanently to the current URL after checking visibility. A removed or expired listing returns 404. Only an explicit application or job details click should follow the outbound route.

| Example | Search behavior |
| --- | --- |
| `/jobs/automotive-technician-denver-co-123` | Visible direct openings have canonical URLs. Eligible listings with full descriptions include JobPosting JSON-LD. |
| `/jobs/partner/service-advisor-denver-co-123` | Readable link with attribution, noindex and no structured posting. |
| `/jobs/in/colorado`, `/jobs/in/colorado/denver` | Physical jobs in the state or city. Remote openings appear in the appropriate category and board searches. |
| `/jobs/department/sales` | The full board filtered to Sales. The clean department URL is canonical. Only active departments with discoverable direct openings are included in the sitemap. Extra filters, empty departments and partner-only results use noindex. |
| `/jobs/category/service-advisor`, `/jobs/category/service-advisor/colorado` | Active categories with visible direct openings. Empty collections return 404. |
| `/companies` | Directory of approved companies hiring now. Check combined searches, business types, sorting and the separate employer account route. The single-host directory uses `/hiring-companies`. |
| `/companies/summit-motor-group` | Approved employer profiles appear while a named opening is live. Check that confidential jobs are omitted from both the list and count. |
| `/jobs?q=technician` | Filter results use noindex with the base board as canonical. |

Route `/robots.txt`, `/sitemap.xml` and `/sitemaps/*.xml` through Laravel. Check for any web server rule that overrides the dynamic robots response. At more than 2,500 direct openings the sitemap automatically becomes an index. Eligible company profiles, browse links, the homepage and the job board are included. Demo jobs, imported jobs, private accounts and outbound URLs are excluded.

## Help Center

Run the Help Center migration and review the [starter guides and publishing workflow](../README.md#help-center). Verify the public site on mobile and desktop. Check the candidate and employer FAQ tabs, search, and links to job listings and employer pricing. Confirm draft articles are inaccessible on the public host and that the sitemap only contains published guides and populated categories.

## Release verification and recovery

- Confirm `/up`, `/robots.txt`, `/sitemap.xml`, the application login and admin access controls on their final hosts. Verify the live domain in Search Console and submit the public sitemap. Validate a genuine opening with the [Rich Results Test](https://search.google.com/test/rich-results) and review [Google's JobPosting guidance](https://developers.google.com/search/docs/appearance/structured-data/job-posting) and [sitemap guidance](https://developers.google.com/search/docs/crawling-indexing/sitemaps/build-sitemap).
- Check the desktop and mobile menus on a public job page. Follow a company as a candidate, check the dashboard and confirm a new public opening delivers once per enabled channel. Pause updates, unfollow and verify confidential listings never appear in employer updates.
- In the candidate tracker, verify a bookmark starts as Saved. Check that visiting the outbound link leaves the status unchanged. Mark it Applied, set a reminder, and test access as a different candidate. Back up the application key and tracker data before any rollback.
- Test a candidate bookmark, a filtered alert and unsubscribe confirmation, employer submission, admin publication and the final application destination. Check real mailbox delivery with an authorized test address. Confirm confidential data is absent from HTML and JSON-LD.
- Measure response time and database query count under representative traffic, including a ZIP radius search. Monitor application errors, scheduled runs, queue failures, provider freshness and webhook delivery. A successful configuration check alone cannot verify external services.
- If a release fails, restore the previous application build, its matching assets and environment configuration. Rebuild caches and restart workers. Assess database compatibility before any rollback. Preserve new listings, paid orders and webhook records. Back up notification preferences, inbox history, listing views and report records before rolling back Phase 11 migrations.
