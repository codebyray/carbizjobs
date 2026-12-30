# Job board performance

## Reproduce the measurements

Use the project PHP and Node versions with Composer and npm dependencies installed. Run one benchmark at a time on an otherwise idle machine.

```sh
npm run build
composer benchmark:jobs
CBJ_BENCH_JOBS=50000 CBJ_BENCH_RUNS=10 composer benchmark:jobs
CBJ_BENCH_PLAN=1 composer benchmark:jobs
```

[The benchmark](../tests/Performance/JobBoardTest.php) requires the testing environment and an in-memory SQLite database. It seeds the US ZIP directory, job categories and 40 employers, then creates roughly one third direct listings and two thirds partner jobs. Every twentieth job uses Denver ZIP 80202. The benchmark blocks outbound Laravel HTTP requests and uses array cache, mail and sessions.

Set `CBJ_BENCH_JOBS` from 100 to 100,000 and `CBJ_BENCH_RUNS` from 1 to 50. Each scenario warms up once before measurement. Timings include the Laravel request, queries and rendering. Query counts and HTML bytes describe the last response. The plan option includes SQL timings and SQLite query plans for the grouped filter counts.

## Local comparison

Medians in milliseconds for five measured requests per scenario. Both 10,000-listing runs returned the same match totals.

| Search | Matches at 10k | Before at 10k | After at 10k | Queries at 10k, before → after | After at 50k |
| --- | ---: | ---: | ---: | ---: | ---: |
| All jobs | 10,000 | 74.6 | 69.5 | 12 → 8 | 147.0 |
| Technician | 1,147 | 83.2 | 70.9 | 13 → 9 | 158.3 |
| 80202 within 25 miles, nearest first | 538 | 99.3 | 54.6 | 14 → 10 | 67.6 |
| Denver, CO within 25 miles | 538 | 79.7 | 56.4 | 17 → 12 | 67.4 |
| Shamong, exact city alias | 0 | 31.4 | 27.9 | 12 → 7 | 61.6 |

These are sequential in-process samples. CPU contention changes results, and five runs give a very noisy p95. For launch, measure concurrent traffic on staging with representative MySQL data, promotions, signed-in users and the production cache driver. Check p95 latency, errors and rows examined for broad searches and dense markets. Compare MySQL `EXPLAIN` for direct and partner queries separately. The optimizer may favor a scan on a small table.

## Deployment and maintenance

- Run `php artisan migrate` to add the combined ZIP and expiration indexes on both listing tables. Schedule index creation when database load is low on a large installation.
- Radius filtering uses a bounding box and great-circle distance. On MySQL, searches with up to 500 matching ZIPs reuse a single list across the direct and partner queries. Larger searches keep the entire set in SQL. The results query adds distance after filter counts, preserving same-city listings that lack ZIPs.
- The shared cache holds filter options for 15 minutes and ZIP aliases for one hour. Model saves and deletes invalidate entries after commit. After bulk writes bypassing model events, call `App\Support\JobReferenceData::forgetFilters()` for taxonomy or state changes and `App\Support\JobReferenceData::forgetAliases()` for ZIP changes. The location seeder handles both. Results, counts, promotions and candidate state stay live.
- Run `npm run build` and deploy the manifest with the assets. The home and search pages load dedicated Vite entries. The local build reduced gzip sizes from 79.2 to 16.5 kB for CSS and roughly 9.2 to 3.0 kB for JavaScript. These figures exclude Livewire, fonts, images and HTML. When adding a new Blade partial outside the scanned paths, update the sources in `resources/css/job-board.css` and run `composer test:browser`.
- [Feature tests](../tests/Feature/JobBoard/PerformanceTest.php) enforce a 12-query ceiling for a warm anonymous MySQL ZIP search with a full results page. They also check cache invalidation, distance ordering and immediate listing removal. Use these deterministic checks in CI and compare timings separately.
