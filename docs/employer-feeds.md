# Employer job feeds

## Connect a source

1. Open **Job feeds** at `/job-feeds` on the app host as the verified owner of an approved company. The owner needs permission to view, create, edit, submit and unpublish jobs. There is one feed per company.
2. Select JSON or XML, enter the public HTTPS address and the exact hostname where candidates apply, then choose **Submit for approval**. Use a stable endpoint with a plain path. Keep secrets, passwords, query parameters and fragments out of the address. The worker needs PHP cURL and a public IPv4 address for the source. Downloads reject redirects.
3. Under **Job board → Employer feeds** at `/employer-feeds` on the admin host, a separate administrator with settings and job moderation permissions checks company ownership, publisher authorization and both domains. Approval queues the first sync. Source changes require another review. Rejection and revocation stop syncing and close pending and published jobs from this source. Staff decisions are audited.
4. The Laravel scheduler runs `php artisan employer-feeds:sync` every six hours. It queues approved, active feeds on the default queue. Keep the scheduler and Horizon running. Restart long-running workers after deployment. This command is independent of the paid partner import command.
5. **Sync now** queues a refresh. **Pause sync** leaves current jobs in place until their closing dates. **Resume sync** requests an immediate refresh. Pausing or editing a feed invalidates queued or in-flight work for its previous revision. If the company or account loses access, imports stop.

## Snapshot contract

Use the [partner JSON and XML examples](partner-feeds.md#example-response) or expand the examples in **Job feeds**. Send the complete set of open positions on every request with a matching integer count, up to 250 rows and 8 MiB. Do not paginate. Use a separate stable ID for each location. IDs are case-insensitive.

- Each open row requires `id`, `title` (150 characters maximum), `industry` set to `automotive`, `country` set to `US`, active `category` and `employment_type` slugs, `published_at`, `expires_at` and an HTTPS `url` on the approved application hostname. Omit `company` or use the exact approved company name.
- Use `onsite` or `hybrid` with a city and state. Add a five-digit ZIP for distance searches. For `remote`, omit local fields and optionally supply `eligible_states`. See [job categories and employment types](../database/seeders/JobTaxonomySeeder.php).
- Optional fields include `summary`, `description` (up to 15,000 bytes), `pay_basis`, `pay_min_cents`, `pay_max_cents` and `link_type` (`apply` or `details`). Applications go to the employer's website. Use the regular job form for Quick Apply.
- Remove a closed job from the snapshot or include a row such as `{"id":"service-12","status":"closed"}`. Include explicit closures in the count. Future or expired positions are excluded. **An explicit complete snapshot with zero rows closes all published and pending jobs managed by this feed.** Return an error if a full export cannot be produced.

## Automotive fields

These optional keys are shared by employer feeds and the CSV importer. Send each key directly on the job record. Use an array of strings in JSON or separate items with `|` in XML and CSV. Each list accepts up to 20 distinct items with at most 80 characters each. Avoid commas, pipes, markup and control characters within an item.

| Field | Values |
| --- | --- |
| `ase_certifications`, `manufacturer_certifications` | Required credentials, for example `A5|A6` or `Ford Senior Master` |
| `preferred_ase_certifications`, `preferred_manufacturer_certifications` | Optional credentials. Keep each credential in just one list per certification type. |
| `required_skills`, `preferred_skills` | Job skills such as `Welding` or `Reading wiring diagrams` |
| `required_specialties`, `preferred_specialties` | Candidate specialties such as `Diesel diagnostics` or `EV service` |
| `required_equipment`, `preferred_equipment` | Equipment the candidate should have used, such as `Alignment rack` |
| `vehicle_brands`, `specialties` | Shop descriptions only, for example `Ford\|Lincoln` and `Diesel\|Diagnostics` |
| `experience_years` | Minimum whole years from 0 to 60. Zero means no experience required. |
| `guaranteed_hours` | Whole hours guaranteed per week from 1 to 168 |
| `work_schedule` | `day`, `evening`, `night`, `rotating`, `flexible` or `four_tens` |
| `weekends` | `none`, `occasional`, `rotating`, `saturday`, `sunday` or `required` |
| `tool_allowance`, `uniform_allowance`, `sign_on_bonus` | Whole US dollars from 1 to 9,999,999. Allowances are annual and the bonus is one-time. |
| `paid_training`, `certification_reimbursement`, `relocation_assistance` | JSON booleans or `yes` and `no`. Omit unknown values. |

Within each category, put an item in either the required list or the preferred list. Entries differing only in case or spacing count as duplicates.

Use `pay_basis` of `flat_rate` for flat-rate pay. The wage fields in feeds remain in cents. CSV wage columns use dollars. Incentives are separate from wages.

For example, use `"vehicle_brands": ["Ford", "Lincoln"]` in JSON or `<vehicle_brands>Ford|Lincoln</vehicle_brands>` in XML. Omitting a previously supplied field clears it on the next successful full sync. An invalid automotive field rejects the snapshot and preserves current listings. In a CSV, only the affected row is skipped.

## Review and maintenance

Imported openings appear on the employer dashboard as direct listings. New and changed jobs follow **Review new submissions before publication**. When review is required, a changed job leaves the board until approved, ending any active paid placement. A correction to a rejected job always returns to staff. Unchanged jobs keep their status. Turning posting off blocks new jobs and updates while still allowing closures.

The first publication starts the free listing term. A source deadline can shorten it. A sync or repeat approval never renews it. Edit the original source to change a role. Manual closures, withdrawals, deletions and expired terms are respected on subsequent imports. A genuinely new requisition needs a new ID. Matching company, title and location records are skipped to protect existing listings.

**Import history** records the time, trigger, revision, additions, updates, closures, unchanged and skipped jobs or the failure message. A failed import leaves all listings intact. The first failure in each incident alerts the owner and feed administrators through their existing notification preferences. A successful sync resets the alert. Correct the cause and choose **Sync now**.

For future ATS connectors, map a complete source export to the same stable ID and normalized fields as `EmployerSnapshot` before reconciliation. Never pass an incremental page to the full snapshot reconciler.
