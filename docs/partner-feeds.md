# Partner feeds

Open **Partner feeds** on the admin host to preview counts, enable a source, see the latest import results, sync now, or pause publication. Access requires `admin.access`, `settings.manage` and `jobs.moderate`. New sources are paused until the first successful activation. Preview downloads and validates the response without writing records. No API keys or feed URLs are editable through the admin screen.

## Federal automotive openings

The `usajobs` adapter reads the public [USAJOBS Historic JOA endpoint](https://developer.usajobs.gov/api-reference/get-api-historicjoa), which includes open announcements and requires no API key. It requests [Automotive Mechanic series 5823](https://www.opm.gov/policy-data-oversight/classification-qualifications/classifying-federal-wage-system-positions/standards/5800/fws5823.pdf). It keeps announcements accepting applications, open to the public, with a city in a US state or DC. The source may also return closed jobs and overseas positions. Check the [USAJOBS terms](https://developer.usajobs.gov/guides/terms-of-service) before launch.

Use the official announcement linked from every result to confirm eligibility and deadlines. The board identifies USAJOBS, shows the retrieval date and discloses its independence. Closing dates are inclusive in US Eastern time. A multi-location announcement appears once under the first eligible city, with additional locations in its summary. No ZIP or distance is invented. Radius searches include city-only jobs matching the searched city or ZIP’s primary city, after measured results in Nearest order.

## Approved dealerships and partners

Obtain the publisher’s approval and its job links, attribution requirements, refresh interval and any credential before enabling distribution. This integration consumes complete JSON snapshots from approved HTTPS endpoints. It does not scrape job boards. [LinkedIn’s Job Posting API](https://learn.microsoft.com/en-us/linkedin/talent/job-postings/api/overview?view=li-lts-2026-04) and [ZipRecruiter’s partner Jobs API](https://www.ziprecruiter.com/partner/documentation/job-api/) describe managing postings on their networks. Neither is configured as a backfill source here.

Configure the following in the server environment. The bearer token is optional. Keep it out of the URL and source control.

```dotenv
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

## Operation and recovery

```sh
php artisan jobs:sync usajobs --preview
php artisan jobs:sync usajobs --enable
php artisan jobs:sync partner --preview
php artisan jobs:sync partner --enable
php artisan jobs:sync
```

Run only the commands for sources you intend to use. The final command refreshes all enabled configured feeds. Laravel schedules that command every six hours. Keep `php artisan schedule:work` running during local development for automatic refreshes. In production run `php artisan schedule:run` every minute from the project directory. Manual sync and preview work without a queue worker.

A per-source lock prevents overlapping imports. Invalid snapshots or failed downloads leave the previous inventory in place. Check import history for errors. Only a successful full sync withdraws missing jobs. Pausing a source, removing its configuration or going 36 hours without a successful update hides its imported listings. Resync to recover. Local demo jobs are independent of these commands.

The board compares normalized company name, title and city/state or remote eligibility. A live direct listing takes priority even if confidential. The first available partner copy wins when two feeds match. This heuristic can merge distinct openings with identical attributes or miss jobs with materially different wording. Eligible counts include updates and suppressed duplicates. Visible counts reflect public results.
