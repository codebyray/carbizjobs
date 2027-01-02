# Car Business Jobs

A U.S. automotive job board built with Laravel 13, Livewire 4, Flux, Tailwind CSS 4 and Fortify. The public board lists featured jobs first, then other direct listings and separately attributed partner listings. Accounts include email verification, settings and permission-based dashboards.

See the [development roadmap](docs/roadmap.md) for the current phase and upcoming work.

## Local development

Use PHP 8.5 with PhpRedis (`ext-redis`), PCNTL and POSIX, Composer 2.11.3 or later in the 2.x series, Redis, Node.js 24.x (see `.nvmrc`) and npm 11.19.1 or later. Enable PDO MySQL and PDO SQLite for tests.

With **Laravel Herd**, run the following from this project directory to select PHP 8.5 for this site and check the active version.

```sh
herd isolate 8.5
herd php -v
herd php --ri redis
herd composer --version
```

If your shell uses a different PHP version, prefix the PHP and Composer commands below with `herd`, for example `herd php artisan migrate` and `herd composer test`. When Herd serves the site, use `npm run dev` for frontend changes.

### Background work in Warp

Start Redis and your local mail catcher. In a separate Warp tab in the project, run the following command.

```sh
herd composer workers
```

This starts Horizon, the Laravel scheduler and Reverb in the foreground using the Herd PHP binary. Leave the tab open during development. Ctrl+C stops all three. Restart after changes to PHP code, dependencies or configuration. If your shell already selects PHP 8.5, `composer workers` works too. The full `composer dev` command includes these processes, so use just one of these commands. See [live updates](docs/notifications.md#live-portal-updates) for socket settings and troubleshooting.

Horizon reserves a worker for the default queue (account email, support email, push and live updates) and one for job alerts. **Analytics → Platform health → Horizon** opens the queue dashboard on the admin host at `/horizon` or at `/admin/horizon` in single-host mode. The dashboard and API require a verified, active administrator with reporting and settings permissions. Staff two-factor rules apply locally too. Use `php artisan horizon:status`, `php artisan horizon:supervisors` and `php artisan health:check` to check the processes. The scheduler starts work at the next minute boundary. Horizon metrics refresh every five minutes.

The scheduler processes pending mail and runs normal application maintenance. Local automatic imports from The Jobs API are disabled by default. Manual sync and preview can spend credits.

On a **fresh checkout**, run these commands.

```sh
cp .env.example .env
# Set your local database, Redis and site settings before setup.
composer setup
composer dev
```

Setup installs locked dependencies, copies the example environment if needed, generates an application key, migrates and seeds the database, and builds assets. The example uses MySQL and Redis. Create the database and replace the example credentials first. For a lightweight database setup, use SQLite with a local database file and remove DB_DATABASE. Keep QUEUE_CONNECTION=redis for Horizon. For Herd, set APP_URL to the site’s exact HTTPS address. The project version files select Node 24 and PHP 8.5.

For an **existing installation**, preserve the application key and local environment. Use composer install, npm ci, php artisan migrate and npm run build. Ensure the Redis extension is enabled for both web and CLI PHP. Set `REDIS_CLIENT=phpredis`, clear cached configuration and restart the background processes after switching clients.

### Dependency security

Use `composer install` and `npm ci` for normal setup and deployment. Both use the reviewed lockfiles. The [Composer cooldown](https://getcomposer.org/doc/06-config.md#cooldown) and [npm minimum release age](https://docs.npmjs.com/cli/v11/using-npm/config/#min-release-age) give new releases seven days before selection.

- npm saves exact direct versions, enforces engine requirements and skips install scripts. Explicit commands such as `npm run build` still work. To change a direct dependency, install the specific version you reviewed.
- Composer blocks releases flagged by security advisories, malware reports or abandonment. Only the Pest plugin is enabled. Laravel's project scripts still run during a normal install.
- Prefer targeted updates such as `composer update vendor/package`. A full update can downgrade recent packages or fail while the only safe versions are still in cooldown.
- For an urgent security patch, verify the release first. Limit any exception to that update with `composer update vendor/package --no-cooldown` or `npm install package-name@x.y.z --min-release-age-exclude=package-name`. Review the lockfile diff and run the [checks](#checks) before merging.

## Installable portal

Sign in as a verified candidate or employer on the app host and choose **Account menu → Install app**. Accept the browser prompt or follow the device instructions. Open **CarBizJobs** from your home screen or desktop to reach your dashboard. A signed-out launch requires login.

On screens below 64rem, use the bottom bar for **Home**, **Shortcuts** and **Messages**. Candidates also get **Saved** and **Applied**. Employers get **Applicants** and **Pipeline**. The menu at the top still opens the full sidebar. Members with both roles see hiring tabs on shared screens and job search tabs on candidate pages. Open **Shortcuts** to reach the other workspace.

On devices that support [installed app shortcuts](https://developer.mozilla.org/en-US/docs/Web/Progressive_web_apps/Manifest/Reference/shortcuts), the app icon offers **Applications**, **Messages** and **Interviews**. Applications opens the applicant inbox for hiring accounts and submitted applications for candidates. Each launch checks the current account and permissions. Unavailable actions return to the dashboard.

- Set `PORTAL_DOMAIN` to the public hostname and serve its `app.` subdomain over trusted HTTPS. Use [the local dashboard](https://app.carbizjobs.test/dashboard) with Herd. Single-host mode disables installation to keep the worker isolated from public and administrator pages.
- Run `npm run build` and deploy the Laravel routes, `resources/js/portal-worker.js` and `public/images/portal-*.png`. The app host serves `/manifest.webmanifest` and `/portal-worker.js` through Laravel without session cookies. Keep both URLs available to guests so the browser can update the app.
- After the worker activates, turn off networking and reload the dashboard. The offline page should offer **Try again** and **Dashboard**. Reconnect and retry. The worker never writes to Cache Storage or queues form submissions.
- Device instructions are available from [Apple for iPhone](https://support.apple.com/guide/iphone/open-as-web-app-iphea86e5236/ios), [Apple for Mac](https://support.apple.com/en-us/104996) and [Google for Android](https://support.google.com/chrome/answer/9658361?co=GENIE.Platform%3DAndroid&hl=en).

### Connection status and app updates

The candidate and employer portals show **You’re offline** when the browser loses its connection. Keep the page open to retain unsent form values. The portal blocks offline form submissions and never stores them for later delivery. After reconnecting, wait for the inbox confirmation and submit again. Closing or reloading a page can discard edits.

**Updates interrupted** means the portal couldn’t refresh your inbox. Choose **Retry** or wait for the next automatic check. A WebSocket interruption alone switches to [automatic refresh](docs/notifications.md#live-portal-updates).

When **App update available** appears, save your work and choose **Reload now**. **Later** postpones the prompt for an hour in this tab. Use **Account menu → Check for updates** to bring it back early. Applying a release only reloads the tab that requested it. The app checks for updates on registration and periodically while visible. The worker includes the Vite manifest hash, so deploy built assets and application code together.

#### Cross-device checks

Run `composer test:browser` for Chromium coverage. To repeat the portal checks on Playwright WebKit, build the frontend and run the following commands.

```sh
npx --no-install playwright install webkit
herd php vendor/bin/pest --configuration=phpunit.browser.xml --browser safari tests/Browser/PortalAppTest.php tests/Browser/PortalNavigationTest.php
```

The automated checks use phone, tablet and desktop viewports. Before release, repeat these steps with test accounts on an iPhone or iPad, an Android phone and a desktop browser on a trusted HTTPS staging host.

1. Install and launch the app. Check the candidate and employer shortcuts, rotate the device and open and close the shortcut sheet. Check keyboard focus, safe areas and dark mode.
2. Type a draft, turn on airplane mode and try to submit. Reconnect, confirm the draft is still there, then submit once. Check the generic offline screen separately with no unsaved work.
3. Leave a draft open in a second tab. Deploy changed assets, postpone the update, then check manually and reload the first tab. Confirm the second tab keeps its draft.
4. Enable push on one device. Send a test, open the inbox, then remove that device from another signed-in browser. Confirm the removed device receives no further alerts. Sign out and confirm account pages require login.

### Push notifications

Verified candidates and employers can use **Notifications → Preferences → Set up this device** to select inbox topics, enable browser notifications and send a test. Each browser requires explicit permission. See [Web Push setup and device management](docs/notifications.md#browser-push) for environment keys, queue requirements and troubleshooting.

## Portal announcements

Run `php artisan migrate` and `npm run build` when deploying. Under **Admin → System → Announcements**, staff with `settings.manage` can create, preview, filter, edit, unpublish or delete announcements. New messages start unpublished. Choose **All employers and candidates**, **Employers only** or **Candidates only**. Members with both portal roles see both sets. Staff-only accounts and public visitors do not receive announcements.

Select **Publish now or at the scheduled start** to go live. Optional start and end times use UTC. Visibility is checked on each page load, including at the start time and excluding the end time. No scheduler, email or device push is involved. To pause an announcement, edit its visibility and save as unpublished.

The dashboard previews the highest-priority unread update. Urgent messages come first, then warnings, then information and good news, newest first within each group. The bullhorn next to the notification bell tracks announcements separately. Each icon is outlined when caught up and solid with a blue count when there are unread items. Select it to open the announcement drawer, switch between Unread and All, or mark individual or all announcements read. The full page is under **Account → Announcements**. Administrators with settings access can use the bullhorn to manage announcements. Marking an update read removes it from that member’s dashboard. Current messages remain available under **All**.

The admin list counts members who have marked each announcement read. Editing the title, message, priority or audience clears those marks. Schedule and visibility changes preserve them. Deleting an announcement also deletes its read receipts. Staff changes are recorded in **System → Audit log → Announcements**.

## Search and launch

Open **Administration → System → Launch readiness** on the admin host or use `php artisan jobs:launch-check` for the same read-only production checks. Add `--json` for automation. Local hosts, demo accounts and draft policies intentionally block a public launch. The separate `php artisan health:check` covers running services.

After building the frontend, run `composer verify:release` to rehearse an isolated production install, migrations, caches and HTTP requests. See the [launch checklist](docs/launch.md) for the [production environment template](docs/production.env.example), policy approvals, phased rollout, monitoring and rollback.

## Production runtime

Use PHP 8.5 for PHP-FPM, Composer, queue workers and scheduled tasks. Install the PDO driver for the production database. Run `composer check-platform-reqs --no-dev` after installing dependencies. Reload PHP-FPM and restart long-running workers when changing PHP versions.

## Early access and invitations

After running `php artisan migrate`, open **Admin → System → Platform settings → Registration & access**. Candidate and employer registration remain open by default. Configure the roles independently.

- Leave registration enabled and require an invitation to open that role’s waitlist at `/early-access` on the public site. Existing accounts can still sign in.
- Disable registration to pause new accounts, invitations and waitlist submissions for a role. Existing links keep their original expiration time.
- Clear the invitation requirement to resume open signup. Pending entries stay available for review. Signing up closes any outstanding requests for that email.

Use **Admin → Users & access → Early access** with `users.view` and `users.update` to approve or decline requests, issue invitations, resend email or revoke access. Platform settings require `settings.manage`. Admin actions appear in the audit log. Declines and duplicate requests send no email.

Email invitations are single-use and bound to the recipient’s email and role. Approval and resend links last seven days. Reissuing invalidates the previous link. Run the normal queue worker (`composer workers` locally) for delivery. Direct invitations and group links can last 1–30 days. Copy a group link immediately and share it privately. Anyone with the link can register for its role up to the chosen limit of 1–100 accounts. Only account creation counts toward the limit. Email verification and employer approval still apply.

## Employer prospects

Run `php artisan migrate`, rebuild assets and restart workers. Go to **Admin → Users & access → Employer prospects** at `/prospects`. The migration grants `prospects.manage` to the admin role. Delegate this permission only to staff who should see the entire directory and all private notes.

- Add a company and work email, or start from a pending employer request in Early access. Email comparison uses lowercase addresses. Each address can appear once, is fixed after creation and must be new to the platform. Saving a prospect sends nothing.
- Record calls, meetings, emails, social messages and private notes. Logged contact moves a new prospect to Contacted. Notes alone leave the last contact date and stage unchanged. Search by business, contact, location or source and filter by stage, staff member and follow-up date.
- A prospect starts assigned to its creator. Schedule a date in UTC, reassign to eligible staff or clear the date to finish a follow-up. The hourly reminder task uses existing inbox and email preferences. Closing a prospect clears the reminder. Reopening does not restore the date.
- Inviting requires both `users.view` and `users.update`. Confirm a seven-day email-bound employer invitation or approve a pending employer waitlist request. Use Early access to manage issued links, including revocation. Closing a prospect does not revoke a link. The optional Founding Employer invitation also requires `employers.view` and `subscriptions.manage` and an open program. Eligibility, review and the enrollment cap still apply.
- A successful employer signup with the same email marks the prospect Registered and clears reminders, including for direct signups. This records registration before email verification or company approval. A candidate signup does not count. Staff with the appropriate company and subscription permissions can review the new owner’s companies and founding status.

## EmailOctopus newsletter

Set `EMAILOCTOPUS_API_KEY` and `EMAILOCTOPUS_LIST_ID` (the list UUID) in the server environment. Reload cached configuration if applicable and restart queue workers after changes. Use a dedicated test list for development. Once configured, **local submissions reach the configured list**. Without credentials, local and dev show a preview and other environments hide signup.

The footer sends a rate-limited request from the web server. Candidate and employer registration, including invitation and social signups, offer an unchecked opt-in. Successful registration queues an encrypted job for that address and list, with retries independent of account creation. Use `composer workers` during development.

Both paths use the [EmailOctopus v2 contact creation endpoint](https://emailoctopus.com/api-documentation/v2). Only the email address is sent. Existing contacts keep their preferences. Configure [double opt-in](https://help.emailoctopus.com/article/36-how-to-edit-double-opt-in) on the list to require email confirmation. Tests replace the credentials and simulate the provider.

## Marketing campaigns and attribution

Run `php artisan migrate` and rebuild assets. Open **Admin → Analytics → Campaigns** at `/analytics/campaigns` on the admin host. Reporting requires `reports.view`. Creating, renaming, pausing and resuming campaigns and generating links also require `settings.manage`. These changes appear in the administrator audit log.

1. Give the campaign an internal name and a permanent public tag such as `spring-hiring`. Renaming leaves links intact.
2. Choose a landing page and supply a source and medium such as `linkedin` and `social`. Optional content and term tags distinguish placements or keywords. Keep personal information out of all tags.
3. Copy the generated link for each placement. Only exact matches for active campaigns count as campaign visits. Pausing stops new campaign visits while preserving existing attribution and working destination URLs.
4. Compare 7, 30 or 90 UTC dates with the preceding period. The overview includes untagged traffic. Select a campaign to compare its links. Reporting begins when tracking is deployed. Earlier periods may have partial or no coverage.

Each session counts once per link or source per UTC day. Internal navigation keeps the current source. A signup uses the most recent eligible non-direct visit in the session for up to 30 days, falling back to direct if that is the only entry. An email-bound waitlist request carries its eligible source across devices within the same window. Group invitations do not transfer attribution. Member referrals have separate eligibility and reward rules.

Results follow the visit date. Signup rate is registrations divided by visits. First actions count employers publishing a non-sample job and candidates submitting Quick Apply at least once after signup, through report time. These figures can change as accounts take action or are deleted. They do not measure hires or revenue. Referrer categories depend on what browsers send. Known social and search hosts are grouped by service, other external sites under `other / referral`, and missing referrers under direct.

## Growth analytics

Run `php artisan migrate` and rebuild assets before deploying the report. Open **Admin → Analytics → Growth** at `/analytics/growth` with `reports.view`. Choose 7, 30 or 90 UTC days, including today, to compare with the preceding period.

- Acquisition channels use the Campaigns visit date and attribution window. Signup rate divides attributed registrations by tracked visits. First posts and Quick Apply count each account once. Later conversions can change a previous period. A dash means there is no denominator or no record.
- Member referrals count eligible registrations by role, rewards by award date and credit uses by order date. Referrals and acquisition channels can overlap. Do not add them together.
- New direct jobs use the first publication timestamp, excluding renewals. New imports count stored external records on creation. Neither includes samples. Regional supply shows currently visible local jobs, including deduplicated stored imports. Demand includes city and state searches with at least ten combined searches per state. Search limits and filters also influence result counts.
- Cost data requires `subscriptions.manage` in addition to report access. To edit it, staff also need `settings.manage`. Open **Campaigns → a campaign → Daily campaign spend**. Record one USD total per campaign and UTC date across all links. Replacing or removing an entry is audited. Zero means a known free day. Missing spend stays unknown.
- Costs divide the recorded total by employer signups or posting employers attributed to visits on those campaign dates. Spend with no visits still counts. Untagged visits, unrecorded dates and overhead are excluded. These estimates depend on complete entries. No advertising accounts are connected.
- The weekly administrator digest includes acquisition and referral comparisons alongside job growth and search gaps. Both weeks use conversions known through the selected Sunday. Current permissions determine whether spend and cost per signup appear. Delivery uses the existing digest schedule and notification preferences.

## Referral program

Run `php artisan migrate`, rebuild assets and restart workers. Verified candidates and employer owners can open **Account → Referrals** at `/referrals` on the app host. Create one stable link per candidate or approved company. The owner sees counts only. Candidates earn no credits.

- Public `/refer/{code}` links preselect the same role. A visit counts once per role in the current session for up to seven days. The first eligible link wins. Prefetches and recognized crawlers are excluded. Counts measure attributed sessions, not unique people.
- Registration and invitation restrictions still apply. A new email waitlist request keeps its link through approval and email invitation redemption on another device. A group invitation never carries a single referrer's attribution. Registration offers an opt-out and clears referral state after success.
- An employer signup can earn the referring company one credit on the new owner's first non-sample publication, including automatic publication for approved companies. Both owners must be active and verified and both businesses approved. Matching mailboxes, business phones or business name and ZIP combinations can disqualify a referral. A blocked or capped referral cannot earn again from a renewal or another company.
- Under **Platform settings → Referral program**, choose Highlighted, Featured or Bump, a monthly cap per referring company and a validity period. Defaults are one Highlighted credit, five rewards per UTC calendar month and 30 days to redeem. Terms apply at publication. Pausing affects new referrals. Existing registrations can still qualify and previous awards retain their terms.
- **Plan and usage** lists available referral credits separately. From a live job, choose **Promote this job → Use referral credit**. The earliest expiring matching credit is offered. Each redemption creates one zero-dollar order and shares the normal placement safeguards. Neither monthly allowances nor subscription revenue include referral spending.
- **Admin → Users & access → Referrals** requires `reports.view`. Filter registrations by role and outcome, including blocked, capped, available, expired and redeemed credits. Company names require `employers.view`. The report omits recipient identities and share codes.

## Founding employer program

The program starts open with 50 places. **Admin → System → Platform settings → Founding employers** controls applications and the company limit. Pausing applications hides the public offer and leaves administrative enrollment available. The limit cannot fall below current membership.

- Approved company owners apply from **Companies**. Applications are independent of registration invitations and do not reserve a place. Administrators with `subscriptions.manage` and `employers.view` review them or enroll a company directly from **Billing → Founding employers**. A decline or revocation requires an internal audit reason.
- Enrollment requires an approved company, an active verified employer, an available paid plan named Pro and no open checkout, subscription or current complimentary grant. Benefits start at enrollment and end exactly 90 days later in UTC. Normal monthly Pro credit limits and existing usage apply. No Stripe checkout or automatic renewal occurs.
- After expiry, the company keeps its badge and place. The badge appears in the public company directory, on company profiles and on named direct listings. Confidential jobs and partner listings never show the badge. Revocation frees the place and ends only the still-current founding grant. A revoked company cannot enroll a second time.
- Staff can configure founding application notifications. Owners receive updates through their company decision preferences. The regular notice queue handles delivery.

## Access and permissions

Public registration accepts employer and candidate accounts. A verified email and dashboard access permission are required for /dashboard. Administrators are assigned privately. No admin account or default password is created.

The roles seeder gives employers permission to submit their own listings for review. Admin permissions cover moderation, publication and featuring. Employer actions check both permissions and ownership. The jobs table belongs to the Laravel queue. Direct employment postings use job_listings.

To apply the default web role permissions to an existing database, run the following command after reviewing the seeder. It replaces the permissions on admin, employer and candidate roles while preserving their user assignments.

```sh
php artisan db:seed --class=RolesAndPermissionsSeeder
```

## Security and privacy checks

Review [access, file handling and retention](docs/security-and-privacy.md) before launch and when adding new routes or uploads. Run the [lockfile audits and test suites](#checks) after dependency changes.

## User management

Run `php artisan migrate` before serving the updated login and admin routes. Rebuild the configuration cache on deployments that use it. Existing users start active. Successful web logins, including registration sign-in and remembered logins, record the latest UTC timestamp. Older logins cannot be reconstructed. Suspended and banned accounts remain visible to staff and are excluded from authentication.

- Verified staff with `admin.access` and `users.view` can open **Users** at `/users` on the admin host or `/admin/users` in single-host mode. Search by name, email or numeric ID and filter by role, status or verification. The summary links show site-wide counts.
- Company and submitted job links require the same permissions as their review pages. Candidate activity is limited to counts with `candidates.view`. Tracked job counts also require `applications.view`. Application notes, search terms and alert contents stay private.
- Staff also need `users.update` for email actions and recent support history. Confirm the account address before sending. Laravel sends the usual verification or password reset email directly to the stored address. Requests are limited to ten per minute per staff member and one per minute per recipient and link type. The password broker also enforces its own cooldown.
- The audit table retains the actor and subject identifiers, action, outcome and timestamps. It stores no email bodies, credentials or reset tokens. Sent means the mail transport accepted the request. The profile shows the five latest requests.

### Account moderation

The migration grants `users.moderate` to the existing admin role. Account actions are available on **Users → User details**. The password reset button appears beside the status for active accounts with a permitted staff member. Confirmations identify the recipient. Results appear as dismissible top-right toasts. Review, report and provider actions also require confirmation.

- Staff with `admin.access`, `users.view` and `users.moderate` can suspend, ban, reinstate and add private notes. Nobody can change their own status. Changing a staff account requires another active, verified admin with `roles.manage`.
- Enter a reason for each status change. Verified users receive the reason in their inbox and by email. Unverified addresses receive no account status messages. Use **Add note** for staff-only information. The audit history stores encrypted comments, the actor, the transition and any suspension deadline. Never include credentials or reset links.
- Suspensions last 1, 3, 7 (default), 14 or 30 days, or until manually lifted. Bans require manual reinstatement. The scheduler checks for expired suspensions every minute. Keep the scheduler and queue worker running for automatic reinstatement and status email delivery. Monitor **Suspension expiry** under platform health.
- Restrictions invalidate prior sessions, remember tokens and password reset links. Job alerts pause without changing preferences. Public employer listings disappear while access is restricted. Listing and paid promotion expiration dates continue to run. Only eligible jobs return after reinstatement.

### Roles and permissions

Open **Administration → Roles & permissions** at `/roles` on the admin host or `/admin/roles` in single-host mode. Choose Account support, Job reviewer or Analyst as a starting point, or create a custom staff role. The templates are suggestions and create no database records until saved. No additional migration or seed step is needed after account moderation.

- Verified staff need `admin.access` and `roles.manage` for the directory. Creating, editing or deleting a custom role also requires `permissions.manage`. The built-in admin, candidate and employer roles are protected. Only code-defined staff permissions can be selected. Every staff role includes the admin dashboard. Permission changes apply to existing members on their next request.
- **Users → User details → Manage roles** also requires `users.view`. It shows current effective permissions, including any direct grants. Staff roles are additive. The editor preserves candidate and employer identities and existing direct permissions. New grants require an active, verified account. Only a full administrator with permission management can grant or remove the admin role.
- Managers cannot edit their own assignments or a role they hold, grant access they lack, remove an account’s last role or delete an assigned role. Changing a user’s staff assignments ends their sessions and invalidates outstanding password reset links. The user must sign in again.
- Each write requires a reason and a confirmation in the UI. Changes and reasons are recorded in the encrypted audit comment. The role directory shows recent role changes, and each account’s access page shows its recent assignments.

### Administrator audit log

Run `php artisan migrate` and build the assets. The migration grants `audit.view` to the existing admin role and imports saved company and job decisions and closed reports with their original review times. Existing support, moderation and access events remain in place. Administrator feed actions, provider settings, visibility and revenue changes are recorded going forward. Scheduled feed imports remain in import history.

- Open **Administration → Audit log** at `/audit-log` on the admin host or `/admin/audit-log` in single-host mode. Search actions, names, job titles and numeric IDs. Filter by administrator or system, area, action, outcome and inclusive UTC dates. Select a row to inspect an event without leaving the filtered list. Direct event links still work. **Audit history** on a user profile filters by affected account.
- Verified staff with `admin.access` and `audit.view` see timestamps, administrator names, actions, outcomes and affected record IDs. Record names, links, reasons and field changes require the relevant workflow permissions. Email search requires `users.view`. Private notes require `users.view` and `users.moderate`. Revenue amounts require feed access plus `subscriptions.manage`.
- Encrypted comments and before-and-after values are excluded from search. Only selected settings and import counts are logged. Credentials, password reset links, raw provider responses and reporter text are excluded. Account names and job titles are resolved from current records, with identifiers retained after deletion. The log has no edit or delete controls.
- The log covers administrative decisions and support outcomes, including failed mail and manual import attempts, plus automatic suspension expiry. Viewing pages, rejected authorization checks and invalid form submissions do not create events.

### Account security and sessions

Staff can [connect a sign-in provider](docs/social-accounts.md#administrator-social-authentication) once enabled under **System → Social sign-in → Administrators and staff**. Staff policies start paused and always require a verified account, a local password and CarBizJobs two-factor authentication.

Administrators can manage [social sign-in policies](docs/social-accounts.md#administrator-controls) in **System → Social sign-in** and compare [adoption by role and provider](docs/social-accounts.md#adoption-analytics) in **Analytics → Social sign-in**.

Candidates and employers can [register and sign in with Google, LinkedIn or Facebook](docs/social-accounts.md) when enabled. Existing members can link a provider under **Account security → Connected accounts**. Social signup requires email verification and allows an optional backup password. Members who lose access to a provider can choose **Recover by email** on the sign-in page.

Run `php artisan migrate` and rebuild the assets. The migration grants `users.security` to the existing admin role. Keep the scheduler and notification worker running. No session driver change is needed.

- **Users → Sign-in history** shows the last 90 days of successful sign-ins, remembered sign-ins, failed passwords and failed second factors. Unknown accounts have no stored identifier. **Users → User details → Security & sessions** shows the account’s active sessions. These screens require `admin.access`, `users.view` and `users.security`. Grant this permission only to staff who need access to IP addresses.
- Admin actions require a confirmation and a private audit reason. Only another full admin with `roles.manage` can change a staff account. Requiring 2FA is opt-in per verified staff member. Policy changes sign out all devices. A required account must complete enrollment or a two-factor challenge for admin access. Making 2FA optional preserves existing enrollment.
- **Settings → Security → Review sessions and sign-ins** requires recent password confirmation and lets a user revoke another session. Revoking one session clears the shared remember token. Other active sessions stay open. Changing the password ends all other sessions. A forgotten-password reset or admin sign-out ends every session.
- An independent record ID in the Laravel session links each device to a database record. Revocations apply on the next authenticated request. Existing sessions appear on first use. There is no historical backfill. Devices show the first observed IP, stored encrypted, and a coarse browser and operating system label. The registry stores no passwords, raw user agents, session cookies or 2FA codes. Activity timestamps refresh at most once a minute. Daily cleanup marks idle sessions expired and deletes records older than 90 days except active sessions.
- Verified active users receive inbox and queued email alerts for admin security actions, unfamiliar browser and operating system combinations after the first recorded sign-in, and five failed attempts within 15 minutes. Repeat failure alerts have a one-hour cooldown. Device labels cannot distinguish two computers using the same browser and operating system. Security alerts are required.

## Help Center

The public Help Center is at `/help`. Run `php artisan migrate`, build the assets and run `php artisan db:seed --class=HelpCenterSeeder` to install four topics and fourteen guides on an existing site. Fresh installs include these guides through DatabaseSeeder. Re-running the help seeder preserves edits and archived articles.

- **Administration → Help articles** on the admin host requires a verified staff account with `admin.access` and `help.manage`. The migration adds the permission to the built-in admin role. Delegate it only to trusted editors. Category and article edits appear in the audit log.
- Create a category before adding articles. Set the display order, write a short answer and use Markdown for the guide. Drafts have a private preview. Publishing makes the content public immediately. Moving an existing article to Draft or Archived removes it from public view, including search, FAQs, related guides and the sitemap. There is one saved version per article.
- The audience filter includes Everyone for both candidates and employers. Mark an article as an FAQ to show its short answer on the relevant tab. Audience affects filtering only. Never put private account information in public guides.
- Slugs are fixed on creation. Renaming a guide or changing its category keeps shared links working. Public URLs use `/help/topics/{slug}` and `/help/articles/{slug}`. Filtered searches are excluded from indexing. Popular articles are ordered by recorded views, with titles breaking ties. Opening a guide counts once per browser session.
- Readers can rate a published article with Yes or No. The latest choice replaces the previous vote per article and signed-in account or guest session. The admin article directory shows both totals. Feedback stays with the article across edits.

## Support tickets

- Guests can start at `/help/contact`. The team receives the request only after the guest confirms their email. Links expire in 30 minutes. Confirming a link invalidates earlier links and grants access to that ticket in the current session for two hours. Use the original link to request a fresh one. The scheduler removes unconfirmed requests and their files after 24 hours on its hourly cleanup.
- Verified users can create and track requests at `/support` on the app host. The staff queue is at `/support` on the admin host, or `/admin/support` in single-host mode. The migration grants `support.manage` to the existing admin role. Staff also need `admin.access` and must meet the site's staff sign-in requirements.
- Public staff replies pause the response clock. Requester replies reopen resolved requests. Closed requests require staff to reopen them. Internal notes and their files stay in the staff conversation and send no requester notification. Response targets in `config/support.php` use elapsed hours, including weekends.
- Run the scheduler and queue worker for inbox and email delivery. Guest access emails use the default queue. Account and staff updates use the existing notification preferences and delivery process. Preserve the application key for encrypted message bodies, guest details and file metadata.
- Store uploads on the private local disk under `storage/app/private/support`. Keep this directory persistent and shared across web instances. Downloads and previews check access to both the ticket and message. Allow up to five files of 20 MB each per message. Set PHP and web server request limits above 100 MB to allow multipart overhead. File type, extension and size checks are in place. Malware scanning is not included.

### Feedback and feature requests

Open **Feedback** from the public footer or portal header. The public site also has a side tab on wide screens. General feedback and suggestions create low-priority support tickets. Bugs create normal-priority technical tickets. Each submission can include up to five private PNG, JPEG or WebP screenshots of 5 MB each. Guest submissions enter the queue after email confirmation. Signed-in members can track replies in **My support requests**.

In **Support → Feedback & ideas** on the admin host, filter by type or status and open a ticket to assign it, reply, view attachments or add an internal note. Staff with `support.manage` can link a suggestion to an existing feature request or create a separate entry. Start with a clean title and summary, review for private details and explicitly select public visibility to publish. The original tickets, attachments, notes and requester identities stay private. Multiple tickets can share one entry and vote count. Unlinking a ticket leaves the board entry intact. Publishing or changing the stage does not close the support conversation.

Anyone can browse `/feature-requests` on the public site, search by keyword and sort by newest or most votes. Active members with verified email can vote once per request. **Released** and **Not planned** close voting. Members can still remove an existing vote while the entry is public. Hiding an entry keeps its votes and links. Board changes and ticket links appear in the administrator audit log.

### Support administration

Open **Support queue** on the admin host. Search by ticket number, subject, member name or exact member email. Filter by priority, assignee, category or status and sort by deadline, priority, age or activity. Select up to one page of tickets to change assignment or priority together. If any selected ticket changed after the page loaded, the whole batch is rejected.

- **Saved replies** contains four editable starters. Support staff can create, edit, archive and restore shared drafts. Use `[first_name]` and `[ticket_number]` to personalize text. Inserting a reply appends to the public draft and never sends it automatically. Keep customer-specific information out of this shared library.
- **Related records** links one user, company and direct listing per ticket. Linking does not change the requester or grant conversation access. Staff must have the same permissions needed to open each record in administration. Draft listings are excluded.
- **Reports** requires both `support.manage` and `reports.view`. The 7, 30 and 90 day windows include today in UTC. Counts and average first reply time use tickets verified in that period. Only answered requests contribute to the average. Workload shows all outstanding requests regardless of the date range.
- Images and PDFs open in a private preview dialog with a download option. Other supported attachments are download-only. Browsers without PDF support can download the original.

### Support automations

The scheduler runs `support:automate` every 15 minutes. Run `php artisan support:automate --dry-run` for ticket counts without sending notices or changing records. Check **Support queue → Automations** with `support.manage` and `settings.manage` for the active rules and the same preview. Platform health monitors the scheduled task.

- Requesters receive one reminder after 3 days waiting. A new public staff reply restarts the wait. Existing waiting requests receive a full interval from the migration date.
- Automatic closure is off by default. When enabled, the default is 14 days of waiting for a requester. If reminders are enabled, allow at least 24 hours after the reminder check before closure. No staff reply deadline can close a ticket.
- Overdue tickets alert the assigned agent once per deadline or assignment, falling back to eligible support staff for unassigned requests and unavailable agents. Portal notices respect channel preferences. The audit log records scheduled actions and rule edits. Keep the default queue worker running for guest links and portal mail.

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
- Use `ExternalJob::visible()` for partner results below direct listings. Sources default to disabled. Imported jobs require publication and expiry dates. Matching uses company, title and location. Active direct listings take priority over partner copies. Each source has its own unique external IDs and import history.
- A free listing needs no order. Each upgrade has a single order and at most one promotion. `JobListing::promoted(PromotionType::Featured)` checks the listing, payment, refund, cancellation and promotion window. Keep the original publication date when applying a bump.
- Create clicks and bookmarks through the relevant job relationship. Each model checks for exactly one target when saved. Use a separate random visitor UUID for analytics. Never store an authentication session ID in this field.
- Use Eloquent saves for validation and publication defaults. Bulk imports bypass model events and must validate records and set dates before writing.

## Guided onboarding

Candidates and employers can open a short **Welcome tour** on the dashboard while setup is incomplete. **Hide guide** dismisses the dashboard checklist across devices and stops setup reminders. **Show setup guide** restores it and leaves notification preferences unchanged. Saved work stays intact.

The candidate checklist uses five saved items on **Professional profile**. Choose a name and handle, add a headline and introduction, list skills or specialties and describe a target role or dream job. Each link jumps to the relevant field. Candidates can finish privately. Sharing, search visibility, a photo and a resume are optional.

Only new registrations enter the reminder schedule. See [Getting started reminders](docs/notifications.md#getting-started-reminders) for timing, preferences and the dry run.

### Employer onboarding

The employer dashboard tracks progress from setting up a company through drafting, submitting and publishing the first free job. The guide resumes from saved company and listing records. It uses owned companies only, gives priority to a submission already in review and otherwise opens the most recently edited draft or rejected listing. Accepted hiring team members without their own company can start setup through Post a job. Search and status filters keep the guide out of the results.

The company and draft listing checklists use the existing quality checks. Each suggestion links to the relevant editor step. Only the company name is required. Choose **Show all fields** to leave the walkthrough without clearing the form. Back and Next keep edits in the current tab. Save the company or draft on the final screen before leaving. Validation errors reopen the full form. The preview still requires an explicit submission. The configured free listing term starts at publication.

The first publication ends onboarding, including for confidential listings. The first publication timestamp survives closure, editing, renewal and soft deletion. For existing listings, the migration uses the earliest recorded approval or publication date available.

## Free employer posting

The free **Job templates** library at `/job-templates` on the app host is private to each verified employer with posting access. Start from a blank template, customize an automotive starter, or select **Save as template** on an eligible listing preview. **Use template** fills the new job form without creating a database draft. Check the title, category, employment type, summary, description, benefits, automotive details, pay basis and confidentiality setting. Select a company and enter the location, pay range and application details for each opening. Saving or deleting a template leaves existing jobs unchanged.

Starter copy and optional benefit suggestions live in `config/job-templates.php`, keyed by job category slug. Starters require an active category, department and Full Time employment type. Benefits are only added when selected. Regular posting, review and publication rules still apply.

Share `/employers` on the public host to explain free posting and link to employer registration. Signed-in employers with posting access can start a listing directly. The hiring tour at `/employers#hiring-tools` uses fictional profiles and activity for a single technician opening. Candidate search follows the directory switch. The team section links to `/pricing` and shows the lowest visible paid monthly rate when subscription sales are enabled. `/employers#pricing` compares standard and paid placements with a sample job. Prices come from the same configuration as checkout. Previewing an option records no job activity and creates no order.

Run `php artisan storage:link` once on each local installation to serve uploaded company logos. Verified employers manage their own profiles at `/companies` on the app host. Start at `/jobs/create` to add a company and continue straight to the job editor. New companies and changes to a company name, website, logo or cover photo require approval. Jobs for a company awaiting approval are hidden from the public board.

- Select a category, employment type and workplace. On-site and hybrid jobs use a U.S. ZIP code. Remote jobs can be nationwide or limited to specific states. Pay is entered in dollars and stored in cents.
- Provide a public application or job details URL. The confidential option hides the name and logo on the board. Review the text and destination link for identifying details.
- Save and preview a draft. The preview opens the destination without recording a click. Submit for review at no charge. The 30-day term starts on publication.
- Use `/dashboard` to filter by status, see outbound clicks, withdraw a pending job, or close a published job. Editing a rejected, expired or closed job returns it to draft. Resubmit it for review.

### Automotive job details

Expand **Automotive details** in the job or template editor. All fields are optional. Separate ASE certifications, manufacturer certifications, vehicle brands and specialties with commas. List each credential once, as required or preferred. Both types are searchable by keyword. The required certification filter checks only requirements. Enter zero years for roles open to beginners. Choose a shift and weekend expectations, enter guaranteed weekly hours and use **Pay** to add a flat rate or another compensation basis. Use whole dollars for annual tool and uniform allowances and a one-time sign-on bonus. Select yes or no for paid training, certification reimbursement and relocation assistance. A blank answer stays off the listing.

Details appear in previews, public listings and the job description in structured data. Templates can save the pay basis, allowances and incentives. Each opening still needs its own wage range. Location drafts get independent copies. Existing listings keep their original details. Newly seeded demo technician roles include examples.

The CSV download includes a technician example. Use the [automotive fields and values](docs/employer-feeds.md#automotive-fields) for CSV and employer feeds. CSV uses pipes within lists. Older files work unchanged.

### Post one role in several cities

For an on-site or hybrid job, enter the first ZIP code under **Location**, then choose **Add another location**. Use one ZIP per city and state, up to 10 locations for the same company. This also works when starting from a template. To expand an existing posting, choose **Add locations** on its employer preview.

Each city gets a separate private draft with the same job details, pay and application method. Check local pay and application links before submitting individual drafts or a batch. An unknown ZIP, repeated city or conflicting open listing with the same title at that company stops the entire batch. Adding locations leaves existing publication dates, applications and paid upgrades in place.

Switch between listings under **Job locations**. Each listing has its own review, public URL, search results, applications, analytics and promotions. Editing or closing one leaves the others unchanged. Switching a listing to remote removes it from the group. Use eligible states for remote jobs.

### Phase 28.4 — Employer-managed job feeds

Run `php artisan migrate` and rebuild the frontend. Employers can connect an approved company to one XML or JSON snapshot under **Job feeds** on the app host. Staff review the feed URL and application domain under **Job board → Employer feeds** on the admin host. After approval, the scheduler queues a refresh every six hours. Keep the default queue worker running. See [Employer job feed setup](docs/employer-feeds.md) for the contract, history, notifications and publication rules.

### Phase 28.5 — Listing automation and maintenance

Open **Listing health** at `/jobs/health` on the app host. Filter by company, title, city, state, status or maintenance issue. The four totals use the current company, search and CSV import. Click a total to narrow the list. **Manage this import** opens only the jobs created by that CSV batch.

Choose an action first, then select eligible listings on the current page (up to 20). Review the company, position and location in the confirmation dialog. You can submit drafts, withdraw submissions, close live listings, renew expired openings, confirm you’re still hiring, manage automatic renewal or request a link check. The server rechecks permissions and listing versions before applying the batch. If a listing changed, refresh and review the selection again.

Auto-renewal starts off. Enable it from a live job’s preview or the health dashboard. It requests a new free term when the current one expires. Review settings still apply. Paid upgrades do not renew. Closing, withdrawing or rejecting the job turns off automation. Feed-managed positions stay under source control.

Run `php artisan migrate`, rebuild the frontend and restart workers on deployment. The existing scheduler runs `listings:maintain` hourly with link checks on the default queue. Use `php artisan listings:maintain --dry-run` to count due work without sending requests, changing listings or notifying users. See [maintenance timing and alerts](docs/notifications.md#listing-health).

### Import jobs from CSV

On the app host, verified employers with job viewing and creation access can open `/jobs/import`. Download the sample, replace both examples, choose one of your companies and upload a UTF-8, comma-delimited CSV up to 2 MB and 100 jobs. Use double quotes for cells with line breaks or commas. The header is row 1 and a multiline cell counts as part of one record.

- Keep the five required headers `title`, `category`, `employment_type`, `workplace` and `link_type`. Use active category and employment type names or slugs. See the CSV guide for accepted values.
- For `onsite` or `hybrid`, supply a five-digit `zip_code` as text to preserve leading zeros. For `remote`, leave ZIP blank and optionally supply `eligible_states` such as `CA|AZ`.
- Use `apply` or `details` with a public `apply_url`. For `quick_apply`, omit the URL and optionally supply up to three `application_questions` separated by a pipe.
- Optional columns include `summary`, `description`, `benefits`, `is_confidential` (yes/no), `pay_notes`, `minimum`, `maximum` and `pay_basis`. Amounts are in dollars without currency symbols. Include a pay basis whenever an amount is present.

Download the skipped-row report before confirming. The importer checks each valid row against earlier rows and the selected company’s drafts, submissions in review, rejected jobs and live listings. It matches normalized title and city/state or remote eligibility. Confirming creates only ready drafts in one transaction. Correct skipped rows and upload them again. Use import history to review and submit jobs individually.

The source file is not retained. The cache holds an owner-specific preview for 20 minutes or until confirmation. Use a shared cache across application servers. The importer checks the company, posting access, reference data and duplicates again before writing. History retains counts and links to surviving listings. No submission, publication, promotion or billing runs during import.

## Public company profiles

Run `php artisan migrate` to add profile fields and assign each existing company a unique public URL. The internal slug stays unchanged. Public links such as `/companies/summit-motor-group` stay stable through name changes. Duplicate names receive a numeric suffix.

Employers use **Companies → Edit profile** to add a logo, cover image, website, description, workplace culture and benefits (one per line). The ZIP lookup supplies the city and state. The profile omits the contact phone, street address, ZIP code and account information. Keep private details out of the text and uploaded images. The default banner uses the board’s automotive photo.

By default an approved company with an active owner needs at least one live direct job displaying its name for the page to be public. Without one, the link returns 404 until the next opening unless the owner opts into a permanent page. Confidential, expired, withdrawn, draft and partner jobs never appear. Changes to branding or the website temporarily hide the profile and listings during review. Text edits take effect immediately for an approved company. Existing listing and upgrade terms keep running.

For local demos, `php artisan jobs:demo --profiles-only` fills empty business types on sample employers and missing Summit Motor Group profile fields without refreshing jobs. Demo-only profiles are excluded from indexing and the sitemap.

### Enhanced career pages

In **Companies & teams → Companies → Career page**, select **Keep this page public between openings** to keep the same company link available to visitors when hiring pauses. The company and owner must both remain active. Candidates can [follow the employer](#following-employers) from the page to hear about new jobs. With no public openings the page stays out of the hiring directory and sitemap, and asks search engines not to index it.

- Add career advancement information and up to 20 named work locations. Enter a US ZIP code to look up the city and state. The ZIP stays private. The name, city, state and any workplace details you add appear publicly. Listings still control their own locations. The filter groups live openings by city and state, with remote jobs shown separately.
- **Edit profile** manages the logo, cover, company story, culture, benefits and primary city. Use **Preview saved page** to review saved content privately.
- **Career page gallery and video** is enabled for Pro and Premium by default. Administrators can change this under **Billing → Subscription plans**. When plan enforcement is off, all companies can use the feature.
- Add up to six workplace photos with descriptions. Each JPG, PNG or WebP must be 320 × 200 through 4096 × 4096 pixels and at most 4 MB. Photos are resized to at most 1600 pixels on the long edge, re-encoded as JPEG and served from private storage. Paste a public YouTube or Vimeo URL for a click-to-load introduction.
- Adding a new photo or changing to a new video sends the company back for approval. Staff can inspect the photos and video link under **Company review**. A plan downgrade hides saved media until access returns. Owners can remove it at any time while the company is editable.

Deploy with `php artisan migrate` and `npm run build`. Keep the local disk's `career-photos/` directory persistent and shared across web nodes. Allow enough request space for up to six 4 MB files plus form data, or upload photos in smaller batches.

### Automotive workplace profiles

Open **Companies & teams → Companies → Career page → Automotive workplace**. All plans include a main workplace profile. Expand **Workplace details for this location** under any of the 20 optional work locations to describe a specific shop. Each site has its own fields. A branch never inherits the main workplace’s details.

- Add service bay and technician counts, shop climate, equipment, tools, training, certification assistance, uniforms and amenities. Use the two optional notes for equipment and training specifics. Leave out personal contact details and street addresses.
- On plans with career page media, use **Photo location** on new or existing photos. Choose **Main workplace**, a named site or **Company gallery only**. Tagged photos appear in both the gallery and the matching workplace card. Renaming a location keeps its tags. Removing it returns the photos to the general gallery. The six-photo total and new upload review still apply.
- Leave unknown counts blank. Enter zero only when the count is zero. Clear fields and uncheck options to remove details. Save and choose **Preview saved page** to check the result.
- Public career pages and [employer comparisons](#employer-comparison) show employer-provided facts under the existing career page visibility rules. Workplace details do not affect verification or the benefits of individual job listings. Admins can inspect them in company review.

Deploy with `php artisan migrate` and `npm run build`. Existing companies start with no workplace details.

### Embeddable job listings

Approved company owners on any plan can open **Companies & teams → Companies → Embed jobs** or use **Embed jobs** on their career page. Embedding starts disabled. Preview a list or cards, choose an accent color, filter by department and show 3, 6 or 10 jobs per page. Select **Enable embedding**, then **Copy embed code** and paste it into a custom HTML block on the company website. The host site must permit iframes from the public Car Business Jobs domain.

- Each snippet stores its display choices in the iframe URL. A company can use different layouts or departments on different pages. Replace a snippet to change its design. Adjust its 620px height in the host HTML if needed.
- Each load fetches current public, nonconfidential company openings, newest first. Job details and applications open on Car Business Jobs in a new tab. Pagination stays inside the frame. Changes to inventory and branding appear on the next load.
- Without public jobs, the widget shows a generic message unless the owner keeps the career page public between openings. A suspended company or owner, a pending company review or a revoked ID also returns a generic message without company information.
- Anyone with a working code can embed the public listings. **Disable embedding** revokes all installed copies for the company. Enabling it again generates a new ID. Existing embeds must be replaced.
- The public frame sets no session cookie and runs no scripts. It sends no hosting page URL. Opening a listing uses `via=widget` and the existing counting rules. Look for **Embedded job listings** under employer analytics traffic sources and **widget / referral** for guest marketing visits. Widget loads alone do not count as listing views. Saves and outbound clicks from the job page carry the source. Quick Apply considers the last 30 widget visits in the current session for seven days, for the same job publication. Verified job alert receipts take priority.
- Deploy with `php artisan migrate` and `npm run build`. Use the production public HTTPS domain when generating production snippets. Make sure the reverse proxy allows cross-site framing only on the public `/embed/jobs/{uuid}` endpoint. Preserve same-origin protections on the editor, private preview and other pages.

### General applications and talent communities

Run `php artisan migrate` and `npm run build`. Intake starts off on every plan. Owners can turn on **Accept general applications** under **Companies & teams → Companies → Career page**. Enable **Keep this page public between openings** as well to accept interest while no positions are advertised. Turning intake off pauses new submissions. Existing applications stay available for review.

- Verified candidates choose **General application** on the public career page, then share their name, email, preferred department, positions, location, introduction and an optional resume with the company owner. Each candidate can have one open general application per company. Quick Apply, job alerts, profile visibility, messaging permissions and job-specific hiring records stay independent.
- **Join the talent community** is a separate, unchecked choice. It authorizes consideration and contact for future roles at that company. Without it, the owner may respond only about the current application. Community membership has no automatic expiration.
- Owners use **Recruiting → General applications** to filter by company, department, review status or community membership. They can mark an application reviewed, add consenting members to their own company’s talent pools and close an application. Only the original owner can read the details, selected resume and linked pool notes. Team seats and ownership changes grant no access.
- Candidates use **Applications → General applications** to check status, leave the community or withdraw. Leaving removes all entries and notes linked to that membership while keeping the application open. Withdrawal and closure remove the encrypted answers and resume reference as well. The candidate keeps a receipt with company, department, dates and status and can submit again if intake is open.
- Replacing or deleting a shared library resume ends access through general applications. The new version is never shared automatically. Files already downloaded by an employer cannot be recalled. Existing application notification preferences cover submissions, reviews, closures and withdrawals.

### Job sharing and recruitment marketing

Open **Job marketing** in the employer portal or choose **Share & promote job** on a live, non-confidential listing. Owners can create a free kit per event or outreach effort. The campaign name stays private. Select a channel to copy a tracked link or suggested post. LinkedIn, Facebook, email and device sharing require the employer to finish sending the post. Employee referral links measure traffic without identifying individual employees or awarding account referral credits.

Download square (1080 × 1080) or landscape (1200 × 630) PNGs, a US Letter flyer (1700 × 2200) or a standalone QR code. Print the flyer or save it as a PDF from the browser print dialog. Artwork uses the current job details. Regenerate downloads after edits and check the public URL before printing. Pausing sends visitors to the job board until resumed. Closed, confidential, transferred and republished jobs also stop resolving through the old kit.

Campaign results group listing views, saves, external clicks, Quick Apply starts and submissions by channel. A scan counts when the visitor opens the job. The first view per browser session per job each UTC day counts across all sources. Quick Apply attribution uses the latest eligible tagged job visit for up to seven days within that session, with verified alert attribution taking precedence. External sites report outbound clicks only. Public **Share job** links appear separately in listing analytics.

Deploy with the normal migrations and frontend build. QR generation uses the installed BaconQrCode library and PHP GD. Images render in the browser without sending job data to a QR or graphics service.

### Career page and distribution analytics

Open **Analytics → Distribution** in the employer portal. The report is available to approved company owners with listing and application access and the existing advanced analytics entitlement. Individual sharing kits remain free. Select 7, 30 or 90 days in UTC. Filter to one job to compare its traffic and outcomes. Company-wide audience and general application counts appear only under **All positions**.

- Switch the daily chart between career page visits and widget loads. The first career page visit per session, company and UTC day sets the entry category. Widgets count document loads by layout, including pagination and reloads. They set no visitor cookies. Neither counter stores IP addresses or referring URLs.
- Compare tracked card impressions, job views, saves, outbound clicks and application starts by source. Campaign channel and kit rows break down the campaign total. They are included in the overall figures.
- Hiring outcomes follow eligible Quick Apply submissions received in the period. Each application counts at most once for completed interviews and once for confirmed hires. Both require an explicit link to that submission and job. Withdrawn or inaccessible submissions are excluded. No candidate details appear in the report.
- The latest eligible tagged visit for the same job publication carries through sign-in for up to seven days. Verified email alerts take priority. Job views use the existing daily deduplication rules, so the first view and the application may credit different sources. Historical submissions without a recorded origin remain unattributed.
- Run `php artisan migrate` and `npm run build` before serving the update. The existing daily `listing-events:prune` task retains 180 days of aggregate traffic and application origins. Cleanup leaves applications and hiring records intact.

### Hiring event management

In the employer portal, open **Hiring events → New event**. Owners of approved companies can host events on any plan. Select a company, choose an in-person venue or a virtual event, and provide public attendance instructions. Use a US ZIP code for the venue and select the event’s time zone. Times that fall in a skipped or repeated daylight-saving hour are rejected.

- Save a private draft and preview it before publishing. Link up to 50 active, public jobs from that company. Closed and confidential jobs disappear from the public page automatically. Job visits from published events appear under **Hiring events** in source reports.
- New events default to built-in RSVPs. You can also choose a public HTTPS registration page or attendance instructions only. Existing events retain their original registration method. For external signups, manage attendance and capacity with that provider. Keep private meeting links and access codes out of the public details.
- Publish to get a shareable link. The event also appears on an existing public career page and in the sitemap when site indexing is enabled. Edits before the start time keep the link stable. The schedule, venue and registration method lock while there are active RSVPs. Remove unbooked slots before changing the schedule or signup method. Publishing follows the platform posting switch.
- Cancel a published event before it ends and notify registrants through the registration provider. Shared links show a cancellation notice until the scheduled end. After the end, the public URL expires and the owner can still find the event under **Past & cancelled**.

Run `php artisan migrate` and `npm run build` before serving the update.

### Shop tours and workplace visits

Under **Hiring events → Schedule a visit**, choose the company, **Shop tour** or **Workplace visit**, and a one-on-one appointment or a group capacity. The same shortcut is on the career page editor. Include the public address, arrival instructions, accessibility information and any safety or equipment requirements. Save a draft, preview it and publish when ready. Schedule each visit separately. The time, venue, visit type and individual or group format lock once candidates register.

Candidates can use **My events → Find tours & visits**, filter **Events** by format or follow the tours section on a public company page. Review the requirements and agree to share your name and reservation status. Each visitor reserves one place. Full sessions use the same waitlist as hiring events. Cancel from **My events** before the start and before check-in.

Hosts and confirmed visitors can download a private calendar file. Update imported entries manually if plans change. The existing event reminder preferences and scheduler cover visits. Hosts and confirmed visitors receive a reminder 24 hours before the visit, and confirmed visitors receive another one hour before it starts.

Use **Check-in desk** to record arrivals, mark no-shows and correct attendance. Visits are for registered guests. They do not create applications or grant recruiting access. Walk-ins, interviews and pipeline actions are available on ordinary hiring events.

### Event discovery and RSVPs

Browse **Events** at `/events` by event, company, public job title, city, state abbreviation, ZIP, format and upcoming date range. A verified candidate can register from an event page and manage upcoming registrations in **My events** at `/my-events`.

- Native registration shares the candidate’s name, status and interview time with the host after explicit consent. It does not grant access to private profiles or resumes, create an application or grant contact permission.
- A full event puts new signups on a first-come waitlist. When someone cancels or the owner raises capacity, eligible candidates advance automatically until the deadline (by default the event start). Cancelling and rejoining puts you at the end of the queue. Withdrawing before the event starts releases both the seat and any interview.
- On the employer event page, add optional one-on-one interviews in batches of up to 24 consecutive slots, with up to 100 per event. Confirmed attendees can book or switch one slot before registration closes. Conflict checks include existing interviews, booked event slots and connected Google and Microsoft calendars. Releasing a time keeps the event reservation.
- Download the event and booked interview as private iCalendar files. Imports are snapshots. After changing or cancelling a booking, update any imported entries manually.
- Run the standard migrations and asset build. Keep the queue worker and notification delivery scheduler running for waitlist promotions, host changes and cancellations. Candidates can adjust delivery under notification preferences.

### Event promotion and reminders

From **Hiring events**, open a published upcoming event and choose **Promote event**.

- Copy a tracked link or social caption, share by email, LinkedIn or Facebook, or download the standalone QR code. Square and landscape graphics and the US Letter flyer include the event time zone and a QR code. Regenerate artwork after changing details. Test environment links point to that environment.
- Sharing activity counts visits once per channel per browser session per UTC day. A native RSVP credits the last event link opened in that session within seven days. Only currently confirmed registrations count. External registration happens off site.
- Owners with applicant access can invite accepted contacts and current talent community members of the hosting company. Pick up to five per batch and confirm the names. Event invitations have their own sender limits using the recruiting thresholds (five hourly and twenty daily by default). A candidate can receive one invitation per event. A personal note is encrypted and appears only in **My events**. An invitation grants no new contact rights and reserves no seat.
- Candidates can review, register or dismiss invitations. Registration, consent withdrawal, blocks, cancellation and the registration deadline retire invitations. Notification settings control inbox, mail and opt-in device alerts. Invitation preferences initially follow job invitations and candidate reminders follow RSVP notifications.
- The scheduler runs `events:remind` every five minutes. Hosts get a reminder 24 hours before the start. Confirmed attendees get reminders 24 hours and one hour before the start with their booked interview time when applicable. Waitlisted candidates do not receive these reminders. Preview due notices with `php artisan events:remind --dry-run`. Keep the standard notification worker and scheduler running.

### Event check-in and follow-up

The company owner can open **Hiring events → a published event → Check-in desk**. Use **Past & cancelled** to find an ended event. Cancelled events have no active desk.

- Search each attendance group by name. Confirmed guests can check in from one hour before the start. An early check-in locks event edits and that guest’s RSVP until corrected. From the start, marking a guest absent frees a seat. Waitlisted attendees and walk-ins can be admitted during the event when capacity allows. Online waitlist promotions still run in signup order before registration closes.
- Use **Add walk-in** for unregistered guests, including external registrants. Confirm consent to record attendance. Email requires separate permission. The host can open their email app for manual follow-up. Guest details are encrypted and never matched to an account by name or email.
- The **Interview queue** includes checked-in guests with pending bookings. Select **Interview & follow-up** to queue a drop-in, start an interview, record an outcome or save encrypted private notes. On-site records do not create calendar appointments. Attendance can be corrected after the event. Undo requires an available seat when restoring an absent guest and is disabled on records with recruiting activity.
- Owners with applicant access can link one live event opening to a registered attendee using an eligible saved or contacted profile, active Quick Apply submission or accessible pipeline card. Existing cards retain their stage and history. Private desk notes stay with the owner. Existing accepted conversations can be opened directly.
- Schedule, reschedule, clear or complete a private follow-up. **Follow-ups** lists open work by due date. The existing `events:remind` task reminds the host from 9 AM Eastern on the due date, subject to notification preferences. It sends no outreach to attendees.

### Hiring event analytics

Open **Analytics → Events** or **Hiring events → Event analytics**. Owners of approved companies need applicant access and the company's advanced analytics entitlement. The report shows aggregate counts and excludes guest identities, messages, interview notes and offer terms.

- Compare published events that started in the last 7, 30, 90 or 365 days (UTC). Outcomes include activity through today. Choose a single event for its full history or to check upcoming registrations. Drafts and cancelled events are excluded.
- RSVP attendance divides registered check-ins by confirmed RSVPs, including waitlisted guests admitted at the desk. Unmarked guests remain separate from explicit no-shows. Walk-ins count toward total check-ins and on-site interviews. Compare invitations and tracked sharing sources separately because they can overlap.
- Review interview slots, bookings, completed interviews and overdue follow-ups. Each guest counts once per event. Recruiting outcomes require a linked pipeline card. The most recent eligible check-in on or before the first offer for that candidate and position receives credit, even when the offer is revised or the reporting period changes.
- A confirmed hire requires a recorded hire on the linked card's accepted offer. Confirmed starts require both parties' confirmations and exclude withdrawals.

## Employer directory

The public **Companies** link opens `/companies` on the public site. On single-host installations the directory uses `/hiring-companies` so employer account management keeps its existing URL. Apply the business type migration with `php artisan migrate`. Employers can set their optional type under **Companies → Edit profile**. Unclassified employers are included in the unfiltered results.

The directory lists approved employers with at least one live, non-confidential direct opening. Searches combine company names and job titles with job locations. A city or ZIP uses the board’s 25-mile default, with exact and other distance options. A state also includes remote jobs open to that state. A company's headquarters alone cannot satisfy a location filter. The cards show up to two matching jobs and the count is scoped to that search. A profile link opens all of the company's public positions.

Sort by company name, number of matching openings, newest matching job or highest published overall hiring rating. Unrated companies appear last when sorted by rating. Filtered searches and empty results are marked noindex.

### Advanced employer discovery

On **Companies**, open **Advanced filters** to narrow the directory. Visitors can use the filters without signing in. Select **Apply filters** and remove individual filters above the results, or use **Reset advanced filters** to keep the original search and sort.

- **Trust and hiring experience** uses current business verification and published overall and interview scores. Select **Any published score** to require a rating without setting a minimum. Pending and held ratings are excluded from search and sorting.
- **Current openings** searches for a specialty or vehicle brand within the structured details on a live, public job. Specialty searches include required and preferred specialties. Title, location, specialty and brand must match the same opening.
- **Shop facilities** and workplace features must all match one employer-reported site. For example, selecting a heated and air-conditioned shop, a minimum of ten bays and ASE exam reimbursement finds employers offering all three at one location. Select **Workplace match** on a company card to inspect the site. The job location filter applies to openings, which may be at different sites.

Selections stay in the directory URL through sorting and pagination and are preserved when signed-in candidates follow or unfollow an employer. The existing [workplace profiles](#automotive-workplace-profiles) migration and a frontend rebuild are required.

### Ask an employer

Choose **Ask an employer** on a company page or a live, non-confidential direct listing. Sign in with a verified candidate account, choose a topic and ask about pay, shifts, equipment, culture, training or another workplace detail. The conversation is free for both sides and uses no recruiting credits.

The employer sees **Private candidate** unless you check **Share my name**. This shares your current account name for that conversation only. Your email, resume and profile remain private. Leave identifying details out of the message if you wish to stay private. Asking creates no application or permission for recruiting outreach.

The candidate and the original company owner can reply under **Messages → Questions**. The thread shows **Awaiting reply**, **Answered** or **Follow-up pending** and records the first reply time. New replies restore archived threads. Alerts follow [private message preferences](docs/notifications.md#live-portal-updates) and omit names and message text.

Use **Report** on a received message to send that message and your explanation for staff review. **End conversation** closes just that thread. **Block questions** closes all question threads between those two accounts across the owner’s companies. Lift a block from **Messages → Questions → Manage blocked questions**. Closed threads stay closed. The broader **Block employer** action on a contact request also stops questions.

### Employer engagement analytics

Open **Analytics → Engagement** or **Recruiting → Candidate interest → Engagement analytics**. Approved company owners can select a company, a position and the last 7, 30 or 90 UTC calendar days, including today. The report follows the company’s advanced analytics entitlement. Hiring team access alone does not grant reporting access.

- **Questions** counts available conversations started in the period. The first employer reply sets the response time. Later follow-ups can require attention without resetting it. The summary shows the median across answered threads. The topic table shows the average per topic, current published FAQ counts and the latest helpfulness votes updated in the period.
- **Tours and visits** counts completed, published sessions starting in the period. Attendance divides check-ins by confirmed reservations. Waitlisted and cancelled reservations are excluded. Only a recorded absence counts as a no-show. Unmarked reservations appear separately. The position filter omits company-wide FAQ and attendance figures.
- **Introductions** groups interest by where it started. Review, invitation and conversion rates use introductions sent in the period. Closing or withdrawing an introduction removes it and its link from the report. Results can change as candidates apply and recruiting progresses.
- **Quick Apply** credits one introduction per new submission for the same candidate, company, owner and publication. A valid invitation takes priority over a direct listing introduction. Company-wide interest needs an invitation to the specific opening. Position reports include only introductions started on that listing. Earlier submissions are never matched retroactively.
- **Interviewed and hired** count eligible linked applications once for each outcome, even after several rounds. Only completed interviews and confirmed hires on accepted offers count. Withdrawn applications, external destinations, private questions and visit attendance do not earn application credit.

The report contains totals without candidate identities, private messages, introductions or visit notes. The daily analytics cleanup removes outcome links after the 180-day retention window without deleting either original record. Run `php artisan migrate` and `npm run build` when deploying this update.

### Express interest

Choose **I'm interested** on a public company page, an eligible direct listing or its job preview. Sign in as a candidate, write a short introduction and confirm who receives it. The owner sees your name and introduction. This creates no application or messaging connection and attaches no résumé. The form leaves contact details out of the introduction and stores the submitted text encrypted.

You can include a link to an already shared professional profile and highlight its visible portfolio. The link follows your current visibility and moderation settings. When the company accepts general applications, you can also opt into talent community event invitations. This permission covers hiring events and workplace visits only. You can manage a separate general application under **General applications**.

Open **Applications → My interests** to review your introductions and invitations, remove a profile link, leave the community or withdraw. Withdrawal and employer closure erase the introduction and end the permissions it granted. Previously created pipeline cards and separately submitted applications remain independent.

Company owners use **Recruiting → Candidate interest** to filter introductions by company and status, mark them reviewed or close them. Each introduction allows one invitation to apply, subject to blocks, cooldowns and contact limits. A listing introduction applies only to that opening. A company introduction lets the owner choose a live, non-confidential opening at that company. Invitations last up to 14 days and take the candidate to the usual application process. An explicitly shared searchable profile can also be added to the **Interested** pipeline stage. The private introduction stays out of team notes.

For hiring events, choose **Promote event → Community introductions** to invite candidates who opted in. Leaving the community removes access to outstanding event invitations from that introduction.

### Employer FAQs and knowledge sharing

Company owners can open **Companies → FAQs → Add FAQ** or **Career page → Manage FAQs** on any plan. Choose all locations, the main workplace or a saved location. Start with an automotive template or write a question and answer. Save a draft or publish to the career page. Published answers are visible only while the page is public. Removing a workplace returns its answers to draft until you choose a new location and republish.

From **Messages → Questions**, choose **Create FAQ from this topic**. The editor uses only the topic to suggest a general question. Write a new answer without personal details. Publishing leaves the private conversation and its reply status unchanged.

Visitors can search questions and answers on the company page. Filtering by workplace keeps company-wide answers visible. Readers can change their thumbs-up or thumbs-down vote. Owners see totals for each FAQ. Changes to the question, answer, topic or workplace clear earlier feedback.

### Employer discovery analytics

Open **Analytics → Employer discovery** for the last 7, 30 or 90 UTC days, daily trends and totals for the preceding period. Administrators with reporting access see platform totals. Owners of approved companies with advanced analytics can select one company and optionally one position. Selecting a position limits the report to job activity.

- **Appearances** count companies returned on a directory results page, included in an opened comparison of at least two companies, or shown in Employer matches. Recently hiring separates the initial feed from personalized recommendations. Each source counts a company once per browser session per UTC day. The chart measures company appearances, so a comparison of three companies contributes three appearances.
- **Engagement rate** is the share of appearances followed by an open of the profile or an included job from that source on the same day. Opening both counts once. The session holds up to 200 recent company and source records and up to 12 shown job IDs per record for attribution and repeat protection.
- **Workplace interest** shows which selected directory filters matched a company and how often the workplace link was opened. A visitor can match multiple features. The new daily counters contain no candidate IDs, search text, private preferences, shortlist names, notes or comparison sets.
- **Job activity** tracks direct links from discovery pages. An impression requires at least half the job link to be visible for a second. Impressions and views are each deduplicated per session, job and UTC day across sources. Jobs opened from a career page still use the career page source in [Distribution](#career-page-and-distribution-analytics).
- **Applications** use the recorded Quick Apply source with the existing seven-day visit window and alert attribution rules. Withdrawn and ineligible submissions are excluded. Outbound clicks are the last measurable step for external applications.
- Daily counters follow the existing 180-day cleanup. Earlier directory job events can appear in the report. Company appearances and separate recommendation and comparison sources start when tracking is deployed.

### Employer matches and private shortlists

Candidates can open **Job search → Employer matches** to see up to 12 companies with an eligible public opening. Each card explains why the opening appeared. With no matching signals, recent openings provide a starting point.

- **Edit job preferences** controls location, job categories, work arrangement and automotive preferences. Matching also uses eligible skills and certifications, early career preferences, saved jobs, follows, active job alerts and optional search history. Saving an employer helps surface similar business types. The ranking never uses private notes or shortlist names.
- **Employer preferences** can require business verification, a published overall rating and specific workplace features at one site. These filters apply only to employer recommendations. A matching workplace may be different from the job location.
- The strongest eligible opening per company appears first, with newer openings winning ties. Confidential jobs, third-party feeds, saved or tracked jobs, dismissed jobs and already saved companies are excluded.
- Choose **Save** in Companies, on a career page or comparison, or save from matches or Following. **Job search → Saved employers** lets you organize companies in up to 30 private shortlists. Shortlist names and notes are encrypted at rest. Deleting a shortlist keeps the saved companies and notes. Removing a company deletes its note and all its shortlist entries.
- Choose **Follow for openings** separately to start weekly job updates. Manage schedules under **Following** and channels under **Delivery preferences**. Saving, editing or removing an employer leaves those settings unchanged.

### Employer comparison

On **Companies** or a public career page, choose **Compare** for up to four employers. Open **Compare employers** in the selection tray to review them at `/compare/companies`. The selection follows the current browser session, including for guests. It stores company IDs separately from job comparisons. The URL contains no selections.

- Compare current business verification, public Quick Apply response windows, approved hiring ratings, benefits, locations, [workplace details](#automotive-workplace-profiles), culture and advancement opportunities. A dash means the information is unavailable. Choose **Show differences only** to hide shared details.
- Each column includes up to three recent public openings, prioritizing those with numeric pay. Pay stays attached to its role and original pay basis. The job count opens the company's complete list, independent of directory filters.
- Swipe or use the arrow buttons on smaller screens. The employer names and row labels stay in view. Remove an employer with the × button or use **Clear all**.
- Only public career pages are eligible, including companies that keep their page public between openings. Losing eligibility removes the company from the next comparison. Confidential positions, private previews, pending ratings and verification evidence stay out of the report.

Rebuild frontend assets with `npm run build`. No database migration is required.

## Admin moderation

Run `php artisan migrate` to add the moderation history table. Sign in with a verified administrator account. The admin dashboard opens at the root of the admin subdomain, or at `/admin` for a single-host installation. The queue shows the oldest five pending companies and jobs. Use Companies and Review jobs to search all records by status. Private drafts and partner jobs stay out of the queue.

1. Open a pending company. Confirm its identity, website, images, public profile text and contact details. Approve it or request changes with a reason. The employer can revise the rejected profile and resubmit from Companies.
2. Review each job separately. Inspect the actual destination and the candidate preview. Preview clicks do not affect analytics. Only an active company can have a job published. The destination and taxonomy are checked again at publication.
3. Publish the job for 30 days or request changes. Closing a published job requires a reason. Employers see feedback in their portal and can edit and resubmit. Suspending a company blocks edits and hides its jobs immediately. Reinstatement restores only jobs with time left.
4. Each decision records the reviewer, time, status change and feedback. If the underlying submission changes before a decision, the reviewer must check the refreshed details. Reviewers cannot decide their own submissions.

Access requires `admin.access` and `employers.view`. Company decisions require `employers.update`. Job review requires `jobs.view` and `jobs.moderate`. Publication additionally requires `jobs.publish`. Review notifications follow each recipient’s preferences.

## Company subscription plans

Run `php artisan migrate` to install the plan catalog, grant history and monthly contact counters. Each company defaults to Free. Posting jobs, Quick Apply and the recruiting pipeline remain available across the catalog, subject to the usual authorization, approval and platform settings.

| Initial plan | Monthly USD | Annual USD | Contacts per month | Additional team seats | Featured / highlighted / bump credits per month |
| --- | ---: | ---: | ---: | ---: | ---: |
| Free | $0 | $0 | 5 | 1 | 0 / 0 / 0 |
| Pro | $29 | $290 | 30 | 3 | 1 / 2 / 3 |
| Premium | $79 | $790 | 100 | 10 | 4 / 6 / 10 |

- **Admin → Subscription plans** requires `subscriptions.manage`. Edit prices, limits and recruiting features. Plan changes apply immediately to companies on that plan. Hiding a paid plan prevents new grants and removes it from comparisons. Existing grants continue. Free stays available at zero cost.
- **Company access** also requires `employers.view`. Grant an approved company complimentary access, replace a grant or return the company to Free. The optional last day is inclusive in UTC. Access is resolved on demand without a scheduler. Each change records an internal reason in the administrator audit log.
- **Employer → Plan and usage** is available to the owner with `subscription.own.view` and `company.own.view`. Shared hiring team membership does not grant access to the owner's plan.
- **Admin → System → Platform settings → Subscription plans** controls enforcement. Leave it off during evaluation. Usage is recorded either way. Enabling limits checks recruiting tools, new contacts, invitations and invitation acceptance. It never removes existing members.
- Each successful candidate introduction counts once against that company. Existing requests in the current month initialize its first count. Changing plans preserves usage. Counters reset on the first day of each month at 00:00 UTC. Existing sender rate limits and candidate contact preferences always apply.
- Seats exclude the owner. Pending, unexpired invitations reserve seats. If capacity falls while invitations are outstanding, acceptance checks the remaining capacity against accepted members.

### Public employer pricing

The public `/pricing` page is linked from **For employers** and the footer. It uses the visible plan catalog, the current listing duration and promotion settings. Monthly is the default. Annual billing displays the full annual charge and any savings against twelve monthly payments. Hidden plans stay out of the comparison.

Guests can register as employers for free. Signed-in employers with plan access can review a plan in **Plan and usage** with the selected billing period. Only the existing company checkout can start a subscription. Sales availability and recruiting limit enforcement are independent. Paused promotions hide the credit breakdown and one-time upgrade offers.

### Monthly promotion credits

Each company has separate Featured, Highlighted and Bump allowances. **Admin → Subscription plans** sets the quantities. The company’s effective plan supplies the current limits, including complimentary grants and paid annual plans. Balances refresh on the first of each month at 00:00 UTC without a scheduled job. Unused credits expire. A plan change replaces the limit immediately and retains the company’s spending for the month. Remaining credits never go below zero.

- **Plan and usage** and **Admin → Subscription plans → Company access** show balances, the reset date and paginated redemption history. Select a company to see its own usage.
- From a live listing, choose **Promote this job → Use 1 credit** and confirm. Each credit covers one matching placement. Owners need listing view/update, company view and subscription view/update permissions. Hiring team access alone does not authorize spending.
- Credits remain limited when recruiting plan enforcement is off. The platform listing upgrades switch pauses both payment methods. Credit redemption works without Stripe Checkout. The separate **Pay** button always purchases a one-time upgrade.
- Active promotions, pending checkouts, listing eligibility, placement duration and the bump cooldown are checked again on submission. Closing a job ends its placements without returning credits. Existing placements keep their dates across renewals of the company plan or changes to that plan.
- A zero-dollar job order and its placement are stored together. The company, UTC month, promotion type and sequence number uniquely identify a redemption. Credit orders have no Stripe reference or paid timestamp and are excluded from payment receipts and revenue reports.

### Premium recruiting tools

Company plan enforcement is off by default. With enforcement on, the seeded Pro and Premium plans include advanced search and analytics. Premium also includes bulk shortlist actions. Admins can change these flags per plan. Approval, role permissions and candidate visibility still apply with enforcement off.

- **Candidate search** at `/candidate-search` lets approved company owners combine location, skills, specialties, credentials, target roles, availability, work preferences, recent updates and contact eligibility. Comma-separated professional terms must all match. Only discoverable profiles are eligible. An owner can save up to 50 named searches per company. Filters are encrypted and rerun on current data. Disabling the candidate directory also disables search.
- **Shortlists** remain private to the account across companies. The selected company controls plan access. Select up to 12 results per page to save profiles or add them to a list. From shortlists, add or remove list memberships without deleting saved profiles or notes. Batches recheck access and reject stale edits together. Outreach stays individual.
- **Recruiting analytics** at `/analytics/recruiting` keeps the basic overview. Select one company or listing to compare new sourced and Quick Apply entries with the preceding period, see the current hiring outcome for those entries, and review open stages and overdue follow-ups across all dates. The existing team visibility rules apply.

### Recurring Stripe billing

Run `php artisan migrate`, rebuild the frontend and deploy the scheduler and notification worker. Use the [Stripe setup](#stripe-setup) below for keys and signing secrets. This integration uses the installed Stripe PHP SDK and the same signed endpoint as one-time upgrades.

1. Set `STRIPE_SUBSCRIPTIONS_ENABLED=true` for new subscriptions, plan switches and resuming renewal. When omitted, it defaults on only in the local environment. The existing test/live key checks still apply. Leave the flag off in production until the plans, customer terms, Stripe settings and benefits are ready. The enforcement switch is separate. Disabling new sales does not stop billing or webhook reconciliation for existing customers.
2. Register the [Stripe subscription events](https://docs.stripe.com/billing/subscriptions/webhooks) listed below alongside the existing checkout and refund events at `/stripe/webhook` on the app host. Use snapshot events. For local testing, restart `php artisan promotions:listen` after deploying this change.
3. As the owner of an approved company, open **Plan and usage**, choose monthly or annual and select a paid plan. Billing actions require `subscription.own.update` in addition to plan view permissions. An active complimentary grant, open checkout or existing subscription prevents a second purchase. Company ownership and the original buyer must match to manage billing. End existing agreements before transferring ownership or removing accounts.
4. Stripe Checkout collects card details. The recurring USD amount and interval come from the selected catalog revision. Checkout reserves the agreed rate for one hour. Price changes apply to new purchases. Current plan benefits still come from the catalog. Customer records are reused for the same owner, company and Stripe mode.
5. **Payment methods and invoices** opens a short-lived Stripe portal session. On first use the app creates a dedicated [portal configuration](https://docs.stripe.com/api/customer_portal/configurations/create) and caches its ID. The app handles [period-end cancellation and resumption](https://docs.stripe.com/billing/subscriptions/cancel). Cancel renewal to return to Free after the paid term. Undo any pending change first.
6. After migrating, choose **Review** on a paid plan to switch tiers or intervals. [Stripe previews](https://docs.stripe.com/api/invoices/create_preview) expire here after five minutes. Confirmation rechecks the same proration time and amount. [Pending updates](https://docs.stripe.com/billing/subscriptions/pending-updates) keep the current plan until upgrade payment is verified, including monthly to annual switches. A lower tier or a move to monthly billing always takes priority and uses a [schedule](https://docs.stripe.com/billing/subscriptions/subscription-schedules) at renewal. The agreed rate is locked. Monthly usage does not restart. Undo releases the schedule or voids only the open upgrade invoice. No automatic refunds.
7. The hourly `notifications:remind` task sends one reminder in the seven days before renewal and one follow-up after 24 hours of unresolved payment failure. Run with `--dry-run` to count eligible events. Owners can use the Stripe portal to update a payment method and pay an open invoice.
8. Check the return screen, a duplicate event, a prorated upgrade requiring authentication, scheduled changes and reversal, failed renewal, recovery, cancellation and resumption in a Stripe sandbox before enabling live subscriptions. Use separate databases and Stripe keys per environment. Run `php artisan plans:sync --all` after an outage or to reconcile open records on demand. This command reconciles Stripe state without starting a new payment. It releases the schedule after a verified switch and cleans up incomplete schedules after a five-minute grace period when their Stripe ID was recorded. If Stripe created a schedule but never returned an ID, inspect it in Stripe before releasing it manually.

Additional events for subscriptions

- `checkout.session.async_payment_failed`
- `customer.subscription.created`, `customer.subscription.updated`, `customer.subscription.deleted`, `customer.subscription.paused`, `customer.subscription.resumed`, `customer.subscription.pending_update_applied`, `customer.subscription.pending_update_expired`
- `invoice.paid`, `invoice.payment_failed`, `invoice.payment_action_required`, `invoice.voided`, `invoice.marked_uncollectible`

A return or signed event triggers a fresh Stripe lookup. Paid access requires an active subscription and a verified paid term. Unconfirmed payments, overdue subscriptions and expired terms fall back to Free. The scheduler runs `plans:sync` every 15 minutes for overdue checkouts, expired paid terms, processing changes, pending payments and stale records. The owner's subscription notification preferences govern email and inbox delivery. No payment card data or reusable portal links are stored locally.

## Optional paid upgrades

Posting and approval stay free. From the employer dashboard open a published listing, choose an upgrade and use Stripe Checkout. Prices are one-time USD amounts. Each order stores the agreed price and duration.

| Upgrade | Default price | Placement |
| --- | --- | --- |
| Highlighted | $9 | Gold background in matching direct results for 7 days |
| Featured | $19 | Featured section above matching results for 7 days |
| One-time bump | $5 | Moves a matching direct job up once in Newest order. Later postings can overtake it. |

Configure prices in cents with `HIGHLIGHTED_PRICE_CENTS`, `FEATURED_PRICE_CENTS` and `BUMP_PRICE_CENTS`. The defaults are 900, 1900 and 500. A bump does not change publication dates, date filters, location sorting or expiry. Bumps have a 24-hour cooldown. Featured jobs cannot be bumped or highlighted. Highlighted jobs can be bumped. Seven-day placements require seven days plus an hour for checkout. Closing the job ends any active placements. A company suspension hides the job without extending its paid or free term.

### Stripe setup

1. Run `composer install` and `php artisan migrate`. Use `STRIPE_SECRET` for the server API key. The hosted flow doesn't require a publishable key in JavaScript.
2. For local testing use an `sk_test_` key. Configure `STRIPE_CLI_WEBHOOK_SECRET` in the local, ignored `.env` with the signing secret from `stripe listen --print-secret` for the same sandbox. Run `php artisan config:clear` after changing configuration.
3. Run `php artisan promotions:listen` in a second terminal during manual tests. The command uses the project's test key, checks that the CLI signing secret matches, and forwards events to the app host. Stop it with Ctrl+C. It requires the Stripe CLI and a local .test or localhost portal.
4. As a demo employer, open a published job without a featured placement. Start checkout and use [Stripe test payment details](https://docs.stripe.com/testing). The paid order and placement should appear in Upgrade orders and on the board. Check the cancellation path and full refunds separately.
5. For production configure the HTTPS endpoint `/stripe/webhook` on the **app host** for Stripe snapshot events `checkout.session.completed`, `checkout.session.async_payment_succeeded`, `checkout.session.expired` and `charge.refunded`. Set `STRIPE_WEBHOOK_SECRET` to that endpoint's signing secret. Live checkout requires a production environment, a live secret key and explicit `STRIPE_ALLOW_LIVE=true`. Keep test and production databases and keys separate.

The signed [webhook](https://docs.stripe.com/webhooks) and server-side [Checkout Session retrieval](https://docs.stripe.com/checkout/fulfillment) share the same fulfillment checks. The browser return alone never marks an order paid. Leaving Checkout keeps the session resumable until it expires or is cancelled. The employer can reopen an order to check payment status. One-time listing purchases do not create subscriptions.

Admins with `subscriptions.manage` can inspect Upgrade orders. If payment arrives after closure, during suspension, or when a placement can no longer be fulfilled, the order is flagged under Needs review. Check the payment ID in Stripe and issue a refund there if necessary. No refunds are sent automatically. Full refunds revoke placement and clear the alert. Partial refunds are recorded without removing the upgrade. The sample placements from `jobs:demo` are excluded from payment history.

## Partner feeds

Run `php artisan migrate` for provider management. See [Partner feed setup](docs/partner-feeds.md) for The Jobs API, JSON and XML snapshots, live search, budgets and reporting. Set `THEJOBSAPI_KEY` privately, review limits under **Partner feeds**, then run `php artisan jobs:sync thejobsapi --preview` before enabling the provider. Previews use API credits. No paid providers are enabled automatically.

Preview the federal feed with `php artisan jobs:sync usajobs --preview`. To publish eligible results, run `php artisan jobs:sync usajobs --enable` or use **Partner feeds** in the admin portal. Each source can be paused independently.

Enabled automatic feeds refresh every six hours when the Laravel scheduler runs. Use `herd composer workers` locally and run `php artisan schedule:run` every minute in production. Imported jobs disappear after 36 hours without a successful refresh.

## Notifications, renewal and reporting

Run `php artisan migrate` before deploying the portal changes. Restart the queue workers and keep the scheduler running. The bell on verified accounts opens the latest four updates. The full inbox supports unread filtering, marking individual items read or unread and marking everything read. The inbox and email preferences are separate for each available topic. See [Portal notifications and job lifecycle](docs/notifications.md) for delivery, retries, moderation, reports and analytics.

## Employer listing quality and recommendations

Run `php artisan migrate` and `npm run build`. The job and company editors estimate completeness while you type. The dashboard and previews calculate the saved scores from the current fields. The scores are private and advisory. They do not affect submission, moderation, price or search placement.

- A listing earns 20 points for the role, 10 for location, 10 for a destination link, 20 for pay with a positive minimum or maximum, 20 for a description of at least 40 words, 10 for an eight-word or longer summary and 10 for role-specific benefits. Benefits are optional public text, one per line, up to 1,500 characters. Company benefits are never copied into jobs automatically.
- A company earns 20 points for an introduction of at least 20 words, 15 for a logo, 5 for a cover photo and 10 each for name, business type, culture, benefits, website and location. Changing the name, website, logo or cover still triggers review.

`ListingInsights` uses rolling seven-day windows independently of the selected analytics chart period. Only active companies and live jobs at least seven days into their current publication qualify. The first matching rule wins.

| Signal | Trigger | Suggested action |
| --- | --- | --- |
| No outbound clicks | At least 15 distinct viewers and zero clicks | Test the destination and clarify next steps |
| Few listing views | At least 50 impressions, fewer than five unique viewers per 100 impressions and zero clicks | Review title, category and pay. Consider Highlighted |
| Visibility down | At least 14 days live, at least 40 impressions in the previous week and a drop of 50% or more | Check location and share the job. Consider a bump, or Featured with at least five recent clicks |

The listing preview suggests a paid option only at 90% completeness or higher, with no active promotion or pending checkout, and only when the existing checkout rules allow that option. Suggestions never create orders. Outbound clicks do not measure completed applications.

## Platform analytics

Run `php artisan migrate`, build the assets and keep the scheduler running. Verified users with both `admin.access` and `reports.view` can open **Analytics** on the admin host at `/analytics` (or `/admin/analytics` in single-host mode). Select 7, 30 or 90 UTC dates including today. Changes show the difference from the preceding period. Choose a metric, then hover, tap or use the arrow keys in the chart to inspect a day.

- The live board shows active companies and currently visible direct and imported jobs after duplicate checks. The date range only changes activity and growth. Demo listings and demo accounts are excluded.
- Registrations use account creation dates and current roles. Direct publications include approved renewals. New imports use the first local creation date for each stored record, including records that may be hidden as duplicates. Refreshing an existing record does not count as a new import.
- Job views and impressions each count once per job, browser session and UTC day. They can exceed the number of unique viewers shown to an employer. Saves count bookmark additions. Outbound clicks include repeat visits and cannot confirm a completed application.
- Only stored partner jobs contribute to imported activity. The migration copies retained clicks and existing bookmarks from the last 180 UTC dates. Earlier clicks may include unfiltered traffic. Earlier impressions, views and removed saves cannot be recovered. The daily prune covers both event tables. Deleting partner jobs also removes their events and can change historical counts.

### Upgrade revenue

Open **Analytics → Revenue** on the admin host. Verified administrators need both `reports.view` and `subscriptions.manage`. The report reads local orders without contacting Stripe. It uses the same 7, 30 and 90 day UTC ranges as the overview. The 12-month chart includes the current month to date.

- Gross and paid order counts use the stored USD amount and payment date on referenced checkouts. Payments awaiting review and fully refunded purchases remain in gross. Demo listings, unpaid checkouts and zero-dollar placements are excluded. Use a non-demo listing when testing with Stripe test keys.
- Net is gross less cumulative refunds before processing fees. Each refund adjusts the original sale month because partial refund timestamps are unavailable. Monthly partner statements appear separately for admins with feed access, only when there are reported amounts. Missing statements do not imply zero earnings.
- Conversion measures the share of distinct direct listings published or renewed in the period that received a paid upgrade in the period. Employer conversion groups those same listings by company. Both measures exclude fully refunded orders and payments under review.
- Repeat purchases count every qualifying purchase after the company’s first, even when that first purchase predates the selected range. The five top employers are ranked by net spend on those qualifying orders, including first purchases. Orders without a listing still contribute to the financial totals but cannot be attributed to a company.

### Subscription analytics

Open **Analytics → Subscriptions** or follow the link from **Subscription plans**. The report requires `reports.view` and `subscriptions.manage`. Company names, billing queues and links to company records also require `employers.view`. It reads local records and makes no Stripe requests. Production uses live billing agreements. Other environments show test billing.

- **Current subscriptions** shows estimated monthly and annual recurring revenue (MRR and ARR) from verified active terms at the agreed USD rates. Monthly prices are multiplied by 12, annual prices are added once and the total is divided by 12 to obtain MRR. Scheduled cancellations remain included until the paid term or cancellation date ends. The estimates exclude complimentary grants, overdue payments, one-time upgrades and credits.
- **Plan adoption** counts approved companies once, with paid access taking precedence over an active grant. The revenue table covers all open paid agreements, including existing subscribers on hidden plans.
- **Billing status** groups open records by whether they need review, have a scheduled cancellation, renew automatically or have a pending checkout. Review includes overdue payments, unconfirmed terms and expired checkouts awaiting reconciliation. The last sync time is shown when available.
- **Activity** compares 7, 30 or 90 UTC dates including today with the preceding period. Checkouts belong to their creation period and count as converted once payment is confirmed. This count can change later. Paid cancellations use the locally recorded closure date. Credit use comes from the company redemption history and counts each company once per promotion type per period.
- The period selector changes activity only. The current snapshot uses the latest synced terms. Historical invoice totals and past MRR cannot be reconstructed from checkout records.

### Employer conversions

Open **Analytics → Conversions** with `reports.view` and `subscriptions.manage` on the admin host. Run migrations, rebuild assets and keep the existing scheduler and Stripe webhooks running. The report compares 7, 30 or 90 UTC dates with the preceding period. Both groups reflect progress to date. An earlier group has had longer to reach a milestone.

- **Pricing engagement** counts one visit per browser session per UTC day. JavaScript records annual selection, comparison views and free or paid plan clicks. Clicking both kinds of action counts once for the action rate. Blocked requests and disabled JavaScript can lower these counts. A click indicates interest only.
- **Registration** measures successful employer signups in the same session and UTC day after a guest pricing visit or after opening registration with Employer selected. Visit rows contain an independent random key and milestone times. The daily prune keeps 180 UTC dates. Admin sessions, recognized bots, prefetches and signed-in demo accounts are excluded.
- **Onboarding** groups employer accounts by signup date, excluding admins and demo accounts. Owners count once at each milestone across their companies, including soft-deleted records. First publication completes onboarding. The migration preserves the earliest available submission or publication evidence. Sample listings are excluded.
- **Free to paid** groups companies by creation date. A confirmed paid subscription counts once per company even after cancellation. Companies with a past or current complimentary grant are excluded. One-time upgrades and unpaid checkouts do not qualify.
- **Renewal retention** divides renewed paid terms by terms due. A verified late payment updates the original due period. A mid-term change that replaces the due date creates no extra renewal. Existing open paid terms supply their next due date. Earlier renewal history, visits and reasons cannot be reconstructed. Production uses live billing and other environments use test billing.
- **Cancellation reasons** are optional, fixed choices in the employer confirmation dialog. The report counts confirmed requests by request date. Resuming renewal preserves the request and marks it resumed. The ended subscription count remains in **Subscriptions**.

### Search intelligence

Run `php artisan migrate` and rebuild assets. Verified administrators with `reports.view` can open **Analytics → Search intelligence** on the admin host. Measurement starts after deployment. Private recommendation history is never imported.

- Submitted searches, applied filters and filtered board visits count once per distinct search per session within five minutes. Sorting, pagination, blank searches, admin sessions, recognized crawlers and prefetch requests are excluded. A temporary cache key suppresses refreshes. The daily counters store no visitor, session, IP, ZIP code or free-text search fields.
- Result counts use the board totals before pagination, including featured jobs once, ordinary direct listings and visible stored imports. Separate live partner lookups are excluded. The figures describe what the board returned at search time, including any local demo listings.
- Selected job categories take precedence over matching role names and known synonyms. Each search contributes to at most one category, department, state and city. ZIP codes roll up to directory cities. Ambiguous locations, multiple selections and unknown keywords may contribute only to broader groups. State rankings include cities. Statewide market rows cover state-only demand.
- Rankings require five searches. The no-results list requires five unsuccessful searches with the same recognized role or area grouping. Markets require ten searches with at least half returning zero to two jobs. They rank by that count. Narrow filters and radius choices can also limit matches.
- Keep the scheduler running. `search-demand:prune` retains 180 UTC dates for consecutive 90-day comparisons.

### Regional growth and job directories

The public footer links to [Jobs by location](/jobs/locations). Visitors can browse a state, narrow to a city and choose a department or job category. Only live, direct, non-demo, on-site and hybrid positions count toward local supply.

| Directory | State | City |
| --- | --- | --- |
| All jobs | `/jobs/in/colorado` | `/jobs/in/colorado/denver` |
| Department | `/jobs/department/sales/in/colorado` | `/jobs/department/sales/in/colorado/denver` |
| Category | `/jobs/category/sales-management/in/colorado` | `/jobs/category/sales-management/in/colorado/denver` |

Valid legacy category links such as `/jobs/category/sales-management/colorado` redirect permanently to the matching state page with the query string preserved. **Search all sources** and **Get job alerts** carry the selected area and role into the full search system. Interactive searches keep location and radius in the query string because they can also match imports and remote work.

- Regional pages with zero jobs return 404. Smaller selections remain usable with `noindex, follow`. State, city and regional category pages need at least two openings to qualify for indexing. Department-by-state and department-by-city pages need three. Both rules require at least two employers or two job titles. The hub needs two populated states.
- The sitemap applies the same rules when requested. There is no regeneration command. The site-wide indexing switch still takes precedence. Regional pages share their clean canonical URL across campaign variants and reserve JobPosting markup for individual job pages. Each page after the first has its own canonical URL with `?page=N`. Other query parameters make a page non-indexable.
- **Analytics → Search intelligence → Regional employer opportunities** compares the selected period with live direct supply. Up to eight areas or department groups appear in order of searches with 0–2 results. Each requires at least ten searches, half or more with 0–2 results, and fewer than three direct openings today. Statewide searches stay separate from city searches. General searches are compared to all local departments.
- Staff with `prospects.manage` can open **Find prospects** to filter the directory by state and optional city. **Add prospect** prefills that location and source. No outreach is sent automatically.

### Platform health

Open **Analytics → Platform health** on the admin host at `/analytics/health` with `admin.access`, `reports.view` and `settings.manage`. Moderation and payment details require their respective permissions. Run migrations and restart queue workers on deployment. See [platform monitoring](docs/launch.md#platform-monitoring) and [alert preferences](docs/notifications.md#platform-health-alerts).

- Check scheduler, worker and task activity, ready jobs aged 10+ minutes, failed jobs in the last 24 hours, failed or late portal mail and overdue candidate alerts. Queue depth supports Redis and database queues. The failure count uses Laravel’s database failure log.
- Review enabled feeds, open reports, flagged payments and signed webhook processing errors. Refreshing reads local records and the queue without requesting imports, sending email or contacting Stripe. These checks cannot confirm delivery to a recipient or external service uptime.
- Compare direct listing expirations and newly filed reports over 7, 30 or 90 UTC dates against the preceding period. Reports include reviewed cases. Completed listing terms are preserved across renewal for 180 UTC dates. Expirations already cleared by earlier renewals cannot be reconstructed.
- Run `php artisan health:check` independently of the scheduler. It exits nonzero for any item requiring attention, including a missing scheduler or worker check-in.

### Launch analytics

Open **Analytics → Launch** at `/analytics/launch` on the admin host with the same reporting permissions. Run migrations before deploying the new workers. The **Launch readiness** page remains the operational checklist.

- Email acceptance counts registrations from individual invitations by most recent issue date. Group links compare registrations with issued capacity. Unissued waitlist requests do not count. Reissues and later redemptions can change prior results.
- Registration completion measures a signup after viewing an available form in the same anonymous session and UTC day. Refreshes count once. Account totals use registration dates independently, including users who signed up without a tracked visit.
- Onboarding uses all five saved candidate profile steps, including private profiles, or an owner's first published job. Both signup groups reflect progress as of viewing. Average time starts at signup and includes only accounts that reached the milestone. Renewals and later Quick Apply submissions do not restart the clock. Outbound clicks cannot confirm applications.
- Active accounts visited a signed-in HTML page. Each account contributes at most one day per UTC date across sessions. Repeat engagement requires two distinct dates. Day 7 and day 30 rates measure returns on the exact calendar day after signup, using only return dates in the period with a complete day of tracking.
- Form and activity tracking start at rollout. The existing daily listing event cleanup retains 180 UTC dates. Activity stores only a user ID and date, removed with the account. Anonymous form visits remain separate. Results use current roles and exclude admin and demo accounts. Each role is counted independently.

### Weekly administrator digest

Open **Analytics → Weekly digest** on the admin host to compare completed UTC weeks. Growth, launch performance, listing activity, search demand and permitted upgrade revenue appear alongside current review queues and health checks. The [weekly administrator digest](docs/notifications.md#weekly-administrator-digest) runs Mondays at 8 a.m. Eastern. Preview eligibility with `php artisan admins:weekly-digest --dry-run`. This uses the existing notification tables, scheduler and queue. Restart workers after deploying.

## Employer analytics

Run `php artisan migrate`, build the assets and keep the scheduler running. Verified employers with access to their listings can open **Analytics** at `/analytics` on the app host. The dashboard compares the last 7, 30 or 90 UTC calendar days including today with the preceding period, using absolute changes. Filter by company or select a job to see its own charts. The listing preview retains its lifetime counters.

The migration imports up to 180 days of direct job activity from first views, outbound clicks and remaining bookmarks. Earlier activity has no source attribution. Impressions, repeat daily views and removed bookmarks cannot be reconstructed. The daily `listing-events:prune` task retains 180 UTC dates in the analytics table. See [measurement details](docs/notifications.md#employer-analytics).

## Weekly employer digest

The scheduler prepares one [weekly performance digest](docs/notifications.md#weekly-employer-performance-digest) per eligible employer on Mondays at 9 a.m. Eastern. The email and inbox link to the previous complete UTC week in Analytics. Check eligibility locally with `php artisan employers:weekly-digest --dry-run`. This uses the existing notification tables, scheduler and queue. Restart workers after deployment.

## Paid upgrade performance

Run `php artisan migrate` and `npm run build`. On the app host, open **Upgrade orders → Upgrade reports** or follow **Upgrade reports** from a listing or Analytics. Each applied order compares impressions, unique viewers, saves and outbound clicks before, during and after placement. The report includes net spend and cost per click. A one-time bump uses a 24-hour measurement window. See [reporting periods, refunds and limitations](docs/notifications.md#paid-upgrade-reports).

## Candidate job recommendations

Run `php artisan migrate`. Verified candidates can open **Recommended jobs** at `/recommendations` on the app host. The dashboard previews three openings. The full list shows up to 12 direct jobs followed by up to eight stored partner jobs. Both use public board visibility and duplicate rules. Recommendations make no provider requests and send no notifications.

Location, radius, work arrangement and up to ten categories narrow the pool. Within each source group, named employers the candidate follows earn eight points. Matching any of the three most recently updated active job alerts earns four points. Matching an opted-in search earns four more. Sharing a category or ZIP with a visible job among the last 30 bookmarks earns three or two points respectively. Each reason counts once. Ties favor newer jobs. Without location, category or workplace filters, a personalized recommendation needs at least one positive signal. New candidates start with the latest openings.

### Automotive matching

Under **Recommended jobs → Job preferences**, candidates can enter experience, ASE and manufacturer credentials, brands, specialties, minimum guaranteed hours, pay structures, schedules, weekend availability and benefits. These private answers stay separate from public profiles, resumes, job alerts and applications. Clear an answer and save to stop using it. For a [managed certification](#candidate-certifications), turn off **Use for private job matching** in the certification library. Match information appears only to the signed-in candidate, including when they open a public listing. Sharing its URL shares only the job.

The dashboard and search cards show a count of matching details or **Review requirements**. Open a recommendation, job preview or listing to see the reasons. The count groups related details such as ASE credentials together. It does not predict hiring or determine eligibility. Requirements never block an application. Blank fields on either side contribute no points. Zero years is an explicit answer.

| Comparison | Ranking effect |
| --- | --- |
| All listed required ASE credentials or all required manufacturer credentials | +5 for each group met, −5 if the candidate supplied that group and any required credential is absent |
| Minimum experience | +3 when met, −4 when below the minimum |
| Preferred ASE or manufacturer credentials, brands and specialties | +3 per group with at least one match |
| Pay structure, shift, weekend pattern and guaranteed weekly hours | +2 per matching group |
| Selected benefits or incentives | +1 for each confirmed benefit |

Matching uses whole entries and ignores case for codes. `ASE A5` and `A5` are equivalent. A preferred credential never lowers a score. Stored partner listings can contribute pay structure when available. Public results retain their sort order and promotions. Only the candidate recommendation feed uses these points.

For a local check, enter two years of experience, Ford, ASE A5 and day shift. Open the Denver **Automotive Technician** sample and confirm A6 appears under requirements to review. Add A6 to the saved preferences and reopen the listing to see both credentials matched.

Saved, tracked and hidden jobs are excluded. **Not interested** hides a job for that candidate only. Undo it immediately or restore all hidden jobs in **Job preferences**. Search history is off by default. Opting in keeps the last three distinct submitted searches from the dashboard or public board. Clearing history or disabling it deletes the stored searches. Preferences and searches are encrypted with the application key. Tracking notes and labels are never used.

## Applications submitted through Car Business Jobs

Run `php artisan migrate` and rebuild assets. Direct listings default to external application forms. Employers may link to a details page or choose on-site intake. Partner jobs remain external. The on-site option clears the URL and never records an outbound click.

Quick Apply lets employers ask up to three job-related questions on each on-site listing. A verified candidate chooses a saved resume or writes an experience summary, answers required prompts and can add a cover letter. The review step shows the details before the candidate consents to sharing them. Contact details, questions, answers, cover letter and attachment metadata are encrypted together. A changed listing, recipient or replaced file requires a fresh review. Keep the application key when restoring backups. The original listing owner can read submissions while they own the approved company. Candidates can also allow the currently assigned recruiter to read an individual application, including the attached resume. This option is off by default and existing applications stay owner-only.

A candidate can apply once per listing, even after withdrawal or renewal. Duplicate the listing for a new round of applications. The owner can mark an application reviewed from the listing. Candidates see their submission, review and withdrawal dates at `/submitted-applications`. Withdrawal removes employer access without erasing the candidate’s receipt. Private tracking and messaging remain independent. Back up submissions before a rollback and restore external destinations on all on-site listings, including soft-deleted ones.

### Job qualifications

In **Post a job → Job details → Automotive details**, list required and preferred ASE and manufacturer credentials, skills, specialties and equipment experience. Use a comma between items and choose one priority per item in each category. Set a minimum number of years if needed. Vehicle brands and shop specialties describe the workplace. Existing shop details remain descriptive.

- Job templates, multi-location drafts, [CSV and employer feeds](docs/employer-feeds.md#automotive-fields) use the same fields. Candidates can find these terms by keyword and see them on listings and in job comparisons.
- Quick Apply lets the candidate choose **Yes**, **Not yet** or **No answer** and add an optional example of up to 300 characters per item. Even required qualifications can be skipped. A required screening question still needs an answer. There is no automatic rejection, score or stage change.
- The candidate reviews the same criteria and examples that will be saved in the encrypted submission. A change to the criteria before submission requires a fresh review. **What you sent** preserves the original responses. Private preferences and certification documents stay separate.
- Open **Applicants**, the listing’s applications or the recruiting record to review current qualifications and any earlier answers. **Compare applicants** lines up current criteria by priority, type and exact value across candidates. Unknown distinguishes skipped answers from criteria the candidate was never asked about. Changing the priority or replacing an item leaves the earlier response on the original application.
- Self-reported responses and examples come from the candidate. Comparison can also show unconfirmed matches against visible profile tags. A **Document reviewed** label comes only from a current shared ASE badge and disappears when that badge is hidden or expires. It does not establish issuer verification.
- Deploy with `php artisan migrate` and `npm run build`. New fields on listings and templates are nullable. Existing applications need no backfill.

### Screening questions and libraries

Under **Job templates → Question library**, create a private set, customize an automotive starter or edit your saved questions. In **Post a job → Applications**, choose Quick Apply and add individual questions or an entire set. You can reorder and edit the copy before saving the draft. **Save questions to library** on the job preview creates a separate set. Edits and deletions never propagate to other jobs or past applications.

- Choose up to three required or optional questions. Written responses allow 1,000 characters. Multiple choice accepts one of 2–8 options. Yes/no and numeric questions use dedicated controls. Numbers allow up to nine whole digits and two decimal places. Existing plain prompts and CSV imports remain required written questions.
- In **Applicants → Filter by screening answers**, search by question, partial or exact answer, numeric minimum or maximum, or answered/skipped status. Both conditions apply to the same submitted response. Skipped excludes questions the candidate was never asked. Filtering uses authorized encrypted submissions and never changes a candidate’s stage or sends a rejection.
- Run `php artisan migrate` and `npm run build` when deploying. The new table stores reusable question sets. Job-specific copies and encrypted submission snapshots use the existing columns.

### Candidate action center

Open **Applications → Action center** at `/applications/actions` on the app host or use **Shortcuts** on mobile. Members with both roles see **Candidate actions** alongside the employer action center. The candidate dashboard previews the first three tasks. Choose **View all actions** for the full list or filter by questions, invitations, scheduling, job offers or follow-ups.

- Offers and interview times expiring within 48 hours come first. Next are overdue and same-day tracker follow-ups, employer requests ordered oldest first, later decisions and future follow-ups. Times use Eastern time. A proposed replacement must be chosen before the original appointment begins or the final available slot passes, whichever comes first.
- Open a question or invitation to respond on the Quick Apply receipt. The received date tells you when the request arrived. An employer’s expected response date stays on the timeline.
- Open an interview to review proposed times, or an offer to see the terms and decide. Resolved and expired requests leave the list. Choosing a row never submits a decision.
- Use the private tracker to change or clear a follow-up. Follow-ups stay visible after a reminder is delivered, even when the job leaves the board. Archived and rejected tracker entries are excluded.

The list checks access on each refresh. Inbox, email and push preferences remain independent of the list. The portal uses its existing private update channel and falls back to polling. It never sends application contents through the socket. No new migration or scheduled task is required.

### Employer action center

Run `php artisan migrate` and `npm run build`. On the app host, open **Recruiting → Action center** at `/action-center`. The employer dashboard previews the three earliest deadlines. Use the full list to filter by task and open the relevant application, pipeline card, interview or offer. The portal refreshes the queue through its existing authenticated live updates.

**My recruiting deadlines** sets personal targets from 1 to 30 days. Changes apply to open tasks immediately and leave other team members’ settings alone.

| Task | Default | Starts |
| --- | --- | --- |
| Review a Quick Apply submission | 2 days | Submission |
| Respond after review | 5 days | Original submission, including time spent waiting for review |
| Offer interview times | 2 days | Candidate interest, a request for new times or expiry of an unanswered proposal |
| Record attendance or decide next steps | 3 days | End of the latest interview |
| Complete hiring or review an offer outcome | 3 days | Offer acceptance, withdrawal or expiry |
| Pipeline follow-up | Scheduled date | Appears on that date and becomes overdue at midnight Eastern the next day |

Owners handle candidate responses, interviews and decisions. Assigned recruiters can review an application only with the candidate’s consent. A private pipeline task can still appear with an applicant number. A review, private note or stage change does not count as a response. An outstanding invitation or offer waits for the candidate. Deadlines never contact or reject candidates automatically.

Open **Action center → Reminder preferences** to opt into [Quick Apply reminders](docs/notifications.md#quick-apply-reminders). Choose overdue reviews and responses, owner escalations and the Monday summary independently for inbox and email. Daily reminders and escalations also support device opt-in after enabling the corresponding inbox switch.

### Application communication

Open **Recruiting → Applicants** as the listing owner. Use **Message candidate** on one application or select up to 12 eligible applications from the current page. Each candidate gets a separate message on their own receipt. Only the listing owner can read the conversation, even if the applicant shares their resume with a recruiter.

1. Choose a built-in message or save a private one under **Response templates**. Use `{name}`, `{job}` and `{company}` for the candidate’s submitted name, title and company as shown on their receipt. Editing or deleting a template leaves sent messages unchanged.
2. Customize the text, then choose **Preview messages**. Check each recipient and the final wording. The preview expires in 15 minutes. Confirm to send the batch together. If a recipient withdraws or becomes ineligible, the entire batch stops.
3. **Still under consideration** counts as a response. **Request more information** allows one private answer from **Submitted applications**. Until the candidate replies, the owner can still send a final rejection. A reply returns the task to the action center and starts a new response deadline.
4. Interview invitations use the existing scheduling workflow. A rejection closes the application permanently. Pending or accepted offers and active interviews must be handled in their own screens.

Run `php artisan migrate` and `npm run build` when upgrading. Sent messages, answers and saved template bodies use application-key encryption. Notifications link back to the application without copying custom text. Keep the application key and the database backed up together using separate access controls.

### Candidate application timeline

Open **Submitted applications** and select a Quick Apply submission. The top panel shows the current action or outcome. The timeline lists application milestones, shared messages, replies, interview scheduling changes, visible offer versions and decisions, newest first. External applications remain in the private tracker.

Under **Applicants → Message candidate**, the owner can add optional next steps and an expected response date to an update. Everyone in a bulk preview receives the same instructions and date. The date is an estimate in Eastern time. A missed date never changes the application status. The owner's action center targets stay private. After a scheduled interview has ended, the owner can send **Still under consideration** with a new estimate. A new round moves the previous guidance into history.

Run `php artisan migrate` and `npm run build`. The migration starts recording shared Quick Apply scheduling changes. For older interviews the timeline uses existing round records where available. No prior reschedules are inferred. Employer guidance text is encrypted. Private stages, notes, reminders, scorecards, attendance and meeting locations are excluded.

### Employer responsiveness

Open **Analytics → Responsiveness** or use the shortcut in **Action center**. Owners can filter Quick Apply submissions by active company and position. The report defaults to 30 days and also offers 7 and 90 days. Each period includes today in UTC and compares with the previous period of the same length.

- Average review time measures submission to the recorded review for reviewed applications.
- Median first response time measures submission to the first employer update, request for information, interview invitation, application-linked offer or hiring decision. It measures when the employer acted. Delivery and read receipts are not tracked here.
- Response rate divides answered applications by eligible submissions received in the period. Each period uses its own cutoff. Applications withdrawn before a response are excluded from these three metrics. A dash means no qualifying observations.
- **Waiting now** includes older submissions. The daily chart shows the balance still awaiting a first response at the end of each UTC day, with a live balance for today. The first response or withdrawal ends the wait. The other chart tabs count submissions and first responses on their respective event dates.

Under **Admin → Analytics → Responsiveness**, staff with `reports.view` can see platform totals. Comparing named companies or inspecting one company also requires `employers.view`. Companies with the most applicants waiting at least seven days appear first. Reports exclude deleted listings and companies, submissions from previous owners and external applications. Sample listings follow the existing demo environment rules.

Reports use timestamps and grouping IDs. Reviews alone, private recruiting notes, stage changes and reminders do not count as responses. No applicant details or message text appear in the report. These metrics are private.

### Application updates and conversion

The existing scheduler runs `notifications:deliver` every minute. Keep its queue worker running. Candidates can choose email and inbox delivery for Quick Apply confirmations, reviews, interview invitations and decisions in **Notifications → Preferences**. Employers have separate preferences for new applications, withdrawals and replies. Messages link to a private receipt or inbox. They exclude applicant details, files and employer identity.

In **Applicants** or on a linked recruiting pipeline card, the listing owner can choose **Invite to interview** and preview a phone, video or in-person invitation. A final rejection is available separately from Applicants. The candidate can respond once on the receipt. After **I’m interested**, the owner can choose **Schedule interview** on the application. If a meeting is cancelled, use **Reschedule interview** to offer new times. Candidates can also request new times from **Interviews → History**. Candidates need no professional profile, pipeline card or contact request. Scheduling does not grant messaging access. Private recruiting stages and notes do not trigger candidate updates.

### Quick Apply interviews

Run `php artisan migrate` and rebuild assets. Keep the existing scheduler and notification worker running. Offer one to three future times in the agreed interview format. The applicant opens the receipt or **Interviews** to confirm a time, decline or request alternatives. An accepted appointment stays reserved until a replacement is confirmed. Both parties can download a private calendar snapshot and must update downloaded events after changes. Reminder preferences apply to unanswered invitations and confirmed appointments at 24 hours and one hour before the start.

The original listing owner and applicant manage the schedule. Recruiter access to an application does not include its calendar. Confidential listings use the name shown on the receipt. Avoid identifying information in meeting details when confidentiality matters. Expired unanswered offers may be reissued. Cancel an active interview before sending a rejection. Withdrawing cancels the application’s active appointment and ends access. The migration preserves existing contact-based interviews and refuses rollback while application interviews exist.

### Interview availability and self-scheduling

Open **Interviews → Availability** on the app host. Weekly availability is off until saved and enabled. Start with weekday hours, choose a US time zone and set up to two ranges per day. Add dates off, adjust advance notice (default 24 hours) and the minimum gap between appointments (default 15 minutes). The gap also applies to specific proposals when enabled. Conflict checks cover Car Business Jobs interviews and any [connected Google or Outlook calendars](docs/interview-calendars.md).

- On an interested Quick Apply application or accepted pipeline connection, the listing owner can offer specific times or let the candidate book from weekly availability. The latter offers starts at 15-minute intervals over 14 calendar days including today. The full duration must fit. Ambiguous or missing local starts and interviews crossing a daylight saving transition are skipped.
- Only the invited candidate can book. Their enabled hours, dates off, notice and conflicts narrow the choices privately. The interviewer’s calendar is also checked after candidate approval. Participants can change the display zone without changing the booking. Use **Request new times** when no openings fit.
- Open invitations keep their original options and deadline. Availability edits can make those times unavailable. Send a new offer to add times. Disabling the owner’s availability pauses self-scheduling. Existing confirmed appointments stay booked until cancelled or replaced.
- Choosing a time checks external calendars again before locking the participant records and validating the booking. The existing confirmation notifications, action center, application timeline, reminders and calendar downloads apply.

Run `php artisan migrate` and `npm run build` when upgrading. Existing invitations retain their original manual times.

### Interview management

Use **Interviews → Calendar** to browse a month and select a day. The calendar opens in Eastern time. Select another US time zone to group appointments by their local start date. **Upcoming** also shows invitations without a confirmed time and the next five approved assignments.

- Pick a round type when scheduling from an interested Quick Apply submission or an accepted recruiting connection. The owner can save encrypted preparation notes before or after scheduling.
- An owner may propose one additional recruiter from the same company. The candidate must approve that person separately for each round. The recruiter gets a read-only meeting brief once the time is confirmed. Approval can be withdrawn before the start without cancelling the appointment. Access to the brief ends when the appointment ends or the assignment is removed.
- After the appointment ends, open **Attendance** to record **Completed**, **No-show** or **Cancelled**. Only the owner sees that record. Marking a round completed enables **Schedule next round**. A time change or an expired offer keeps the same round number. The owner can correct attendance until someone submits feedback or another round is created.

Run `php artisan migrate` and `npm run build` when upgrading. Existing interviews start at round one without a named recruiter or recorded attendance. The existing reminder scheduler covers approved assignments.

### Interview preparation workspace

Candidates can select **Prepare for interview** from the dashboard, upcoming interviews, interview details or the Quick Apply application timeline. Preparation is free for each scheduled interview, including interviews arranged through accepted contact requests.

- Review the time and time zone, role description, qualifications and your original qualification answers. The workspace includes published employer FAQs and workplace details for the job’s city and state when available. Confidential listings keep the employer private. Unpublished listing edits are excluded.
- Use the checklist for the format, round and qualifications. Enter talking points and notes and select **Save preparation**. To clear a saved entry, remove the text or uncheck the tasks and save again.
- Only the scheduled candidate can open the workspace. Progress and text are encrypted separately from the employer brief and never appear in the employer’s activity, messages or scorecards. A stale tab preserves your unsaved text for copying before you reload.
- Access ends when the interview ends, is cancelled or becomes inaccessible. Rescheduling the same interview retains its preparation. A new interview has its own workspace.

Run `php artisan migrate` and `npm run build` when upgrading.

### Automotive interview practice

Candidates can open **Applications → Interview practice** any time, or choose **Practice questions** in a scheduled interview’s preparation workspace to start with its job category when available. Practice is free and requires no booking.

- Choose a role and topic, then **Apply filters**. A mixed session draws one question from each available topic. Focused sessions include up to three questions. Both favor prompts specific to the selected role. Candidates can also rehearse a single question from the library.
- Practice aloud or write an answer. Open the coaching tip for guidance. Choose **Needs work**, **Getting there** or **Confident** and optionally record what to improve. Save a draft to resume later, or continue to the next question.
- **My sessions** lists drafts and completed sessions. Only the candidate can review or delete their work. Answers, ratings and reflections are encrypted together. The app records no audio and shares no results with employers or staff. Past sessions keep the original prompts. After a booking ends or becomes inaccessible, the candidate can still practice without access to that booking through the session.

Administrators with Help management access can open **Support → Interview questions** to filter the library, create and edit prompts and coaching tips, publish, return questions to draft or delete them. The audit log tracks changes to the library. Run `php artisan migrate` and `npm run build` when upgrading. The migration loads 82 starter questions for 35 automotive roles and shared topics once. Routine seeding leaves staff edits intact.

### Professional accomplishments and answer library

Candidates can open **Applications → Answer library** for free, even without a scheduled interview. Filter entries by type, automotive role and competency.

- Choose **Add accomplishment** to record what you did and the result. Starting from a portfolio project brings over the title, completion month, result and matching profile skills. The project description stays available for reference while you write.
- Choose **New STAR answer** to describe the situation, task, action and result. **Build STAR answer** starts a separate entry from an accomplishment or shows a completed practice response alongside the original question. Check the sample for an example from a service department.
- Each entry can link to one portfolio project, one certification and up to 12 profile skills. These links are private and leave sharing settings unchanged. Removing a linked project or certification keeps the story. Only skills still on your profile appear.
- In practice or interview preparation, open **Use a saved example**, preview the text and append it to your answer or talking points. Save the draft or preparation to keep the copy. Only the story is copied. Editing or deleting the original leaves saved copies intact.

Titles, stories, questions, months and skill selections are encrypted at rest. Employers and staff have no library access. Run `php artisan migrate` and `npm run build` when upgrading.

### Interview questions and follow-up

Before a scheduled round, open **Prepare for interview → Questions to ask the employer**. Add questions about the role, pay, schedule, tools, training or next steps. Edit the suggestions or write your own and select **Save preparation**.

After the scheduled end, open **Interviews → History → Interview follow-up**. The link also appears on interview details and the application timeline for the latest eligible round. Each round has its own private workspace. Access follows the original application or accepted contact and excludes cancelled or declined appointments and expired invitations without a booking. Candidates can reflect without waiting for an employer to record attendance.

- **Private reflection** brings forward your saved questions. Record answers, what went well, what to practice and any agreed next steps. These entries stay separate from employer evaluations and hiring feedback.
- **Thank-you note** offers a brief thank-you, a skill highlight and a shop visit template. Preview and append a template, replace bracketed prompts and copy the message to your preferred email or conversation. You can mark it sent for your records. CarBizJobs never sends the draft.
- **Follow-up reminder** schedules one personal reminder per round at 9 AM in the interview time zone. Choosing today after 9 AM makes it due on the next scheduler run. Save a different date to reschedule, clear it to cancel or mark the follow-up complete. Open items appear under **Action center → Follow-ups**.
- Select **Save follow-up** to keep changes. The questions, reflection and draft are encrypted at rest. Reminders contain no private notes or employer details. **Notifications → Notification preferences → My post-interview follow-ups** controls inbox and email delivery. Existing application follow-up preferences apply until customized. Push is optional per device.

Run `php artisan migrate` and `npm run build` when upgrading. The existing `recruiting:remind` schedule checks every five minutes. Use `php artisan recruiting:remind --dry-run` to count due records without sending.

### Interview readiness

Open **Applications → Interview readiness** in the candidate portal. The next interview card uses the same checklist as the preparation workspace. It also shows whether you saved employer questions and talking points and finished practice for this appointment. If you have no upcoming booking, the card shows your answer library instead.

- **Recommended next steps** link to unfinished preparation, due follow-ups, reflection, focused practice, STAR answers and development tools. Practice suggestions prioritize the topic with the most “Needs work” ratings, then “Getting there”, then topics you haven’t rated. These are self-assessments. They have no effect on employer search, application rankings or hiring decisions.
- **Practice history** shows the five most recent sessions finished in the selected 7, 30 or 90 calendar days, including today, Eastern time. You can resume the latest draft or open all sessions. Confidence is the share of submitted answers marked “Confident” in finished sessions. Each topic shows the previous period’s counts where available. Deleting a session removes its contribution.
- **Outcomes by round** counts accessible bookings that ended in the period, excluding cancelled and declined appointments. A reflection requires at least one written response to a reflection prompt. A later round requires a booking with a higher round number for the same job and application or contact. An initial offer counts once against the latest eligible round that ended before it. A booking alone does not establish attendance.

The report is private to the candidate. It reads existing records on demand and excludes employer scorecards, internal attendance outcomes and the text of your private answers and reflections. No additional migration or scheduled task is required for this report. Run `npm run build` to update the portal styles.

### Interview feedback and scorecards

Open **Interviews → Scorecards** at `/interviews/scorecards` on the app host. **Needs my feedback** lists completed rounds without your submission, including private drafts. The listing owner can also open a scorecard from the completed interview or the latest completed round in Applicants.

1. Rate job skills, relevant experience, problem solving, communication and teamwork on a 1–5 scale. Choose **N/A** for skills you did not assess. Averages exclude those entries.
2. Record strengths, concerns or follow-up notes. Save a private draft at any time. Submission requires a response for each skill, at least one numeric rating, a written example and a recommendation.
3. Confirm **Submit feedback** to finalize your card. The owner can review submitted cards side by side, compare averages by skill and review other completed rounds for the same application or recruiting connection and job.

The owner and the candidate-approved interviewer can each submit one scorecard per completed round. Ratings, recommendations and notes are encrypted together. The interviewer sees only their own review, and their meeting link stays expired. Candidates receive no feedback or notifications. A recommendation never updates the application, pipeline or hiring decision.

### Private job offers

Run `php artisan migrate` and `npm run build` when upgrading. Open **Applicants → Prepare job offer** or choose **Manage job offer** from an eligible pipeline entry or completed interview scorecard. Only the original listing owner can send a letter. Quick Apply works without a candidate profile. A profile-based entry requires an accepted connection with that company.

Choose Standard, Team welcome or Service department and check the company branding, compensation in USD, benefits, schedule, work location and start date. Commission arrangements require plan details. Preview the letter and confirm delivery. For confidential jobs, explicitly approve showing the candidate your name and the company name. Editing a preview leaves any existing offer in place.

Both parties can open **Job offers** at `/offers` on the app host. **Pending** shows only current, unexpired offers. The deadline defaults to one week from today in Eastern time. Choose a US time zone and a deadline before the start date. The offer expires at the next local midnight, even if the scheduler is offline.

The candidate can accept or decline once. The owner can withdraw a pending offer or send a revised version of a pending, withdrawn or expired letter. Each version preserves the terms sent. Accepting or declining ends revisions. A pending or accepted offer prevents a conflicting Quick Apply rejection. Acceptance records a decision and leaves the pipeline, listing and other applicants unchanged.

### Private offer comparison

Candidates can open **Job offers → Compare offers** at `/offers/compare`, start with a letter or use **Compare offers** in the job workspace. Compare up to three options, including an outside offer or a current job. The first option is the baseline. The comparison never sends an employer a message or changes a hiring decision.

- Linked options use the exact pending or accepted letter version, including confirmed hires. A withdrawn, declined, expired, replaced or inaccessible version becomes unavailable. Remove it and add the new version if needed. Removing an option deletes its private estimates and notes only.
- Choose **Edit estimates** to replace the starting assumptions of 40 clock hours per week, 52 weeks per year and no added costs or benefits. Flat-rate pay uses the greater of expected flagged hours and guaranteed weekly hours at the same rate. Enter expected commission separately from annual base pay. Missing flagged hours or commission leaves the estimate incomplete until entered.
- Annual value is estimated gross earnings plus bonuses and benefits, less personal job expenses and commuting costs. Each round trip includes mileage at the entered cost per mile and daily parking or tolls. Value per hour includes time working and commuting. Taxes and overtime premiums are excluded.
- The database stores personal inputs and notes encrypted with the application key. No comparison data goes into public job comparison links. Run `php artisan migrate` and `npm run build` when upgrading.

### Hiring completion

Run `php artisan migrate` and rebuild the frontend when upgrading. The listing owner opens **Job offers → Accepted** and reviews the hire. **Confirm hire** records the decision once, moves the candidate to Hired, clears follow-ups and sends a private confirmation according to notification preferences. The application receipt and **Job offers → Hired** show the result. An active interview needs to end or be cancelled first.

Two independent options start unchecked. **Close this listing** archives a live posting if the owner can unpublish it. **Notify other applicants** shows a count and message preview for eligible Quick Apply submissions to this listing. Confirmation marks these applications Not selected, moves their open cards to Rejected and uses the existing notification queue. A change in the reviewed recipients requires another review before those decisions can be sent.

The manual Hired stage remains available for offline hires and does not send notices or close jobs. A confirmed hire retains its original offer and cannot be moved or removed from the pipeline by routine stage edits. See [recruiting analytics](docs/candidate-profiles.md#recruiting-analytics) for the reporting periods and definitions.

### New hire workspace

Run `php artisan migrate` and rebuild assets. Confirming a hire on an accepted offer creates a private workspace for the listing owner and candidate. The migration adds one for each current, previously confirmed hire without sending notices. Accepting an offer alone or manually moving a pipeline card to Hired leaves onboarding untouched.

Open **Recruiting → New hire workspace** as the employer or **Applications → New hire workspace** as the candidate. On mobile, use **Shortcuts**. You can also open the workspace from a confirmed offer. Filter by **Needs you**, **Waiting**, **Complete** or **Withdrawn**. A hire moves to Complete when start details are confirmed, every assigned task is complete, any shared first-day plan is acknowledged and all questions have answers. From the start date onward, both people must also confirm the start.

1. **Hire confirmed** starts the plan with the date and location from the accepted offer.
2. **Employer shares start details** after checking the date, reporting location and hiring contact. Provide a work email or phone number. Sharing a changed plan reopens candidate review.
3. **Candidate confirms details** or requests a correction to the date, location or contact. A correction returns the next step to the employer. Confirmation records review of the plan only. It leaves offer terms unchanged and does not establish that the employee started work.

The same visibility checks as private offers apply. Hiring team access alone does not grant access. Shared details are encrypted at rest. The scheduler uses an indexed UTC timestamp for midnight on the local start date. Changes use existing job offer notification preferences and omit contact and reporting details from notices. Keep employee records, payroll, banking and tax information in your HR system.

### Onboarding checklists

Open **New hire workspace → Checklist templates** as the owner of an approved company. Choose the company, then start with a blank template or customize the dealership, sales, service, technician or parts starter. A company-wide template works across departments. Department templates are available for jobs in the corresponding department only.

- Give each task a distinct title, assign it to the employer or candidate, and set the number of calendar days from the start date. A value of −2 means two days before, 0 means the start day and 3 means three days after. Each template holds up to 20 tasks.
- Open a confirmed hire and choose **Use template**. Review the assignments and dates, then confirm **Apply template**. Reuse several templates if needed. Matching titles are skipped, including completed tasks. Editing or deleting a template leaves existing tasks intact.
- Use **Add task** for an individual assignment with a calendar date. The listing owner can edit, reassign and remove open tasks. Each hire can have up to 60 tasks. Deadlines can fall up to 90 days before or after the start date.
- The listing owner and candidate both see the checklist. Only the assignee can complete or reopen their tasks. Outstanding dates follow changes to the start date in the offer’s time zone. Completed tasks retain their original deadlines until reopened.
- **Needs you** includes assignments and pending start plan actions. The workspace shows the next due date and flags overdue tasks. Progress counts the three start steps, each checklist item, the first-day plan once added and each first-day question. A completed checklist does not confirm attendance.

Task titles and saved template items are encrypted at rest. Use general template names. Keep employee records, credentials and payment information out of the checklist.

### First-day preparation

Open a confirmed hire in **New hire workspace**. The listing owner can select **First-day plan → Prepare first-day plan** after sharing start details. Enter arrival and end times in the offer’s time zone, arrival instructions and the day’s schedule. For overnight shifts, select **Shift ends the next day**. Add dress requirements, tools to bring and equipment the company provides as needed.

- The candidate can review the plan immediately and acknowledge it after confirming start details. Acknowledgment records that the candidate has read the plan. Attendance is separate.
- Sharing a changed plan requires a fresh acknowledgment. Changing start details or requesting a correction hides the previous instructions and pauses calendar downloads until the employer reviews and shares the plan again.
- **Add to calendar (.ics)** downloads the current shift with the job title, company, reporting location and a link to the private workspace. Import it again after changes. A downloaded file does not sync automatically.
- **Questions** is available even before the schedule is shared. Candidates can ask about logistics and the listing owner can answer each question once. Outstanding replies and acknowledgments appear under **Needs you** for the responsible person.
- Instructions, questions and answers are encrypted at rest. Notices use job offer preferences and direct the recipient to the workspace without quoting private content.

### Automated onboarding reminders

In **Notifications → Preferences**, choose inbox and email for **New hire start dates, checklists and first-day reminders**. Both channels initially follow your job offer preferences. Device push is optional. Each person receives at most one scheduled reminder per hire per local day.

- The listing owner and candidate get a reminder one week and one day before the start. If details still need review, the reminder identifies the next step. Candidates receive reminders only after the owner shares details, and a correction request pauses their reminders until the owner reshares.
- Only the person responsible for an open task receives reminders a day before its deadline, on the deadline and two and seven days later.
- Once the candidate has confirmed start details, **First-day confirmation** opens at midnight on the start date in the job’s time zone. Each person gets a prompt that day and two days later if they have yet to confirm. The dashboard shows both responses under the hire.
- Select **Confirm I started** or **Confirm new hire started** only after work begins. Each participant can undo their own confirmation. The timestamps show when each person responded. Nothing automatically records attendance. Changing the start date resets both responses.

The hourly scheduler checks from 9 a.m. until 6 p.m. in the job’s time zone. Use `php artisan hires:remind --dry-run` to count new notices without sending. See [notification operations](docs/notifications.md) for delivery and monitoring.

### Hiring outcomes and analytics

Run `php artisan migrate` and rebuild the assets. Open **New hire workspace → Hiring outcomes** or **Analytics → Recruiting**. The company, position and reporting period filters apply. Only the listing owner sees private offer and placement metrics. Shared team access does not grant access to another person’s offers.

- **Confirmed starts** counts starts dated in the selected period once both people confirm the agreed date. The report uses the UTC instant of midnight on that date in the job’s time zone. Correct a changed date in start details before confirming. Changing the date resets both confirmations and follow-ups.
- **Avg. acceptance to start** uses local calendar days from acceptance to the confirmed start date. Late responses do not extend the interval. A same-day start counts as zero. Missing acceptance dates and negative intervals are excluded from the average.
- **Candidate withdrawals** counts pre-start withdrawals recorded in the period. In the workspace, the candidate can choose **Withdraw before starting** until either person confirms the start. Confirmation closes onboarding permanently, stops reminders and leaves the accepted letter and hire history intact. It does not reopen a listing or change decisions for other applicants.
- **Offer to start** divides confirmed starts by all offers first sent in the period. Each person counts once per position, including revised letters. Accepted offers are split into confirmed starts, withdrawals and outstanding starts. Recent periods may include future start dates.
- **Optional follow-ups** open after both people confirm the start. Each person can request a private reminder for day 7 or day 30 in advance. On or after each date either person can share **Going well** or **Let’s talk** once. Responses are encrypted and visible only to both participants. Skipping a follow-up leaves progress unchanged. Follow-ups do not establish continued employment.

### Quick Apply analytics

Under **Analytics → Quick Apply**, applications received counts submissions in the selected period, including later withdrawals. Rates use tracked sessions from deployment forward. Each session counts once per job in the period. Conversion measures an on-site job view followed by submission. Completion measures a form open followed by submission. Both events must occur during the selected period in the same session. Incomplete starts can include device changes and applications finished outside the period. Off-site applications are excluded. A dash indicates no eligible views or starts.

## Screening and hiring decision analytics

Open **Analytics → Screening** at `/analytics/screening` on the app host or follow **Screening analytics** from Finalists. Owners of approved companies can select a company, position and the last 7, 30 or 90 UTC calendar days, including today. The report follows the company's advanced analytics entitlement. A hiring team seat alone does not grant access.

- **Screening completion** measures Quick Apply forms with screening questions or qualification prompts. Each tracked browser session counts once per job in the period. A later screened submission in the same session completes the form, even when optional prompts are skipped. A start with no matching submission is pending for 24 hours from the latest tracked open, then counts as estimated abandonment. Switching devices, sessions or reporting windows can split a start and submission. Both rates use all screened starts.
- **Application to interview** counts available Quick Apply submissions received in the period with at least one linked, completed interview for that job. Canceled interviews and repeat rounds add nothing. Withdrawn applications are excluded. Compare the form types and select a position to see its breakdown. Differences may reflect the applicant pool or job requirements.
- **Time in stage** follows pipeline entries created during the period. Each completed visit contributes to average stay. Average age measures time since the current stage began.
- **Finalist to hire** follows visible finalists first nominated in the period. A confirmed hire must match the owner, candidate and position and occur on or after nomination. Selection, offer acceptance and moving a card to Hired do not qualify on their own. Reopening keeps the original nomination date. The current decision counts once and evaluation totals include all rounds except canceled requests.

Run `php artisan migrate` and rebuild assets before deployment. The new flags record whether the form had screening at open and submission. Existing events have no flag and are excluded from form tracking. Older applications still count in overall conversion and appear under **Unknown**. A dash indicates no eligible denominator. The report uses aggregate counts and timing without reading applicant responses, review text or decision reasons. Viewing it makes no hiring decisions or changes to applicant status.

## Finalists and hiring decisions

Go to **Recruiting → Finalists** on the app host. Listing owners can choose **Add to finalists** from an expanded application, pipeline card, candidate record or comparison. Each person has one review per owner and job. A separate position has its own history. Adding a finalist has no effect on the application status or pipeline stage.

- Filter by position, decision status, outstanding evaluations or **Awaiting my evaluation**. Use **Compare** to examine two to four people for a single opening.
- Open a review and select **Request evaluation**. Choose yourself or an authorized recruiter and set a deadline. A sourced card requires current team editing access. A Quick Apply submission also requires the candidate’s consent and current assignment to that recruiter. Assigning a review never grants access to the underlying record.
- Reviewers use the candidate record for context. They recommend advancing, discussing further or passing, with supporting evidence. The reviewer and owner can read that submission. Feedback is final once submitted. The owner sees the current round’s totals, individual recommendations, outstanding requests and earlier rounds. Side-by-side comparison shows owners the current round’s totals without including private feedback or reasons.
- **Hiring team** notification preferences control requests, reminders and completion notices. The existing `recruiting:remind` schedule checks every five minutes and sends one reminder for an outstanding evaluation starting at 9 AM Eastern on its due date. It rechecks access and skips completed or cancelled requests. Use `php artisan recruiting:remind --dry-run` to count due work.
- Only the owner records decisions. A hold keeps the current round open. Selection for an offer, a pass or removal ends the round and cancels outstanding requests. Reopening starts a new round. Decision reasons and evaluation text are encrypted. The decision history is private to the owner.
- **Prepare job offer** opens the existing offer workflow when the owner has contact access. Existing offers open for review. Decisions never automatically send messages, reject applicants or confirm hires.

Deploy with `php artisan migrate` and `npm run build`. No extra scheduler process is needed.

## Applicant comparison

In **Applicants** or **Recruiting pipeline** (board or list), select **Compare** on two to four people for one job listing, then open **Compare (2–4)**. Use **Differences only** to hide identical rows. Select a name to open the candidate record. Removing someone here only changes your selection.

- The session stores record IDs per viewer. Selection survives filtering and pagination. Each request checks current access, including withdrawal, consent, company access and recruiter assignment. Selections are independent of bulk messaging and never mark submissions reviewed or change hiring stages.
- Quick Apply answers align by the submitted question text. Shared profile skills, visible work history and current credentials supplement the submission. An unlisted profile requires an accessible pipeline connection for profile details. Existing applicant badges follow their own visibility rules.
- Interview averages include submitted, authorized ratings only. Zero means unassessed. The listing owner sees submitted feedback and an approved interviewer sees only their own. Hiring team evaluations show each reviewer's latest recommendation. Missing information carries no penalty and the platform makes no hiring decision.

## Employer applicant management

Open **Candidate record** from Applicants, Recruiting pipeline or Candidate shortlists to see job-specific actions, documents, consent and history. See [Candidate recruiting record](docs/candidate-profiles.md#candidate-recruiting-record) for visibility and company boundaries.

Select [Activity timeline](docs/candidate-profiles.md#recruiting-activity-timeline) to filter recruiting events by type and sort them by date. Company conversations are labeled separately from job-specific events. The pipeline Activity dialog links directly to the timeline.

Open [Team](docs/candidate-profiles.md#hiring-team-collaboration) on a position card to share notes, mention teammates, assign tasks and submit evaluations. Your assigned work appears in **Action center → Team tasks**.

Run `php artisan migrate` and rebuild assets for the [guided recruiting workflow](docs/candidate-profiles.md#guided-recruiting-workflow). The record recommends a next step and displays recorded progress. Automatic stage updates are off until the owner enables them for a specific card.

Run `php artisan migrate` and rebuild assets. Use **Applicants** at `/applicants` on the app host or **Manage applicants** on a listing. Filter by job, review status, assignment, pipeline membership or resume. Search compares authorized, decrypted snapshots in batches, using the submitted name and email without a plaintext index. Narrow the job filter for large inboxes.

Only the listing owner can link an application to the pipeline and manage its recruiter assignment. The recruiter must have an accepted recruiter seat for that company and current application editing privileges. A new card works even without a professional profile. Linking a previously sourced candidate keeps their existing stage and history and applies the selected assignment. Marking an application reviewed is independent of its stage.

Without candidate consent the assignee can still manage a numbered card. Independently shared profiles remain subject to their own visibility settings. Reassignment, removal and withdrawal end the previous recruiter's application access. Withdrawal removes an application-only card or unlinks the application from an existing sourced card. Downloaded copies cannot be recalled.

## Candidate certifications

Open **Profile & resumes → Certifications** at `/certifications` on the app host. Candidates can track self-reported ASE and manufacturer credentials, use them for private job matching and choose who sees each name. Saving a file never submits it for review. Candidates can select **Request review** for a current ASE entry with a saved document, consent to staff inspection and withdraw a pending request. Once approved, use **Show badge** to share a [Document reviewed badge](docs/candidate-profiles.md#credential-badges-and-employer-search) with the selected audience. Badges start hidden. See [certification visibility and storage](docs/candidate-profiles.md#certifications) and [renewal reminders](docs/notifications.md#certification-renewals).

Use **Submit renewal** to replace ASE proof and request a new review. Candidates can correct and resubmit evidence, appeal an unchanged decline once and open **Review history**. See [expiration, renewals and appeals](docs/candidate-profiles.md#expiration-renewals-and-appeals).

Staff with `certifications.review` and admin access use **Moderation → Certification reviews**. See the [administrator review queue](docs/candidate-profiles.md#administrator-review-queue) for consent checks, decision history and audit logging.

Open **Analytics → Verification** on the admin host for [verification analytics](docs/candidate-profiles.md#verification-analytics). Staff with `reports.view` can compare review volume, decisions, turnaround, participation and employer engagement. Run `php artisan migrate` before deploying. Employer activity measurement starts with the migration.

## Professional resume builder

After updating, run `php artisan migrate`, `npm ci` and `npm run build`. Verified candidates can use **Profile & resumes → Resume builder** at `/resumes/builder` for free.

- Start from a blank draft or use **Import from profile**. Review each item before copying. Choices include private work history, school details, skills, current certifications and saved accomplishments. Importing copies text once. Future profile changes and certification expirations do not update a draft. Evidence, STAR answers and private notes stay out of the import.
- Add contact information, a summary, experience, qualifications, education and accomplishments. Each of the three repeatable sections supports 12 entries. **Save draft** keeps the selected version encrypted. A stale tab cannot overwrite or delete a newer save.
- Choose Modern, Classic or Compact and check the live preview. On narrow screens use **Preview** to switch views. **Download PDF** renders the current editor contents locally in the browser using pdfmake and its bundled fonts. Final pagination appears in the PDF.
- Choose **Save to library** to make a PDF available for applications. **Download PDF** saves a copy on your device.

## Resume management and customization

Run `php artisan migrate` and rebuild assets. Earlier drafts open as **My resume** with the original section order.

- **Profile & resumes → My resumes** lists up to ten editable versions separately from the five application files. Choose **New version** or **Duplicate** a saved version, then change the version name to match the role. Copies include hidden entries and layout choices. Each copy starts without a linked PDF.
- Choose **Sections** to move a section up or down, hide it without losing text, or restore the original layout. Your name and contact details stay at the top. The preview, download and library PDF use the same visible sections and order.
- **Save to library** saves the version and adds its PDF to your private files. The first file becomes the default. Choose **Make this my default resume** when saving another PDF or **Make default** on a saved file. Quick Apply preselects the default and lets you change it before submitting.
- Draft edits leave the saved file alone until you confirm **Update library PDF**. Replacing the file ends access through existing general applications. Quick Apply retains the submitted copy. Deleting the draft keeps its PDF. Deleting or manually replacing the PDF leaves the draft available. Uploaded Word and PDF files stay file-based and can be renamed or replaced.

## Job-specific resume matching

Open **Profile & resumes → Resume match** or choose **Match a job** beside a version or file in **My resumes**. Search direct or partner openings and optionally limit results to saved jobs. **Match my resume** on a listing or saved job starts with that opening. Quick Apply opens the comparison in a new tab with the selected file.

- Compare the visible sections of an editable version, a library PDF linked to its unchanged version, or the available text preview of a Word document. For other files, including a PDF whose draft has since changed, paste up to 50,000 characters for a one-time comparison. The app does not save pasted text.
- Review required and preferred qualifications separately. A mention means the phrase appears in the resume. Check alternate wording, dates and qualifications yourself. The additional terms come from the job description, shop specialties and vehicle brands. The comparison is private and has no effect on hiring decisions or application answers.
- Suggestions draw on profile skills, current certifications enabled for matching and up to three relevant accomplishments from the candidate’s library. Each suggestion explains the connection to the role. STAR answers, private reference notes and evidence files stay out of suggestions.
- For an editable version, choose **Edit for this job → Review suggestions** to preview and copy selected entries. Check hidden sections before importing. **Save draft** and **Check saved version** refresh the comparison. Updating a library PDF remains a separate step.

## Cover letter builder

Run `php artisan migrate` and rebuild assets. Open **Profile & resumes → Cover letters → New cover letter**, or choose **Write cover letter** on a listing, saved job, Resume match or Quick Apply. Starting from a listing fills in the job title and public employer name. A confidential listing leaves the company field blank.

- Start from scratch or choose service technician, service advisor, vehicle sales, parts and inventory, collision repair or apprentice. Templates fill empty openings and closings. Use the prompt to describe your own experience and check the live preview.
- **Save draft** stores up to 30 private letters per candidate. Labels, job links and content are encrypted. Stale tabs cannot overwrite or delete newer revisions. Closing a listing leaves existing drafts available.
- **Make a copy** starts a separate letter without a listing link. **Reuse a paragraph** lets you preview and append an individual paragraph or a whole section from another draft. Review names and job details after copying.
- **Download PDF** creates a file in your browser with a dated heading. It uses current edits without saving the draft. Add your name and relevant experience before exporting or using a saved letter in Quick Apply.
- In Quick Apply, **Write cover letter** opens a new tab. Save the letter and return to the application. **Choose saved letter** refreshes the list, previews your selection and warns when job details differ. Confirm the text you want to copy, edit it if needed and review the application before consenting to submit. Quick Apply accepts up to 4,000 characters and retains its own encrypted copy. The PDF, private draft name and other drafts stay out of the application.

## Application readiness and performance insights

Run `php artisan migrate` and rebuild assets. Candidates can open **Applications → Application readiness** at `/applications/readiness` or follow the link from Job search insights or Submitted applications.

- Quick Apply checks for a selected resume or experience summary and complete required screening answers. Jump to missing details before review. A newer editable draft triggers a reminder to check the selected PDF. Cover letters and qualification answers remain optional. Review and consent are still required to submit.
- Choose the past 7, 30 or 90 calendar days in Eastern time, including today. Results cover the signed-in candidate’s Quick Apply submissions during that period. External applications, general applications and tracker entries are excluded.
- An employer update, interview invitation, offer or decision counts as a response. Views are excluded. Applications withdrawn before a response leave the response denominator. Interview invitation, booking and cover letter rates use all submissions. Each outcome counts once per application through withdrawal or the present. Bookings count a shared confirmation even if later canceled and say nothing about attendance.
- New submissions keep encrypted, candidate-only details about the submitted file version, letter use and self-reported qualification gaps. Changing a label keeps the same version and the report uses its most recent submitted label in the period. Replacing a file starts a new version. Removing it from the library preserves submitted history. Older files without a version appear under **Earlier attachments**. Summary-only submissions have a separate row.
- Compare counts alongside percentages, especially for small samples. Jobs and timing also affect results. Any nonblank letter counts, whether typed or copied. Recommendations link to resume tools, career development, interview practice or cover letters. A blank qualification answer never counts as a skill gap.

## Candidate resumes

Run `php artisan migrate` and rebuild assets. Enable PHP ZIP and XMLReader for Word uploads. Set PHP and web server upload limits to allow a 5 MB file plus form data. Verified candidates can store up to five resumes at `/resumes` on the app host. The first upload becomes the default. Deleting the default promotes the most recently uploaded remaining document.

The library is private to its owner, including when a profile is public. Quick Apply preselects the default resume and lets the candidate switch files or omit the attachment. Submitting creates an independent encrypted copy under `resumes/{user}/submitted/`. Replacing or removing a library document leaves Quick Apply receipts intact and ends access through general applications. Withdrawal revokes the employer's access to the stored copy. Account deletion removes both the library and submitted copies. PDFs open in the preview dialog, DOCX files have a plain text preview when available and older DOC files require a download. File type checks do not scan for malware.

Back up the private local disk's `resumes/` directory together with the database and preserve the application encryption key. Multiple app servers must share this storage. Allow storage for one additional file per application with an attachment.

## Candidate job search workspace

Open **Applications → Job workspace** on the app host at `/applications/board`, or choose **Job workspace** in mobile shortcuts. After updating, run `php artisan migrate` and `npm run build`.

The board combines the private tracker and Quick Apply receipts. A saved listing and its submission share one card. Quick Apply receipts without a tracker entry or with an untouched bookmark follow the application’s progress automatically. Opening the board creates no records. Editing a Quick Apply card saves a private stage and keeps the employer’s status and timeline separate. Moving a card to Hired never records a hire with the employer.

Drag a card or choose **Edit** to change stage, priority, private notes or follow-up date. Use **Add outside job** for opportunities found elsewhere. Outside titles, companies and notes are encrypted with the application key. Cards are sorted by priority, earliest follow-up and recent activity. **Due now** includes today and overdue follow-ups in Eastern time. They also appear in the candidate action center. Rejected and archived cards move to **Closed** and lose their reminders. Edit a closed card to reopen it.

## Personal job search insights

Candidates with application access can open **Applications → Job search insights** at `/applications/insights`. Choose 7, 30 (default) or 90 days through today, or the last completed Monday–Sunday week. Dates use America/New_York.

- Quick Apply results count submissions sent in the selected period, with outcomes measured through its end. A first employer message, invitation, linked offer or decision counts as a response. A review alone does not. The response rate excludes withdrawals before a reply. Median time uses answered applications only.
- Interview invitation and offer rates divide distinct applications reaching that milestone by all Quick Apply submissions in the period. A second round or a revised offer cannot raise either rate.
- Daily activity compares event dates with the preceding period, including first replies on older applications. Other applications use the private tracker’s applied date and exclude cards linked to Quick Apply by receipt or listing. Private stage changes and offer comparison drafts never count as employer actions.
- [Weekly job search summaries](docs/notifications.md#weekly-job-search-summary) are optional. The page works without notifications.

## Verified candidate feedback

Open **Applications → Hiring feedback** or choose **Rate experience** on an eligible submitted application or past interview. Participation is voluntary. A verified candidate with application viewing and updating permissions can rate each job once, including when several interview rounds and a final decision overlap.

- A final Quick Apply decision (hire or rejection), a completed confirmed interview through Quick Apply or an accepted recruiting connection, or a confirmed hire on an accepted offer qualifies. Scheduling alone, cancelled appointments, no-shows, tracker entries and external clicks do not qualify.
- The company must be active and named. A subscription or verified business badge is unnecessary. The system checks the original relationship again at submission. It excludes confidential jobs, withdrawn applications, the candidate’s own companies and companies where the candidate holds a hiring team seat.
- Rate the overall process, communication, professionalism and listing accuracy from 1 to 5. Choose **I don’t have enough information** if you cannot assess accuracy. An interview rating appears only with a qualifying interview. Choose up to three optional improvements and confirm consent to send.
- **Submitted** shows participation for jobs that remain eligible. Anonymous answers cannot be retrieved, edited or withdrawn. The employer receives no notice. Sharing scores in a company summary requires a separate opt-in. Existing private feedback stays private. Use **Trust & Safety** to report fraud separately.

Deploy the new migration with `php artisan migrate` and rebuild the assets. See [security and privacy](docs/security-and-privacy.md#retention-and-account-deletion) for the separation of participation receipts and anonymous responses.

## Employer reputation profiles

Candidates can opt in to **Company ratings** when submitting verified hiring feedback. The checkbox starts unchecked. The first contribution per candidate and company counts toward the public summary. Later feedback on other jobs remains private. Improvement selections remain private unless the candidate also opts in to anonymous topic counts.

- **Admin → Job board → Companies → Review hiring ratings** shows summaries ready to publish. Staff with company view and update permissions can publish, put all ratings on hold or lift a hold. A hold hides the summary in both public locations. Lifting it restores only previously approved results. New scores still need approval.
- **Companies** links the overall rating and count to **Candidate hiring ratings** on the career page. The panel shows the one-to-five-star distribution, communication, professionalism, job description accuracy and interview scores. The overall score averages the overall question alone.
- Each new group of ten distinct contributors prepares a summary. Each category uses only complete groups of ten numeric answers, so category counts can differ. Starting with the second group, history shows up to six consecutive groups of ten, with the month range and average for each. A missing score means there is too little data to publish.
- Ratings are independent of paid plans and business verification. They are hidden for inactive companies, inactive owners or a change in company name or ownership. The public directory still requires a visible opening.

Run `php artisan migrate` and rebuild the frontend. No private feedback is backfilled.

## Employer responses and improvement recommendations

Open **Companies & teams → Companies → Hiring ratings** on an active company. Only the owner with company view and update access can use this workspace. No subscription is required.

- Published category scores below 4 out of 5 prompt specific suggestions. A recurring theme requires ten distinct candidates who also opted in to sharing the same improvement topic. Topics refresh with approved rating summaries. The owner sees guidance without individual answers, identities or topic counts. Earlier private suggestions stay private.
- The owner can submit a public statement about the company’s hiring process. Use 30–800 characters and omit personal details, contact information, markup and links. An edited reply needs approval again. The current public reply remains visible during review. The owner can withdraw a draft or remove the public reply independently.
- Staff use **Companies → Review hiring ratings → Employer responses** to approve a reply or request changes with a private explanation. Check for retaliation, identification of applicants and requests for private contact. The owner can see the review status on the company card and revise the response in Hiring ratings.
- Each approved response appears with its publication date and the number of ratings it addressed. Staff can remove a response from **Published** without hiding the scores. A hold hides both ratings and response.

Run `php artisan migrate` and rebuild the frontend. There is no change to existing published scores or feedback consent.

## Hiring review moderation and candidate protection

- Candidates can choose **Report a concern** from Hiring feedback before or after responding. Visitors can use **Report a ratings concern** on a public company summary. Reporting requires a verified account, and no rating is needed. The statement belongs to a private case. It does not identify the author of any anonymous rating.
- Direct messages and application updates warn about possible pressure to give, disclose or change a rating. Report the specific message for **Hiring feedback pressure or retaliation** to preserve it in the existing message moderation workflow. Employer replies are screened for threatening language and unsafe requests at submission and approval.
- Active company owners can open **Companies → Hiring ratings → Dispute hiring ratings** to challenge accuracy, company attribution or a moderation decision. They can only see cases they filed.
- **My disputes & appeals → Hiring ratings cases** shows decisions and allows one appeal per case. A different staff member reviews the appeal. Avoid personal identifiers and individual answers in statements.
- Staff open **Companies → Review hiring ratings → Reports & disputes**. The queue requires company view and update access and user view and moderation access. It prioritizes threats and privacy risks. Check the saved summary and reply, explain the decision to the requester and choose a finding or an available action. Putting ratings on hold hides the summary and response. Removing the response leaves scores intact. A dispute can lift the original hold when no other open cases remain. Changed content needs a fresh review.
- A completed group with at least 90% identical one-star or five-star overall ratings, or an overall average moving at least 1.5 points from its published value, prompts investigation. These checks do not establish fraud. Publishing a flagged summary or releasing content with an open case requires a staff audit note. Reports alone never remove ratings. Staff cannot edit individual feedback or identify who left a rating.

Run `php artisan migrate` before serving the updated pages. No backfill of private responses is required. Group checks start with the first complete group collected under these rules.

## Reputation analytics and improvement plans

Open **Employer → Analytics → Reputation** or **Companies → Hiring ratings → Reputation analytics**. Each active company owner with company view and update access can use this report on any plan. Switch companies to review overall, communication, professionalism, listing accuracy and interview ratings across positions.

- Scores use the latest staff-approved summary. Each category updates in groups of ten numeric ratings from distinct candidates. Interview experience uses eligible completed interviews. Change compares cumulative averages when a category gains a new approved group. The overall chart shows up to six separate groups of ten.
- Each public career page contributes an approved category average. We average those scores per owner and take the median across at least five other owners. All companies owned by the viewer are excluded. Each category uses the same business type when possible, then the labeled platform-wide group. Smaller samples show **Too few peers**. Gap is the company score minus the displayed median.
- Under **Improvement plans**, choose a published category, a target equal to or above its current score, a future review date and a specific action. The report flags due dates. Only one plan per category can be active. Complete or stop a plan to freeze the latest approved result. The ten most recently closed plans stay visible. A target requires new published ratings to count as met. Earlier feedback may be included, so score changes cannot establish causation.

**Admin → Analytics → Reputation** compares publication, moderation and improvement activity for 7, 30 or 90 UTC calendar days with the preceding period. Queues, response coverage, benchmark medians and score movement show the latest state across all dates. Staff see totals without plan text or individual feedback.

Run `php artisan migrate` and `npm run build`. Existing approved ratings remain available. Changes appear after the next approval with additional ratings in that category.

## Candidate application tracker

Run `php artisan migrate` and restart the queue workers. Existing bookmarks start as Saved on the app host at `/applications`. The migration adds the update permission to the existing candidate role. A full role reset is unnecessary.

Verified candidates can start tracking from a direct or stored partner listing without bookmarking it. Only the candidate confirms an application. Opening an external link leaves their status unchanged. Tracking never submits or withdraws an application with an employer. The active view includes Saved, Applied, Interviewing, Offer and Hired. Rejected and Archived entries remain accessible through their status filters.

Unbookmarking removes an untouched Saved entry. Once a candidate edits the record, it survives unbookmarking and listing removal. Deleting a tracker entry leaves the bookmark in place. The tracker uses only currently visible job details. Private labels and notes are encrypted with the app key, so candidates can name a job for future reference without retaining provider data. Preserve the key when deploying or restoring a backup.

## Following employers

Verified candidates can follow a company from the directory, its public profile or a named direct job. Manage follows at `/following` on the app host. The dashboard shows the three most recent follows. Weekly checks are the default. Candidates can switch to instant or daily checks, set a local time for daily and weekly updates, pause an individual employer or unfollow it. Notification preferences control inbox and email separately from saved searches.

Run `php artisan migrate` and restart the queue workers before accepting follows. The existing `jobs:alerts` schedule handles both types of subscription. See [notification operations](docs/notifications.md) for delivery and rollback details.

## Saved jobs and email alerts

Verified candidates can bookmark public direct and imported listings and revisit them from the dashboard or `/saved-jobs` on the app host. An unavailable job stays removable without revealing its previous details. Create an instant, daily or weekly alert from a board search, or visit `/job-alerts` to edit, test, pause, resume or delete an alert. Weekly is the default. The live preview counts currently eligible listings before you save. A confirmed test email goes only to the verified account address and includes up to ten current matches. It works even if there are no matches or regular delivery is off. Tests leave delivery settings, statistics and duplicate checks unchanged.

Run `php artisan migrate` and configure the mail transport and public, app and admin URLs. Keep Horizon and the Laravel scheduler running. The scheduler checks for due alerts every minute. Use `php artisan jobs:alerts --dry-run` to count due alerts without queueing messages. The normal `jobs:alerts` command queues due checks and can send real mail. Use a local mail catcher during development.

Instant alerts group new matches at the next minute check. Imports become eligible after they reach the board. Daily and weekly alerts accept a preferred local time in a US time zone. The first daily check uses the next occurrence of that time, and weekly checks begin on the same weekday next week. Leaving the time blank keeps automatic delivery one day or one week after creation. Changing the search or resuming resets the window. Only new matches trigger a notification. When email is enabled, the digest includes up to ten listings, direct jobs first. The full search opens on the board. Alerts use stored results from The Jobs API and USAJOBS without requesting fresh data. Live searches are excluded. Test environments also include direct sample jobs. Enable `PARTNER_FEED_ALERTS=true` only for an approved feed that allows email distribution. Each signed unsubscribe link opens a confirmation page and pauses one alert.

Email verification, password resets and job alerts share the header, footer and mobile styles under `resources/views/vendor/mail/html`. Message content lives under `resources/views/mail`. Run `php artisan test --filter=JobAlertTest` and `php artisan test --filter=CandidateTest` to exercise rendering and delivery rules without sending mail. View alert activity under **Admin → Analytics → Job alerts**. See [notification operations](docs/notifications.md) for attribution limits.

## Public board and test environments

The homepage uses checkbox menus with draft selections. Apply commits the choices and Cancel discards them. Find jobs opens the full `/jobs` sidebar with the same search. Each active department has its own full board, such as `/jobs/department/sales`. Extra filters stay in the query string. Searches across multiple departments use `/jobs`. Within a department, employment type, workplace or state filter, any selected option can match. Different groups narrow the results together. Counts include featured, direct and eligible partner jobs once, and exclude the options selected within the group being counted.

Search terms match across job titles, summaries, descriptions, cities, state codes, categories and public employer names. Direct jobs also match required and preferred certifications, skills, equipment, vehicle brands and specialties. Use the pay filter to find jobs with numeric pay or a minimum starting rate in the selected unit. Hourly and annual amounts are kept separate. URLs preserve search and filter choices, for example `/jobs?department=service,technicians&states=CA,CO`.

ZIP codes and unambiguous cities use a 25-mile radius by default. Choose **Any distance** (`radius=any`) to see jobs nationwide while keeping mileage and Nearest sorting for recognized origins. Explicit state and other filters still apply. Alerts created from this search retain the same distance choice. Distance is straight-line between ZIP coordinates, using the mean ZIP position for a city. Nearest sorts by distance within each listing section before pagination. Jobs with a matching city and no ZIP follow the measured results. Choose Exact for the entered ZIP or city. Add a state to disambiguate cities. State searches include eligible remote jobs. The board rechecks visibility before recording a click and redirecting to the employer or provider.

### Advanced job filters

Choose **More filters** on the homepage or jobs board. Apply updates the results and shareable URL. Reset clears the advanced selections when you apply, leaving the basic search intact. Use **Get alerts for this search** to carry the same criteria into the alert editor, live preview and subsequent deliveries.

- Experience caps the years required. Selecting zero requires an explicit entry-level listing. Guaranteed weekly hours sets a minimum.
- Jobs must list every selected certification type and benefit. Search for a specific credential such as A6 in the keyword field.
- Each of pay structure, work schedule and weekend availability accepts any selected option within that group. A minimum hourly pay filter still excludes flat-rate jobs.
- A missing detail cannot satisfy a selected requirement. Imported partner jobs can match a supplied pay structure. Live partner searches do not support these advanced criteria.

On an existing local demo board, run `php artisan jobs:demo --details-only` to fill blank examples without refreshing dates, promotions or applications. Try `/jobs?experience=0&benefits=paid_training`, `/jobs?certifications=ase&hours=35` or `/jobs?weekends=none&benefits=sign_on_bonus`.

### Comparing jobs

Choose **Compare** on up to three live direct or stored partner listings. Start from results, a job preview or a listing page. Candidates can also choose from saved jobs and recommendations. Open **Compare jobs** in the selection bar to view `/jobs/compare`. On small screens swipe across the table. **Show differences only** hides matching details.

Selections last for the current session. Removing or clearing them leaves bookmarks and applications intact. The board rechecks availability when selections change and when you open the table. It keeps confidential employers anonymous and shows personal matches only to the candidate.

Use **Distance from** to change the starting ZIP or city for this comparison without editing search preferences. Distances use straight-line ZIP estimates even outside the original search radius. A dash indicates missing information. Save and apply use the existing candidate permissions and application options.

### Automotive career paths

Open [Career paths](/career-paths) from the board, a job listing, the salary guide or the candidate sidebar. Search by department, role or credential. A link such as `/career-paths/technicians#automotive-technician` opens one role directly. Experience and training are editorial suggestions. Check the [ASE test series](https://ase.com/tests/ase-certification-test-series/) and [experience requirements](https://ase.com/tests/work-experience/) for current credential details.

Edit `config/career-paths.php` to maintain the guides. Each department key matches a taxonomy slug. Keep role anchors unique across guides and use those anchors for suggested next positions. Each role maps to its own category slug unless it specifies a different `category`. Multiple positions can share a category, its job search and its national salary ranges. Inactive categories and departments drop out of guides and next steps. Only active guides and the unfiltered directory qualify for the public sitemap. No career choices are saved to a candidate account.

### Training and education

Open [Training & education](/training) from the public footer or candidate sidebar. The job board carries over a selected category and city or ZIP search. Career guides and skills gap reports link by job category only. A candidate’s private information is never sent to providers.

- Maintain the provider catalog in `config/training.php`. Use a unique HTTPS program URL, one or more types from `TrainingDirectory::TYPES`, and job category slugs. Check the provider page before adding a campus as `[city, state code, ZIP string]`. For a locator or multi-site course, use a short `format` label instead. Rebuild cached configuration after editing.
- City or ZIP searches default to 25 miles using the job board’s ZIP coordinates. Choose Exact for a specific city or ZIP. A state search includes remote jobs eligible in that state. Search nationwide to include online courses and provider locators. The directory is a starting list. Providers manage costs, enrollment and availability.
- Training jobs come from live direct listings. Employer-sponsored matches either paid training or certification reimbursement. Apprenticeships and trainee roles use the employer’s program selection. A job that meets multiple criteria appears once. Sample listings follow the existing development environment rules.

### Apprenticeships and training opportunities

Run `php artisan migrate` to add optional program details to listings and reusable templates. Existing jobs keep their original details. Employers can edit them to select **Apprenticeship** or **Trainee**. A title alone never assigns program status. Program labels describe the employer’s offering and do not certify registration.

- Use the regular free posting workflow, including review, Quick Apply or external applications. Enter the starting range under Pay and any scheduled increases in pay notes. Templates carry the pay basis, while dollar amounts belong to individual postings.
- CSV imports and employer XML/JSON feeds accept `program_type` (`apprenticeship` or `trainee`), optional `program_months` (1–120), `advancement_path` (up to 255 characters) and `mentorship` (yes/no). A duration or advancement path requires a program. Mentorship is available on any job.
- Browse [apprenticeships and training jobs](/apprenticeships) by program, keyword and location. Combine paid training, mentorship, annual tool allowance and certification reimbursement filters. Only an explicit zero for `experience_years` matches **No experience required**. The regular board and saved alerts support the same filters, for example [beginner apprenticeships with mentorship](/jobs?program=apprenticeship&experience=0&benefits=mentorship).

### Trade school partnerships

* **School representatives** use an employer account. Add the school under Companies, choose Trade school as the business type and wait for organization approval. Open Companies & teams → School partnerships, choose the organization and submit the campus profile, website and private evidence of authority.
* **Administrators** open Job board → Trade schools. Check the official website and verify the representative through an independent school contact. Staff with company review access can verify, decline with feedback, suspend or reinstate a school. Decisions appear in the audit log. Verification covers identity and authority only. It makes no claim about accreditation, registration or training outcomes.
* **Students** can search `/trade-schools` by school, city, program or credential and filter by state. The directory lists verified schools separately from the curated resources at `/training`. A profile change requires another review. A suspended school or inactive organization disappears from the directory and sitemap.
* **Employers** open a school profile and choose Request partnership. The school can accept or decline, the sender can withdraw, and either party can end an accepted partnership. Only the two organizations’ owners see the request. This grants no access to student records or private applications.
* **Verified schools** publish programs and select live public jobs and upcoming recruiting events from their organization and accepted partners. Posting, moderation, applications, event registration and waitlists use the existing workflows. Ending a partnership removes its placements from the school page without changing the originals. Verification and partnership notices use existing company notification preferences.

* **School and program alerts** cover jobs featured by a verified school. Leave a job school-wide or assign it to one program on the school board. Candidates can subscribe from the public school page or their job alert form. Newly featured openings can trigger an alert even if published earlier. Featuring the same publication again does not repeat a delivery on the same channel. See [early career matching and recommendations](docs/candidate-profiles.md#early-career-matching-and-recommendations).

### Workforce development analytics

Open **Analytics → Workforce** on the admin or employer portal. Compare 7, 30 or 90 days in UTC with the previous period. Administrators need reporting access. Approved company owners with listing access, application access and advanced analytics can filter by company and position.

- Opportunity types use the current listing fields. A paid apprenticeship with an explicit zero years of experience contributes to all three rows and only once to the summary. Titles and graduation dates never determine eligibility. Changes to a listing can change its historical classification.
- Views count once per browser session, listing and UTC day. Saves and outbound clicks count when recorded. Quick Apply counts eligible submissions by submission date and excludes withdrawals. External clicks cannot establish an application or hire.
- Recorded hires include accepted offers marked hired during the period, including direct recruiting. Confirmed starts use the scheduled start date and require both parties to confirm. An earlier application can produce a hire or start this period. These counts are independent.
- School referrals require a verified school featuring an eligible public listing at visit time. School totals include all such jobs. The training directory and apprenticeship page share a separate channel. A tagged visit shows a referral and establishes no enrollment. Quick Apply uses the last eligible visit to the same publication in the session within seven days, subject to existing alert and campaign attribution. Hires and starts inherit the recorded application origin while retained. The existing 180-day pruning schedule applies. Earlier untagged visits remain unattributed.
- Only admins see the top ten currently verified referring schools and platform-wide progress totals. Training counts use completion dates and reported hours. Goals use creation and completion dates separately. Credentials use self-reported issue dates and document approvals use decision dates. These figures never join private learning records to companies, applications or schools.

### Skills gap analysis

Verified candidates can open **Job search → Skills gap** on the app host, select a role, or use **Check my skills** on a career path. The first active category in job preferences supplies a default role. For an example, open `/skills-gap?role=automotive-technician`. The candidate can use their location and workplace preferences or switch to all US openings for this comparison.

- The analysis uses up to 50 recent visible direct jobs in the selected role’s category. It excludes hidden and tracked jobs. Local, dev and staging also support sample jobs. Partner feeds lack consistent qualification fields and are excluded.
- Required certifications, skills, specialties, equipment experience and minimum years affect the match count. Years and credential names come from private preferences and current certifications enabled for matching. Exact entries keep A1 distinct from A10. A blank answer leaves a requirement to review. An explicit zero-year minimum needs no experience. Openings without these fields appear separately.
- Shop specialties, brands and preferred qualifications help surface strengths and development ideas. Whole skill and specialty tags from the candidate’s own profile can match skills, specialties and equipment names when they have profile access. Free-text profile credentials never prove certification. Role suggestions come from the `skills` and optional `ase` entries in `config/career-paths.php`.
- Choose qualifications and a total experience level in the preview, or use **Preview requirements** on an opening to select its outstanding requirements. A job appears under **Additional** only when the scenario covers every outstanding requirement. This preview runs in the browser and does not save changes, affect eligibility or send information to employers.

### Career development

Verified candidates can open **Profile & resumes → Career development** at `/career-development` on the app host. Run the new database migration with `php artisan migrate`. The dashboard uses the existing profile view and update permissions. Skills gap suggestions also require job viewing access.

- Track up to 30 private goals with optional deadlines and up to 12 milestones each. Check milestones off individually, then complete the goal. Reopen a completed goal to edit it. Unchanged milestone titles retain completion dates when reordered.
- The first active goal with a valid role, ordered by target date, takes priority over job preferences. Explore other roles without changing the saved plan. Copy suggestions into an empty milestone list before saving a goal.
- Log completed training with optional providers and hours. Entries do not award certifications or affect matching. The timeline shows dated credentials, including expired ones.
- Goal titles, roles, milestone lists, training titles and provider names are encrypted. These records stay off public profiles and are removed with the account. The [monthly digest](docs/notifications.md#monthly-career-development-digest) is opt-in for both inbox and email.

### Automotive salary insights

Open [Salary guide](/salaries) from the public footer or search results. Selecting a role and one state in search carries both into the guide. Visit `/salaries/automotive-technician` for a national role, append `/california` for a state and `/moreno-valley` for a qualifying city. The weekly calculator uses the rates and hours entered in the browser. It does not send or save them.

- Each role, area and pay basis requires five distinct employer owner accounts. The same threshold controls public amounts, city pages and sitemap inclusion. Sparse role and state pages stay out of the index. Insufficient data never triggers an automatic substitution of US figures on local pages.
- Current full-time direct listings must have a positive minimum and a maximum at least as large. Use equal values for fixed pay. Confidential, sample, partner, commission and base-plus-commission jobs are excluded. Remote jobs count nationally only.
- Each owner contributes one set of medians across their distinct ranges. The guide shows the median low, high and midpoint across those owners. Hourly, flat-rate and annual pay stay separate. No conversion to annual earnings is assumed.
- The employer listing preview excludes every company under the listing owner’s account. It compares the listing midpoint against the nearest qualifying city, state or national group for that role and pay basis. Public guides include all eligible owners, so figures may differ.
- Ranges reflect live postings. An empty local database or a board containing only demo jobs will show the calculator and an explanation. Use the isolated fixtures in `tests/Feature/JobBoard/SalaryInsightsTest.php` and `tests/Browser/SalaryGuideTest.php` to exercise populated guides.

### Testing applications and recruiting

Set `APP_ENV` to `local`, `dev` or `staging` on an isolated test installation. These three values enable sample hiring and a small environment banner on the public site, authentication pages and both portals. Production and unknown environments show no banner and block sample applications. Automated tests retain their normal preview behavior unless they explicitly test one of the three environments.

For screenshots, set `SHOW_ENVIRONMENT_BANNER=false` in `.env`. Set it back to `true` to restore the banner. If configuration is cached, rebuild it with `php artisan config:cache`. This flag only controls the banner. Sample hiring still follows `APP_ENV`, and production never displays the banner.

Use separate test databases, storage, queues and a mail catcher. The banner identifies the environment. Real outbound listings, notifications and configured integrations continue to work. Use fictional applicant information, test resumes and Stripe test keys. Refresh cached configuration and restart Horizon after changing environments.

After seeding reference data and roles, run the following commands once on a new test installation. Existing samples and credentials work without reseeding.

```sh
php artisan users:demo
php artisan jobs:demo
```

Open `storage/app/private/demo-logins.txt` for three verified accounts with generated passwords. Keep this file private. The preview employer owns 13 direct jobs including five featured and one highlighted. Four fictional partner jobs follow them. Running `jobs:demo` again refreshes the listings. Refreshing preserves existing application history and the one-submission-per-candidate rule.

1. Sign in as the candidate and open a direct sample on the board. Choose **Quick Apply**, add fictional experience or a test resume, review the consent options and submit. Use a different opening for each test scenario.
2. Sign in as the employer in a separate browser profile. Open **Applicants**, review the application and choose **Add to pipeline**. Try an interview invitation, candidate reply, scheduling, feedback, offer and hiring. Normal ownership, plan limits, permissions, candidate consent and moderation checks still apply.
3. For a second team member, run `php artisan users:demo --recruiter`. The separate employer login is saved in `storage/app/private/demo-recruiter.txt`. Invite `recruiter@carbizjobs.invalid` through **Hiring teams**, accept the invitation from that account, then assign a pipeline card. The recruiter can read an assigned application only if the candidate opted in.
4. Direct samples participate in test alerts, employer reports and listing maintenance. They remain excluded from public indexing, outbound link checks and live payment processing. A fictional partner job opens a simulated application in the private tracker. Saving it never submits data to a partner or creates a direct application.

To remove sample listings, use the first command below. The other commands remove the corresponding demo accounts. Only run these on disposable data. Deleting jobs can remove related recruiting records and deleting accounts can remove resumes and applications.

```sh
php artisan jobs:demo --remove
php artisan users:demo --recruiter --remove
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

Start MySQL and Redis locally. Create a disposable MySQL database named `carbizjobs_testing_db` once and give the test user permission to create and drop tables there. **Laravel recreates its tables on each suite run.** Keep all development data in a separate database. The tests use the local ports and credentials from the environment. You can use a separate `.env.testing` for test credentials.

```sh
composer validate --strict --no-plugins --no-scripts
composer audit --locked --no-plugins --no-scripts
npm audit --package-lock-only
composer check-platform-reqs
npm run build
composer test
```

The `composer test` command runs Pint and the unit and feature suites on PHP 8.5. The default [test configuration](phpunit.xml) points to MySQL and Redis on `127.0.0.1`. Feature tests cover the public, app and admin subdomains. GitHub Actions provisions both services and runs the browser suite on pushes and pull requests.

- Reserve Redis databases 12 (sessions, queues, cache locks and Horizon) and 13 (cache) for tests. Each test uses a unique prefix and removes only its own keys. The tests use PhpRedis and require a standalone Redis server with these databases available.
- Mail stays in memory. No Horizon worker is needed. [The service check](tests/Feature/TestingServicesTest.php) persists a session and processes a Redis job that writes to the cache. Run it alone with `php artisan test --filter=TestingServicesTest`.
- MySQL rollbacks leave gaps in generated IDs. Use IDs returned by factories in assertions. For tests that depend on cache expiration, `$this->travelWithRedisCache($seconds)` also advances the expiry of this test’s cache keys.
- The audit migration rollback check and job board benchmark each use a disposable in-memory SQLite database. MySQL schema changes implicitly commit transactions. The benchmark also uses SQLite-specific query plans. The browser suite has its own configuration.

### Billing and operational checks

Run `composer verify:operations` locally to test the scheduler, Horizon, SMTP and a MySQL and file restore with disposable data. Run `composer verify:stripe` separately with a dedicated Stripe sandbox key. It creates real test-mode billing objects. Both checks are opt-in. See [operational verification](docs/operational-verification.md) for prerequisites, cleanup and staging checks.

### Job board performance

Run `composer benchmark:jobs` after building assets to measure five public searches with 10,000 synthetic listings in memory. See [Job board performance](docs/performance.md) for larger datasets, query plans, cache maintenance and baseline results.

### Browser tests

After the normal project setup (`composer install`, `npm ci` and an application key), install the headless Chromium version paired with the locked Playwright dependency. Repeat the install after changing Playwright versions.

```sh
npx --no-install playwright install --only-shell chromium
composer test:browser
```

On Linux, add `--with-deps` to the install command if system libraries are missing. The Composer command builds the frontend and runs Pest Browser. For a focused rerun with assets already built, use `php vendor/bin/pest --configuration=phpunit.browser.xml --filter=EmployerTest`.

Pest serves the app on a temporary loopback port using single-host routes. It ignores the Vite dev server and uses in-memory SQLite, array mail and sessions, and a synchronous queue. No Herd domains, workers, scheduler or paid integrations are needed. Keep the separate browser configuration when running tests under `tests/Browser`.

The suite covers mobile navigation and dialogs, pricing, registration, job search, saved jobs, employer sign-in and posting, and admin confirmations. Failed browser assertions can produce screenshots in `tests/Browser/Screenshots/`. CI retains them for seven days.
