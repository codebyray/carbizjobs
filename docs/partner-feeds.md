# Partner feeds

Open **Partner feeds** on the admin host to preview counts, enable a source, see the latest import results, sync now, or pause publication. Access requires `admin.access`, `settings.manage` and `jobs.moderate`. New sources are paused until the first successful activation. Preview validates a response without publishing jobs or advancing a cursor. Metered previews count toward usage. No API keys or feed URLs are editable through the admin screen.

## The Jobs API

1. Run `php artisan migrate` and seed the existing US reference data and category taxonomy. Keep the scheduler running as described below.
2. Set `THEJOBSAPI_KEY` in the private server environment. Run `php artisan config:clear` locally or rebuild the config cache on deployment. Never enter the key in an admin form or commit it.
3. Under **Partner feeds → The Jobs API → Manage provider**, review the title phrases and monthly limits against the actual plan. Credentials, endpoints and allowed domains stay in server configuration. Saving settings does not enable a feed.
4. Choose **Preview jobs** or run `php artisan jobs:sync thejobsapi --preview`. This reads up to ten US records from the last seven days and shows up to five eligible matches. Verify category relevance and the remaining allowance.
5. Select **Enable and sync** or run `php artisan jobs:sync thejobsapi --enable`. The first sync starts with the previous 24 hours. The preview and first sync can show different jobs. **Pause feed** immediately hides results and stops scheduled imports. Pause before cancelling service. Removing the key also hides imported results.

The adapter requests [new](https://thejobsapi.com/docs/feeds/new-jobs) and [modified jobs](https://thejobsapi.com/docs/feeds/modified-jobs) within fixed UTC intervals ending on a completed hour. It stores a cursor with the imported rows. Unfinished work resumes from that cursor. A successful empty interval keeps unrelated jobs. A change to included title phrases restarts the 24-hour window. A gap longer than 30 days also restarts it. The first run each new UTC day checks the previous day's [expired IDs](https://thejobsapi.com/docs/feeds/expired-jobs). After a missed day it requests the 31-day list. The US expiry response can exceed 64 MiB. It has a separate 256 MiB cap and 90-second timeout. Allow temporary disk space for the download. The importer reads small batches of IDs from the response stream and retains only matches with local jobs. An oversized or invalid list fails the sync without changing the checkpoint or listings. Regular pages keep the 8 MiB limit and 20-second timeout. Results may remain until this check or an earlier deadline. A posting that changes to a title outside the upstream search can remain until expiry.

The initial selection prioritizes specific sales, service, parts and technician phrases. Broaden it cautiously after watching the number returned. The US filter and a second automotive context check reduce unrelated results. The first eligible city and state determine the on-site location. Remote results require explicit US states. ZIP codes must match the state. The adapter imports plain-text excerpts and employer-stated hourly or annual USD pay, and keeps the original HTTPS posting link when its host matches the supplied source domain. See [field definitions](https://thejobsapi.com/docs/fields) and [usage terms](https://thejobsapi.com/terms).

### Limits and reporting

The local defaults are 75 records per sync, 9,500 records and 4,500 requests per UTC calendar month. These are application safeguards, independent of provider billing. Every returned job counts, including previews, skipped records, duplicates and retries. The importer reserves the page size before a request. Timeouts or invalid responses may leave the reservation in place. The admin screen shows local usage and [remaining provider allowances](https://thejobsapi.com/docs/errors) when reported. A failed import preserves the checkpoint and previous inventory. A stale source becomes invisible after 36 hours. If batches consistently fall behind, narrow the search or raise limits within your plan.

Monthly clicks count outbound visits from the time reporting is enabled, including repeat visits. Enter each partner's confirmed US dollar total under **Clicks & revenue** with the `subscriptions.manage` permission. Saving a month replaces its total. Unreported amounts remain blank. No payout is inferred from click volume. Enable `PARTNER_FEED_AFFILIATE=true` for a compensated partner to add a sponsored disclosure.

### Publication controls

Use one plain phrase per line. Exclusions win. Match employer names or portions of a name using words. Each category override uses `title phrase = category-slug`, for example `service writer = service-advisor`. The first matching override applies on import. Excluding existing jobs withdraws them immediately. Relaxing a rule does not resurrect a withdrawn job until it returns in a feed. A manual hide survives later imports of the same ID. Restoring a job keeps normal expiry, source status and duplicate checks in effect.

Set a maximum lifetime from the posting date or use the publisher deadline alone for snapshots. The Jobs API has a maximum of 30 days and respects an earlier stated closing time. **Delete inactive listings after** is optional and disabled by default. When set, the daily cleanup at 03:20 removes records that have passed that many days since withdrawal or expiration. Related saved jobs and individual clicks are deleted, including manual hide history. Monthly reports remain. Choose a policy that matches each publisher's agreement.

## Federal automotive openings

The `usajobs` adapter reads the public [USAJOBS Historic JOA endpoint](https://developer.usajobs.gov/api-reference/get-api-historicjoa), which includes open announcements and requires no API key. It requests [Automotive Mechanic series 5823](https://www.opm.gov/policy-data-oversight/classification-qualifications/classifying-federal-wage-system-positions/standards/5800/fws5823.pdf). It keeps announcements accepting applications, open to the public, with a city in a US state or DC. The source may also return closed jobs and overseas positions. Check the [USAJOBS terms](https://developer.usajobs.gov/guides/terms-of-service) before launch.

Use the official announcement linked from every result to confirm eligibility and deadlines. The board identifies USAJOBS, shows the retrieval date and discloses its independence. Closing dates are inclusive in US Eastern time. A multi-location announcement appears once under the first eligible city, with additional locations in its summary. No ZIP or distance is invented. Radius searches include city-only jobs matching the searched city or ZIP’s primary city, after measured results in Nearest order.

## Approved dealerships and partners

Obtain the publisher’s approval and its job links, attribution requirements, refresh interval and any credential before enabling distribution. Stored partner feeds use complete JSON or XML snapshots from approved HTTPS endpoints. It does not scrape job boards. [LinkedIn’s Job Posting API](https://learn.microsoft.com/en-us/linkedin/talent/job-postings/api/overview?view=li-lts-2026-04) and [ZipRecruiter’s partner Jobs API](https://www.ziprecruiter.com/partner/documentation/job-api/) describe managing postings on their networks. Neither is configured as a backfill source here.

Configure the following in the server environment. The bearer token is optional. Keep it out of the URL and source control.

```dotenv
PARTNER_FEED_DRIVER=json
PARTNER_FEED_AFFILIATE=false
PARTNER_FEED_NAME="Example Dealer Group"
PARTNER_FEED_URL=https://feeds.example.com/us-jobs.json
PARTNER_FEED_TOKEN=
PARTNER_JOB_HOSTS=careers.example.com,apply.example.com
```

After a configuration change, clear or rebuild Laravel’s config cache. For additional partners, copy the JSON entry in `config/job-feeds.php` with a new slug and distinct environment variables. Keep the same slug as a publisher changes endpoints. Never reuse a slug for a different publisher.

### Example response

```json
{
  "complete": true,
  "count": 1,
  "jobs": [
    {
      "id": "shop-371",
      "industry": "automotive",
      "country": "US",
      "company": "Example Dealer Group",
      "title": "Service Advisor",
      "category": "service-advisor",
      "employment_type": "full-time",
      "workplace": "onsite",
      "city": "Denver",
      "state": "CO",
      "zip": "80202",
      "url": "https://careers.example.com/jobs/shop-371",
      "published_at": "2026-12-15T09:00:00-07:00",
      "expires_at": "2027-01-15T09:00:00-07:00",
      "summary": "Coordinate repairs and keep customers informed.",
      "pay_basis": "hourly",
      "pay_min_cents": 2400,
      "pay_max_cents": 3200
    }
  ]
}
```

- Include every current job in one complete snapshot. Count all rows before filtering. An explicit complete snapshot of zero jobs withdraws every previous job from that source. Limit each feed to 2,500 jobs and 8 MB per response. Redirects are disabled.
- Supply a stable string ID per job, up to 180 letters, numbers, dots, colons, underscores or hyphens. The same ID refreshes the same record. Duplicate IDs fail validation.
- Include country and industry on each row. Only `US` and `automotive` are eligible. Use active category and employment type slugs from [the taxonomy seeder](../database/seeders/JobTaxonomySeeder.php). The industry classification comes from the approved publisher.
- On-site and hybrid rows need a city and state code. ZIP is optional and must match the state. For remote jobs use `workplace: remote`, omit local fields and provide an optional `eligible_states` list of US state codes. An omitted list means nationwide.
- Provide timestamps including seconds and an offset or Z. Set a real closing time. Future and expired jobs are skipped. Summary and pay are optional. Express pay in USD cents and include a [pay basis](../app/Enums/PayBasis.php) when supplying amounts.
- Use an HTTPS job details link on an exact host listed in `PARTNER_JOB_HOSTS`. The board preserves the URL, attributes the source and rechecks visibility before redirecting.

### XML and live providers

Choose `PARTNER_FEED_DRIVER=xml` for an approved UTF-8 XML snapshot using the same field names. Reject DTDs, namespaces, nested data other than eligible states and incomplete snapshots. The server needs SimpleXML.

```xml
<jobs complete="true" count="1">
  <job>
    <id>shop-371</id><industry>automotive</industry><country>US</country>
    <title>Service Advisor</title><company>Example Dealer Group</company>
    <category>service-advisor</category><employment_type>full-time</employment_type>
    <city>Denver</city><state>CO</state>
    <url>https://careers.example.com/jobs/shop-371</url>
    <published_at>2026-12-15T09:00:00-07:00</published_at>
    <expires_at>2027-01-15T09:00:00-07:00</expires_at>
  </job>
</jobs>
```

Remote XML jobs can include `<eligible_states><state>CO</state></eligible_states>`.

Choose `PARTNER_FEED_DRIVER=live` for a publisher that supports the JSON format above on demand. Activate it on the admin page. The server only queries that provider when a candidate clicks its search button. It sends a GET with `country=US`, `q`, `location`, `radius` in miles and `limit` (default 10, maximum 25). The provider returns a complete page with its matching count. CarBizJobs checks job URLs, filters the results, removes duplicates against stored listings, and returns temporary results without saving partner jobs. Live results use encrypted 15-minute outbound tickets. Only monthly click totals persist. These results do not contribute to stored job counts, facets or alerts.

These contracts target agreed partner formats. A vendor using another schema, required user attributes or different tracking rules will need its own adapter and approval. No third-party affiliate accounts are connected by default.

## Operation and recovery

```sh
php artisan jobs:sync usajobs --preview
php artisan jobs:sync usajobs --enable
php artisan jobs:sync partner --preview
php artisan jobs:sync partner --enable
php artisan jobs:sync
```

Run only the commands for sources you intend to use. The final command manually refreshes all enabled stored feeds and can spend credits. Laravel runs `jobs:sync --scheduled` every six hours. Local development skips The Jobs API by default. The other enabled stored feeds keep their schedules. Set `THEJOBSAPI_SCHEDULED_SYNC=true` only to opt into local automatic credit use, or set it to false to disable automatic imports in another environment. Run `herd composer workers` during local development. In production run `php artisan schedule:run` every minute from the project directory. Manual sync and preview work without a queue worker.

A per-source lock prevents overlapping imports. Invalid snapshots or failed downloads leave the previous inventory in place. Check import history for errors. Only complete snapshots withdraw missing jobs by omission. Pausing a source, removing its configuration or going 36 hours without a successful update hides its imported listings. Resync to recover. Local demo jobs are independent of these commands.

The board compares normalized company name, title and city/state or remote eligibility. A live direct listing takes priority even if confidential. Higher provider priority wins for stored duplicates. Ties go to the earliest available copy. This heuristic can merge distinct openings with identical attributes or miss jobs with materially different wording. Eligible counts include updates and suppressed duplicates. Visible counts reflect public results.
