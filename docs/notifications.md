# Portal notifications and job lifecycle

Verified users open the bell in the top bar or visit `/notifications` on the app host. The count and latest four items refresh when the page loads. Opening an item marks it read and follows the server-generated link. Inbox queries enforce recipient ownership and current permissions.

## Delivery preferences

Visit `/notifications/preferences` to manage inbox and email independently. Both channels start enabled for applicable topics. Disabling a channel affects future updates and leaves existing inbox history in place. Verification and password recovery are separate.

- **Employers** receive company decisions, job submissions and publication decisions, expiration reminders, upgrade receipts, partial and full refund updates, and the end of timed placements.
- **Administrators** receive requests to review companies, listings, job reports and payments needing attention, plus failed provider imports. Each recipient needs the relevant review permissions. Preview imports do not create notices.
- **Candidates** receive updates for active saved searches. The existing daily or weekly digest handles email. The matching search opens from the inbox. Pausing a search or following its confirmed unsubscribe link pauses both channels for that search. Muting both channels still advances the search window.

## Operations

Apply migrations, use a persistent queue connection and configure the mail transport. Run the Laravel scheduler every minute and supervise `php artisan queue:work`. Restart workers after releases. Use a development mail catcher locally.

| Command | Behavior |
| --- | --- |
| `php artisan notifications:remind --dry-run` | Count deadline events in the current windows before deduplication and recipient preferences. |
| `php artisan notifications:deliver --dry-run` | Count pending portal emails without dispatching them. |
| `php artisan notifications:remind` | Hourly. Create reminders near seven days, one day and expiration, plus timed placement end notices. Skip local samples and one-time bumps. |
| `php artisan notifications:deliver` | Every minute. Queue pending messages. Workers check verification, topic access and email preferences again. |
| `php artisan notifications:deliver --retry` | Include failed deliveries after correcting the cause. Add `--dry-run` first to see the count. |
| `php artisan jobs:alerts --dry-run` | Count candidate searches due for their independent digest check. |

The notifications table is also the pending email queue. The row participates in the originating database transaction. Reminder keys include the listing and expiry, and payment updates use the order and cumulative refund amount. A worker retries up to three attempts and records sent, skipped or failed status. Monitor failed jobs and pending mail age. A transport failure after a provider accepted mail can still cause a duplicate. The hourly deadline checks use 24-hour windows. Check missed deadlines manually after longer outages.

## Employer tools

Renewing an expired job resubmits the same listing for moderation. The next 30 free days begin on approval. Optional paid placement is available once published. Duplicating an owned job creates a separate draft without approvals, order history, promotions, saves or performance data.

The listing page shows lifetime unique browser sessions, outbound clicks, current saves and click-through rate. A visitor ID is a random UUID stored in the session. Opening the listing dialog and the dedicated page counts once for the same visitor and listing. Views exclude owners, staff, recognized crawlers and prefetches. Click-through is the share of distinct viewers with a subsequent outbound click, including same-second clicks. Older clicks remain in total clicks. External application completion is unknown.

## Reports

Guests and signed-in users can flag a public direct or partner job. Reports are rate limited and deduplicated per job and reporter each day. The report key uses a keyed hash of a user ID or a random session identifier. Reporter contact information is not requested. The admin **Reported jobs** queue shows the submitted reason and details. Use the existing moderation or provider controls to change visibility, then mark the report resolved or dismissed. Review status, reviewer and time are retained even if a partner listing is removed.
