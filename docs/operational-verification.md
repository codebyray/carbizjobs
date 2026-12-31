# Billing and operational verification

Run these opt-in checks from the project root with PHP 8.5 and development dependencies installed. Each command exits nonzero on failure. The regular test suite runs the simulated failure and retry cases without using Stripe or starting workers.

## Exercise the scheduler, queues, email and restore

Run `composer verify:operations` with a local `.env`, PhpRedis, PCNTL, POSIX, Phar, PDO MySQL and the `redis-server`, `mysql` and `mysqldump` executables on PATH. Use MySQL 8 client tools. The configured local MySQL user needs permission to create and drop disposable databases on 127.0.0.1.

1. The drill creates two randomly named databases, private temporary storage, a Redis process and a loopback SMTP receiver. It disables Stripe and paid imports and checks for enabled feed sources before running the scheduler.
2. One scheduler tick should queue a portal email on `default` and a job alert on `alerts`. Temporary Horizon workers must deliver both to the test recipient. The check verifies the message content, delivery records, queue depths and runtime health.
3. The drill stops its workers and restores a MySQL dump to the second database. It compares table names, row counts and selected records. It archives and extracts sample public and private uploads and compares their SHA-256 digests.

The drill shuts down its own processes and removes the temporary databases and files on normal completion or a caught failure. After a force quit, check for orphaned processes and schemas named `cbj_verify_<id>` and `cbj_restore_<id>`. Confirm the exact run ID and ownership before removing any leftovers.

## Exercise Stripe billing

Use a dedicated sandbox with synthetic data. Set `STRIPE_SECRET` privately to a test secret beginning with `sk_test_` and leave `STRIPE_ALLOW_LIVE=false`. Run `composer verify:stripe` with PDO SQLite and network access. The tests require the testing environment and use in-memory application data. Sandbox events can reach other listeners configured on that sandbox.

- Create, resume and expire a Highlighted Checkout session and a monthly plan Checkout session. Replaying an expiry must never grant a promotion.
- Use a Stripe test clock and test payment method to pay for a subscription. Verify access, preview and apply a prorated upgrade, advance through renewal, reconcile twice and expect one renewal. Cancel at period end and check that access expires at the end of the paid term.

The tests expire open sessions, delete the test clock and archive the generated subscription products. Sandbox history remains. If interrupted, inspect the verification clock and objects in that sandbox before retrying. Keep keys, payment URLs and event bodies out of shared logs.

The tests sign sandbox objects with a temporary local secret and call the application webhook handler. The paid subscription uses Stripe’s API. Complete the hosted payment and network checks below separately.

## Recover a missed payment update

1. Compare the delivery time, mode and object reference with the order or subscription. Check the app host, signing secret and application errors. Resolve the failure before replaying the original event from Stripe.
2. Verify a successful response and one matching payment, entitlement or renewal. Confirm that a duplicate delivery produces no duplicate notice or credit. For a one-time order, reopen the employer order page to check its current Stripe status.
3. For missed subscription changes, use `php artisan plans:sync --all` in the affected environment after confirming its key and database. This updates open billing records and can generate notices. Inspect failures before retrying. The routine scheduler runs `plans:sync` every 15 minutes. Platform Health flags a failed run or a gap beyond 35 minutes. A successful run with Stripe disabled only confirms that the command ran.
4. Check **Analytics → Platform health** and `php artisan health:check`. The last Stripe processing error stays visible for up to 24 hours. Check its timestamp before taking further action.

Run `php vendor/bin/pest tests/Feature/Payments tests/Feature/PlatformHealthTest.php` for the offline regression cases. These include a signed delivery that fails during a Stripe lookup and then succeeds twice with only one renewal record and one notice.

## Staging acceptance

- Follow the [Stripe setup](../README.md#stripe-setup) and [subscription setup](../README.md#recurring-stripe-billing). Complete hosted Checkout for a test promotion and a subscription. Verify actual signed delivery to the app host, including a return without a successful payment, a delayed event and a full promotion refund. Check employer and admin views and the public placement. Verify that cancellations leave access through the paid term.
- Check [worker and scheduler status](launch.md#platform-monitoring) on the deployed host. Send a notice and an alert to an authorized test mailbox. Check arrival, links and unsubscribe behavior. The local SMTP receiver confirms application handoff only.
- Rehearse recovery using an approved encrypted backup of the database and matching uploads in a separate environment with outbound traffic, workers and schedules disabled. Keep the application key in separate protected storage. Restore into empty targets with the matching release. Verify recent records, private download permissions, file checksums and encrypted fields. Record the backup timestamp, data gap and restore duration.
- Before an actual cutover, pause writes and workers and preserve the current state. Account for newer records and queued work. Reconcile payments and previously sent notifications before enabling delivery to avoid duplicate fulfillment or email. Resume the scheduler and workers and recheck health.
