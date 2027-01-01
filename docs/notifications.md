# Portal notifications and job lifecycle

Verified users open the bell in the top bar or visit `/notifications` on the app host. The count and latest four items refresh on load and during active candidate and employer sessions. Opening an item marks it read and follows the server-generated link. Inbox queries enforce recipient ownership and current permissions.

## Live portal updates

**Live** on Messages, Notifications and the candidate action center means the browser has joined its private [Laravel Reverb](https://laravel.com/docs/13.x/reverb) channel. Incoming replies update the current thread, conversation previews, the bell and unread badges. The Notifications page keeps its current filter and page. A new inbox notice also refreshes the bell on other portal pages. Email and push preferences stay independent. Muting message alerts leaves private conversations usable.

- The socket carries an empty change signal after commit. Authenticated requests retrieve the current account’s data and permissions. Reading a conversation updates only the reader’s badges. No typing activity, presence or read receipts are shared with another account.
- **Auto-refresh** checks every 15 seconds on conversation, inbox and action center pages, including dashboard previews and every 45 seconds elsewhere. A connected tab also checks once a minute for missed updates. Returning to a tab or reconnecting triggers a fresh check. Hidden tabs skip refreshes and idle pages pause after ten minutes until activity resumes.
- Set `BROADCAST_CONNECTION=reverb`, a unique `REVERB_APP_ID`, and independent random values for `REVERB_APP_KEY` and `REVERB_APP_SECRET`. Generate each with `php -r 'echo bin2hex(random_bytes(32)), PHP_EOL;'` in a private terminal. Only the public key and socket address go to the client. Keep the secret in environment configuration. Other broadcast drivers use polling.
- For Herd, use `REVERB_SERVER_HOST=127.0.0.1`, `REVERB_HOST=carbizjobs.test`, `REVERB_SCHEME=https` and port 8087 for both `REVERB_SERVER_PORT` and `REVERB_PORT`. The portal at `app.carbizjobs.test` is the allowed origin. If PHP needs a local trust root, set `REVERB_CA_FILE` to the absolute path of the Herd CA PEM file. Run `herd composer workers` once in Warp.
- In production, supervise `php artisan reverb:start` alongside Horizon. Reverse proxy the WebSocket path `/app/` and signed publishing path `/apps/` to the loopback port. Use the trusted external socket hostname, HTTPS and port 443 for the public connection. Configure `PORTAL_DOMAIN`, build assets, refresh cached configuration and restart workers and Reverb after changing credentials. Keep debug logging off.
- Troubleshoot persistent auto-refresh by checking the WebSocket upgrade, the authenticated POST to `/live/authorize`, TLS trust, and the default Horizon queue. Run `composer test:browser` to verify delivery and reconnection using a temporary isolated server.

### Candidate action refresh

Both the dashboard preview and [candidate action center](../README.md#candidate-action-center) refresh from the authenticated portal. A private change signal prompts the browser to fetch the current list, preserving the selected category and page. Reconnects, tab returns and periodic refreshes catch missed signals and expired deadlines. Muting the inbox does not suppress a refresh for an application update, offer or interview change. The action center does not create additional notifications.

## Delivery preferences

Visit `/notifications/preferences` to manage inbox and email independently. Both channels start enabled for applicable topics except **Platform health alerts** (inbox only) and the opt-in **Monthly career development digest** and **Quick Apply reminders** (both channels off). Disabling a channel affects future updates and leaves existing inbox history in place. Verification and password recovery are separate.

- **Employers** receive company decisions, job submissions and publication decisions, expiration reminders, referral credit awards, upgrade receipts, partial and full refund updates, and the end of timed placements.
- **Administrators** receive requests to review companies, listings, job reports and payments needing attention, plus failed provider imports. Each recipient needs the relevant review permissions. Preview imports do not create notices.
- **Candidates** receive updates for active saved searches and employers they follow. Choose instant, daily or weekly checks for each search or employer. The matching search opens from the inbox. Pausing a search or following its confirmed unsubscribe link pauses both channels for that search. Muting both channels still advances the search window.

## Browser push

Verified candidates and employers can enable alerts under **Notifications → Preferences → Set up this device** on the app host. Use a personal device, choose a name and topics, then select **Enable push notifications**. This is the only action that requests browser permission. On [iPhone and iPad](https://webkit.org/blog/13878/web-push-for-web-apps-on-ios-and-ipados/), add the app to the Home Screen first and open it there. If notifications are blocked, allow them in browser settings and reload the page.

- **Send test** queues a generic test for the selected browser. Last sent records acceptance by the provider. The browser or operating system may still suppress a notification.
- **Edit device and topics** changes that device’s name and selection. Push follows the inbox switches below the panel and the existing alert schedules. Email preferences stay independent. Turning an inbox topic back on resumes it on devices where it remains selected.
- **Remove** stops future pushes to that device from any signed-in browser. Explicit logout, session revocation and signing in as another account disconnect the associated device. Ordinary session expiry leaves push enabled. An expired session requires signing in again to read updates. An account security version change invalidates previous registrations.
- Each account can register ten browsers. The provider receives an encrypted signal. A lock-screen notification contains no message, job, company, candidate or account details. Tapping it opens the authenticated inbox.

### Deployment

1. Serve the dedicated app host over trusted HTTPS. Install locked Composer dependencies, run migrations, build assets and deploy the updated service worker.
2. Use a separate [Web Push key pair](https://github.com/web-push-libs/web-push-php#authentication-vapid) per environment. Generate it once in a private terminal with `php -r 'require "vendor/autoload.php"; print_r(Minishlink\WebPush\VAPID::createVapidKeys());'`. Store the results as `VAPID_PUBLIC_KEY` and `VAPID_PRIVATE_KEY` in environment secrets. Set `VAPID_SUBJECT` to a monitored mailto address or public HTTPS contact URL. Keep the same keys across deployments. Rotation requires browsers to reconnect.
3. Refresh any cached configuration and restart Horizon or the default queue worker. Devices are removable even when keys are missing. Push uses the default queue after the inbox transaction commits. It skips read or stale updates after 15 minutes, checks permissions and tries up to three times. Provider responses 404 and 410 delete the subscription.
4. Verify with **Send test** on a consenting device. Allow outbound HTTPS to the supported Google, Mozilla, Apple and Windows push services. If delivery stalls, check the worker and failed jobs. Never log subscription endpoints or keys.

## Weekly job search summary

In **Notifications → Preferences → Weekly job search summary**, candidates can enable inbox and email independently. Both start off. At 9:15 a.m. Eastern on Mondays, `candidates:weekly-digest` summarizes the previous Monday through Sunday in America/New_York. The message includes counts and a link to that week’s private insights. It omits job and company names, message text, notes and offer terms.

Run `php artisan candidates:weekly-digest --dry-run` to count eligible recipients without writing notices. Empty weeks are skipped. A candidate receives at most one summary per reporting week. The mail worker rechecks eligibility, preferences, the week and activity before sending.

## Monthly career development digest

Candidates opt in to inbox or email under Notification preferences. At 9 a.m. Eastern on the first of each month, `candidates:monthly-digest` summarizes the previous UTC calendar month’s completed goals, milestones and training. It includes current active goals and certifications expiring today through 30 days from today. Only counts and hours leave the dashboard. No digest is generated for an empty period without active goals or upcoming renewals.

Run `php artisan candidates:monthly-digest --dry-run` to count eligible recipients without creating notices. Reruns skip recorded months. The mail worker checks permissions, preferences, the reporting month and current activity before sending. Monthly summaries are separate from the individual certification reminders below.

## Certification review notifications

**Certification review queue** alerts eligible staff to new requests, excluding the submitting candidate. **Certification review decisions** tells a candidate to open the private certification library. Both topics support independent inbox and mail preferences. Notifications exclude names, documents, credential codes and decision notes. Queued delivery rechecks permissions and skips closed staff requests or superseded candidate outcomes.

## Certification renewals

The hourly `notifications:remind` command checks candidate certifications with expiration dates 30, 7 or 1 day away. It sends one expiration notice the day after the last valid date. For approved ASE entries, the reminder explains when the badge ends and how to submit updated proof. The command also closes expired pending requests and clears expired badge visibility even for muted accounts. Run `php artisan notifications:remind --dry-run` to count eligible events without sending them. The scheduler and queue worker already used for other reminders handle delivery.

Candidates can change **Certification expiration reminders** independently for inbox and email. Each milestone is recorded once per credential and expiration date. The notice links to the private library and includes the date. Credential names and documents stay out of the message. Queued email checks the current date, entry, account and delivery preferences again before sending, so editing the expiration date or deleting the credential stops pending reminders for the old date. Badge reminders also check that the approval is still current. Dry runs leave review and badge state unchanged.

## Listing health

**Listing expiration reminders and health checks** controls both inbox and email delivery. Existing preferences carry over. Owners can change delivery under Notifications without changing the automation on a listing.

- A live direct job needs confirmation after 21 days from the last employer confirmation or, for older listings, publication. One reminder is recorded per interval. **Confirm still hiring** resets that clock and keeps the current closing date. Automatic renewal never counts as a new employer confirmation.
- Each hourly run queues up to 100 live external application or details links, unchecked first and then checks at least 24 hours old. Manual checks use the same queue. The worker sends HEAD requests to public web destinations and follows up to three validated redirects. A 2xx response means reachable. HTTP 404 or 410 triggers a broken-link alert on transition. Other responses, timeouts and blocked destinations are unverified. No result closes a listing. Reachability cannot verify page content or whether an application can be submitted.
- The scheduler attempts opted-in renewals within a day after expiration. Employers must still have posting access, an active company and confirmation less than 60 days old. A matching replacement listing at the same company and location stops automatic renewal. External links need a successful check within 48 hours. Quick Apply skips the link requirement. Feed jobs never auto-renew. Direct samples can renew only in local, dev and staging.
- Failed eligibility turns off auto-renewal. A stop notice replaces the ordinary expiration notice for that term. Normal submissions and publication decisions use the existing listing notification preference. Review settings and the current free term apply. The employer may review the opening and renew manually.
- Verify the scheduler and default Horizon queue if checks stop updating. Monitor **Listing maintenance** under Platform health. Preview counts with `php artisan listings:maintain --dry-run`. The preview reports due renewal attempts before eligibility checks.

## Employer prospect follow-ups

The hourly `notifications:remind` task checks open employer prospects due today or earlier in UTC. The assigned, verified, active administrator needs `prospects.manage`. The reminder uses the **Employer prospect follow-ups** preference, includes the prospect number and links to the protected record. It contains no email address or private notes. The notification key changes when the assignment or date changes. Clearing a date, reassigning, closing or registering invalidates the old reminder before email delivery and when opening the inbox item.

## Getting started reminders

The scheduler checks new registrations daily at 15:00 UTC in two 24-hour windows starting 2 and 7 days after signup. Each reminder points to the dashboard and includes a tip for the next unfinished step. It contains no profile or draft content. Existing accounts have no start date. Only active, verified candidates and employers with the appropriate permissions qualify. Staff and local samples are excluded.

Users can turn off inbox or email separately under **Getting started reminders**. Hiding the dashboard guide pauses both channels. Completed profiles, first publications, submissions awaiting review, suspended companies, paused posting and team members without their own company do not trigger reminders. The delivery worker checks progress and eligibility again and drops queued email once 48 hours have passed since the window opened.

## Platform health alerts

Every five minutes the scheduler checks operational signals. Verified administrators with reporting and settings access can opt into email under **Platform health alerts**. Each failing runtime check or scheduled task generates at most one alert per administrator per UTC day. Opening or refreshing the dashboard never sends notices.

Feed freshness and signed Stripe processing exceptions use the existing feed and payment preferences and permissions. These reminders are limited to one per provider or Stripe check per administrator per UTC day. Existing immediate notices for failed imports, reported jobs and orders needing review still apply. See [platform monitoring](launch.md#platform-monitoring) for outage detection and recovery.

## Weekly administrator digest

At 8 a.m. Eastern on Monday, `admins:weekly-digest` prepares one notice per verified user with `admin.access` and `reports.view`. The **Weekly administrator digest** preference starts with inbox and email enabled. An administrator can disable either channel independently. A quiet week still produces a report.

- The inbox summary includes signups, direct publications and outbound clicks. The linked report and email compare two completed Monday–Sunday UTC weeks. The largest search gap appears only when at least five searches in a recognized group returned no jobs.
- Launch performance compares invitation acceptance, registration completion, setup, active accounts, day 7 returns and time to first publication and Quick Apply. Invitation and signup groups reflect progress to date. Rate changes use percentage points. A dash indicates missing coverage or no eligible records. The existing digest preference controls delivery.
- Revenue requires `subscriptions.manage`. USD refunds adjust the original sale. Processing fees and monthly partner statements are excluded. The company, listing, report and payment queues follow their existing access checks. Platform health requires `settings.manage` and lists up to three operational issues, with the full count and a link to all checks.
- Current priorities reflect the time of delivery or viewing. Historical totals are recalculated from retained data and may change after refunds or removal of records. Dated links use `/analytics/weekly?week=YYYY-MM-DD` on the admin host. If the previous comparison week is outside the 180-day retention period, the link shows the latest week with a notice.
- The worker checks permissions and delivery preferences again before sending. Pending digests are skipped once another week closes. A retry uses the original notification. Restart workers after deployment.

## Weekly employer performance digest

The scheduler runs `employers:weekly-digest` on Mondays at 9 a.m. America/New_York. The reporting week starts Monday at 00:00 UTC and ends immediately before the following Monday. One notice per verified employer covers all their active companies. Employers can control inbox and email independently under **Weekly performance digest** in notification preferences. Both start enabled.

- Employers need portal and listing access. A digest requires recorded activity on a direct job, at least one new company follow, or a still-live listing published before the end of the reporting week. Demo listings, inactive companies and partner jobs are excluded.
- The email compares weekly impressions, distinct viewers, saves and outbound clicks with the previous week. A new follower is a company follow created during the week that still exists, including a paused follow. Following two companies counts twice. No candidate details are included.
- The report lists up to three jobs ranked by clicks, then viewers and impressions. It highlights up to three jobs expiring in the next seven days and two suggested improvements. Recommendations prioritize weekly traffic signals, then missing listing details. Expirations are shown in Eastern time.
- Analytics links use `?week=YYYY-MM-DD` for a completed Monday-to-Sunday period. Filters and listing links preserve it. The rolling period buttons return to live reporting. When the prior comparison week falls outside retention, the link opens current analytics with a notice.
- Delivery uses the existing notification worker. It rechecks access, preferences, company status and listing ownership. The email is rebuilt at delivery, so removed jobs and withdrawn follows may change totals. A digest pending when another reporting week closes is skipped.

## Application follow-ups

The hourly `notifications:remind` command checks candidate follow-ups from 9 a.m. Eastern on the chosen date and catches up on missed days. The dashboard shows the first three outstanding dates, including past dates until the candidate clears or reschedules them. Each scheduled date gets at most one reminder per entry. Clearing the date, rejecting, archiving or deleting the entry stops pending delivery. Moving the follow-up to a new date schedules another check.

Inbox and email are independently controlled by **Application follow-up reminders**. A muted reminder is marked processed. The notification links to the candidate-owned record and excludes the job, employer, private label and notes. Application date defaults to the current Eastern date when the candidate selects Applied and leaves it blank.

## Job alerts and employer follows

The scheduler checks due alerts every minute. Instant alerts wait until a publication or import could have entered the search window, avoiding idle queue work. Employer follows only need direct publications. Allow for scheduler, queue and import delays. Daily and weekly schedules store the optional wall time and US time zone separately from the UTC check time. A missing hour in spring moves forward by the daylight saving gap. A repeated hour in fall runs once.

The alert editor previews current eligible listings using the delivery filters, without time bounds or previous delivery receipts. Test emails are an explicit one-time request, limited to three per candidate every ten minutes. They go to the signed-in candidate’s verified address and skip alert tracking. No preview or test makes a provider API request.

Follows are job alerts with an employer ID and a unique candidate and employer pair. The candidate’s saved search pages only access rows without an employer ID. A follow remains manageable when a profile goes offline. Only newly published, active, non-confidential direct openings qualify. Demo jobs and partner imports are excluded. The signed pause link requires confirmation and keeps the follow. Resuming starts a fresh window.

For each channel, the first matching digest records the candidate, direct listing and publication time in `job_alert_deliveries`. Other searches and follows skip that publication on the same channel. A new publication after renewal can qualify again. Imported jobs use the stored external job ID in `external_job_alert_deliveries` and qualify once per candidate per channel. Removing the stored job also removes its receipts. Delivery and inbox creation run under a per-candidate database lock. A transport failure after accepting a message can still cause a retry.

**Admin → Analytics → Job alerts** compares daily email sends, inbox notices, distinct job links clicked in email and attributed Quick Apply submissions. Sends count once per digest and channel. Mail transport acceptance cannot confirm arrival or reading. Each email carries a random digest ID on individual job links. Matching receipts count the first eligible visit per link, filtering known bots, prefetches and signed-in visitors other than the recipient. A candidate who signs in after opening a link can still receive credit for a submission in that session. Attribution requires the recipient and original publication within seven days of the click. Off-site applications and clicks on the general search button are excluded. Account or listing deletion can reduce historical counts. The scheduled listing cleanup removes digest IDs and engagement timestamps after 180 days while keeping duplicate checks.

Stop old workers, migrate, rebuild assets and restart workers. Keep the scheduler running every minute. Rolling back the alert enhancement migration converts instant schedules to daily and drops delivery-time preferences, imported receipts and alert analytics. Back up those tables before rollback.

## Hiring teams

**Hiring team invitations and assignments** controls inbox and email delivery. Pending invitations remain visible in **Hiring teams** even if both channels are muted. Invitation email is skipped when a membership is revoked, expires or has been accepted. Assigning a card to another recruiter sends a link to the pipeline without candidate details. A queued notice requires a current assignment and access.

## Recruiting reminders

**Notification preferences** has independent Inbox and Email switches for each interview reminder window, unanswered invitations and employer follow-ups. Until the user saves specific preferences, the interview reminder switches inherit the existing invitation channel choices.

- Confirmed interviews have two windows. The first opens 24 hours before the start and ends an hour before. The second covers the final hour. The owner, candidate and any approved interviewer receive the current reminder according to their preferences, including for short-notice bookings. An interviewer’s reminder opens only the confirmed meeting brief. An unanswered replacement offer preserves the existing appointment. Accepting a replacement resets both windows for the new start.
- After 24 hours without an answer, an offer with future options prompts the candidate and alerts the employer once. A candidate request for new times prompts only the employer after 24 hours. Sending new options restarts this clock.
- The company owner and assigned recruiter can each receive follow-up reminders according to their preferences. Employer follow-ups start at 9 a.m. Eastern on the selected date. An outstanding item gets one overdue alert at 9 a.m. Eastern the next day. A missed run catches up with the current window only. Follow-ups never message candidates.

An additional interviewer gets a confirmation only once the candidate has approved that person and confirmed a time. Cancellation, application withdrawal and removal from a booked interview send the eligible recruiter a calendar update without meeting details. Losing the recruiter role or leaving the team revokes access and invalidates queued meeting reminders.

Scorecard requests and submissions use **Interview invitations and schedule changes** preferences. Marking attendance completed alerts the eligible approved interviewer. Submitting the interviewer's feedback alerts the listing owner. Links open the scorecard and exclude ratings, notes and recommendations from both email and inbox previews. Delivery skips obsolete requests once the reviewer submits or loses access. Drafts and owner submissions generate no alerts.

The scheduler rechecks each record under a lock. Muted windows are processed once. Delivery checks the current date or appointment, permissions, visibility and email preferences again. Notices omit candidate names, private notes, meeting links, phone numbers and addresses. Appointment reminders include the time in the interview’s time zone.

## Quick Apply reminders

Under **Action center → Reminder preferences**, each employer can opt into three topics. Inbox and email start off independently. With inbox enabled, the first two topics are also available under **Set up this device**. The checks never change an application, contact the candidate or send a rejection.

- **Overdue Quick Apply reviews and responses** runs daily at 9 a.m. Eastern. Owners normally receive review reminders. An active assigned recruiter takes over that reminder only if the application is shared with them. The owner retains the response deadline, including for unread applications. Use **My recruiting deadlines** to change the default two days for review and five for response. Both clocks start at submission. If both deadlines have passed for the same person, only the response reminder is created. A candidate’s answer to an information request starts a new response clock.
- **Recruiter delays at companies I own** alerts the owner once per outstanding shared assignment, after 24 hours have elapsed since both assignment and the recruiter's review target. The daily check uses the recruiter’s personal deadline even if they have opted out. An escalation and the owner’s own response reminder can both be due.
- **Weekly outstanding applications** runs Mondays at 8:30 a.m. Eastern. It counts each accessible application once by the next action due, includes the overdue total and links to the action center. It excludes separate pipeline follow-ups. There is no empty summary.

The scheduler uses the existing notification queue. Repeating a check skips notices already created for the same recipient, topic and milestone, assignment or Eastern calendar week. Enabling a topic can include older outstanding applications on the next run. Notices omit names, contact information and message text. Delivery rechecks permissions, preferences and current tasks. Weekly email recalculates counts and skips empty or past weeks. Inbox summaries retain their original counts.

## Job offers

**Job offers and responses** controls inbox and email notices. The candidate receives notices when the owner sends, revises or withdraws an offer. Accepting or declining alerts the owner. Each notice links to the private version and omits the names, position and terms. The delivery worker rechecks access and skips mail for replaced versions or changed states, including expired offers. Expiration uses the selected deadline time zone and requires no scheduled task.

When an owner confirms a hire, the candidate’s **Job offers, responses and new hires** preferences apply to the private confirmation. Optional decisions for other applicants use **Quick Apply confirmations and updates**. A decision remains visible on the receipt even if the recipient has muted notifications. Neither closing a listing nor moving a pipeline card by itself sends these decisions.

Scheduled [new hire reminders](../README.md#automated-onboarding-reminders) have their own preferences. Notifications link to the private workspace and omit names, task titles, instructions and contacts. Email and push recheck access, the current plan, the local reminder window and outstanding actions before delivery. Confirming or undoing a start, withdrawing before starting and sharing a follow-up are separate workspace updates under the job offer preferences. Withdrawal stops pending onboarding notices. Each participant can request a private reminder for day 7 or 30 after a confirmed start. The reminder runs on that local calendar day, shares the daily limit and stops if a response is already recorded. Follow-up notices omit the response.

Only eligible Quick Apply applicants for the same listing receive a decision. The hire, other hires, applicants with active interviews or pending or accepted offers, withdrawn or rejected applications and unavailable contacts are excluded. The employer reviews the count and message before confirming. The notice omits the person hired and the offer terms.

## Operations

Apply migrations, set `QUEUE_CONNECTION=redis` and configure the mail transport. Use `herd composer workers` and a mail catcher locally. In production, schedule Laravel every minute and supervise `php artisan horizon` as described in the [launch checklist](launch.md). The default queue handles portal and support email. The alerts queue handles saved searches and employer follows. Job-specific attempts and backoffs still apply.

| Command | Behavior |
| --- | --- |
| `php artisan admins:weekly-digest --dry-run` | Count eligible administrators missing the latest digest without creating notifications. |
| `php artisan admins:weekly-digest` | Prepare missing administrator digests after a missed run. The unique recipient and week key prevents duplicates. |
| `php artisan employers:weekly-digest --dry-run` | Count eligible employers still missing a digest for the previous complete week. No messages are created. |
| `php artisan employers:weekly-digest` | Prepare missing notices after a missed Monday run. The unique employer and week key prevents duplicates. |
| `php artisan recruiting:remind-applicants` | Daily at 9 a.m. Eastern. Check reviews, responses and owner escalations. Add `--dry-run` to count eligible new notices without sending. |
| `php artisan recruiting:remind-applicants --weekly` | Mondays at 8:30 a.m. Eastern. Summarize outstanding applications. Also supports `--dry-run`. |
| `php artisan recruiting:remind --dry-run` | Count unprocessed reminder windows before access and preference checks. One record can have multiple recipients. |
| `php artisan recruiting:remind` | Every five minutes. Process interview reminders, unanswered invitations and employer follow-ups. |
| `php artisan hires:remind --dry-run` | Count eligible new hire reminders after checking permissions, preferences and duplicate events. |
| `php artisan hires:remind` | Hourly. Combine upcoming starts, assigned deadlines and first-day prompts into one notice per participant, hire and local day. Monitor **New hire reminders** in platform health. |
| `php artisan onboarding:remind --dry-run` | Count eligible recipients before deduplication without creating notices. |
| `php artisan onboarding:remind` | Daily at 15:00 UTC. Create at most one notice per user and signup window. |
| `php artisan notifications:remind --dry-run` | Count deadline events in the current windows before deduplication and recipient preferences. |
| `php artisan notifications:deliver --dry-run` | Count pending portal emails without dispatching them. |
| `php artisan listings:maintain` | Hourly before expiration reminders. Attempt free renewals, remind owners to confirm stale openings and queue link checks. |
| `php artisan notifications:remind` | Hourly. Process candidate follow-ups and create listing reminders near seven days, one day and expiration, plus timed placement end notices. Skip one-time bumps. Include direct samples only in local, dev and staging. |
| `php artisan notifications:deliver` | Every minute. Queue pending messages. Workers check verification, topic access and email preferences again. |
| `php artisan notifications:deliver --retry` | Include failed deliveries after correcting the cause. Add `--dry-run` first to see the count. |
| `php artisan candidates:search-alerts --dry-run` | Count due [employer searches](candidate-sourcing.md#saved-search-alerts) without queueing checks. The scheduler runs the command without this flag every minute. |
| `php artisan jobs:alerts --dry-run` | Count candidate searches due for their independent digest check. |

The notifications table is also the pending email queue. The row participates in the originating database transaction. Reminder keys include the listing and expiry, and payment updates use the order and cumulative refund amount. A worker retries up to three attempts and records sent, skipped or failed status. Monitor failed jobs and pending mail age. A transport failure after a provider accepted mail can still cause a duplicate. The hourly deadline checks use 24-hour windows. Check missed deadlines manually after longer outages.

## Employer tools

Renewing an expired job resubmits the same listing for moderation. The next 30 free days begin on approval. Optional paid placement is available once published. Duplicating an owned job creates a separate draft without approvals, order history, promotions, saves or performance data.

The listing page shows lifetime unique browser sessions, outbound clicks, current saves and click-through rate. A visitor ID is a random UUID stored in the session. Opening the listing dialog and the dedicated page counts once for the same visitor and listing. Views exclude owners, staff, recognized crawlers and prefetches. Click-through is the share of distinct viewers with a subsequent outbound click, including same-second clicks. Older clicks remain in total clicks. External application completion is unknown.

## Employer analytics

The portal reports aggregate activity for the signed-in employer’s direct jobs. Partner jobs stay separate. Company followers count current subscriptions, including paused updates. Following multiple companies contributes once to each. No candidate names, private tracker information or individual visitor identifiers are displayed.

- An impression requires at least half the card in the viewport for one continuous second while the tab is visible. JavaScript batches up to 30 IDs at a time. This is a browser signal, so blocked scripts and fast navigation can undercount impressions.
- The server rechecks visibility and excludes owners, staff, recognized crawlers, HEAD requests and prefetches. A daily unique key counts at most one impression and one detail view per job and browser session per UTC date. Board dialogs and standalone pages share that key.
- Sources reflect the first daily view for that session and job. Links and same-site board referrals supply source labels. The event table stores no full referrers, search terms, IPs or candidate account IDs. Missing or unrecognized sources count as direct or unknown.
- Daily and period viewer totals each count distinct browser sessions within their own scope. A session viewing several jobs counts once overall and once per viewed job. Click-through counts viewers with a subsequent outbound click on the same job within the period, including the same second. Each successful click still adds to the click total.
- Saving a job adds an event only when the bookmark is created. Removing it leaves the aggregate history in place. Saving it again adds a new event. No application completion is inferred.

### Paid upgrade reports

Open **Upgrade reports** from Analytics, a listing preview or Upgrade orders. Company and listing links retain the selected scope. Reports use the promotion dates independently of the analytics date selector. Only the purchaser with current access to the listing can see a report. Unapplied payments and removed listings retain their receipts.

- The measurement period starts when placement begins. Highlighted and Featured run until the recorded end, early revocation, full refund or listing closure. A bump changes placement once, so its report measures at most the first 24 hours. This reporting convention leaves sort order and upgrade eligibility unchanged.
- A running promotion compares elapsed time with the same duration immediately before activation. After the promotion ends, the following period fills in over the same duration. Counts use UTC timestamps, including the start and excluding the end. Short or unavailable baselines suppress the change calculation. Windows outside the 180-day event history are unavailable.
- New purchases record the original listing term and destination type. Earlier orders can use the current listing only while the original publication matches. An unknown historical end date leaves the after period unavailable. The report counts observed activity across all sources, including periods when the company may have been hidden for review.
- Cost per click uses the original price less refunds divided by all outbound clicks in the measurement period. It is unavailable with no clicks, no remaining charge or missing history. Application links and details links are labeled separately. Completed applications are unknown.
- Changes describe observed traffic. Other promotions can overlap, so a click may appear in multiple reports. Adding those totals would double count some activity.

## Reports

Guests and signed-in users can flag a public direct or partner job. Reports are rate limited and deduplicated per job and reporter each day. The report key uses a keyed hash of a user ID or a random session identifier. Reporter contact information is not requested. The admin **Reported jobs** queue shows the submitted reason and details. Use the existing moderation or provider controls to change visibility, then mark the report resolved or dismissed. Review status, reviewer and time are retained even if a partner listing is removed.
