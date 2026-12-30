<?php

use App\Models\Employer;
use App\Models\JobSource;
use Database\Seeders\JobBoardSeeder;
use Illuminate\Foundation\Vite;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Tests\InMemoryTestCase;

uses(InMemoryTestCase::class);

test('the job board renders a representative mix of direct and partner jobs', function () {
    config(['job-feeds' => []]);
    Http::preventStrayRequests();
    app(Vite::class)->useHotFile(storage_path('framework/benchmark.hot'));
    $this->seed(JobBoardSeeder::class);
    $this->freezeTime();

    $size = max(100, min(100000, (int) (getenv('CBJ_BENCH_JOBS') ?: 10000)));
    $runs = max(1, min(50, (int) (getenv('CBJ_BENCH_RUNS') ?: 5)));
    $companies = Employer::factory()->active()->count(40)->create()->modelKeys();
    $source = JobSource::factory()->create(['is_enabled' => true]);
    $places = DB::table('zip_codes')->whereNotNull('latitude')->orderBy('code')->get(['code', 'city', 'state_code']);
    $denver = $places->firstWhere('code', '80202');
    $categories = DB::table('job_categories')->orderBy('id')->get();
    $types = DB::table('employment_types')->orderBy('id')->pluck('id');

    foreach (['job_listings', 'external_jobs'] as $table) {
        $direct = $table === 'job_listings';
        $batch = [];
        $count = $direct ? intdiv($size, 3) : $size - intdiv($size, 3);
        for ($i = 1; $i <= $count; $i++) {
            $zip = $i % 20 === 0 ? $denver : $places[($i * 7919) % $places->count()];
            $category = $categories[$i % $categories->count()];
            $url = "https://example.invalid/jobs/$table/$i";
            $batch[] = [
                'title' => $category->name.' '.$i,
                'job_category_id' => $category->id,
                'employment_type_id' => $types[$i % 7 === 0 ? 1 : 0],
                'description' => str_repeat('Join our dealership team. ', 24),
                'apply_url' => $url,
                'zip_code' => $zip->code, 'city' => $zip->city, 'state_code' => $zip->state_code,
                'published_at' => now()->subMinutes($i % 40000),
                'expires_at' => now()->addWeek(),
                'deduplication_key' => "$table-$i",
            ] + ($direct ? [
                'employer_id' => $companies[$i % count($companies)], 'slug' => "job-$i", 'status' => 'published',
            ] : [
                'job_source_id' => $source->id, 'external_id' => (string) $i, 'company_name' => "Partner $i",
                'source_url' => $url, 'last_seen_at' => now(),
            ]);
            if (count($batch) === 50 || $i === $count) {
                DB::table($table)->insert($batch);
                $batch = [];
            }
        }
    }

    DB::statement('ANALYZE');
    printf("\njobs=%d runs=%d per scenario, one warmup excluded\n", $size, $runs);
    foreach ([
        'board' => [],
        'keyword' => ['q' => 'Technician'],
        'zip' => ['location' => '80202', 'radius' => 25, 'sort' => 'nearest'],
        'city' => ['location' => 'Denver, CO', 'radius' => 25],
        'alias' => ['location' => 'Shamong', 'radius' => 0],
    ] as $name => $filters) {
        $url = route('jobs.index', $filters);
        $this->get($url)->assertOk();
        $times = [];
        $firstTotal = null;
        for ($i = 0; $i < $runs; $i++) {
            DB::flushQueryLog();
            DB::enableQueryLog();
            $start = hrtime(true);
            $page = $this->get($url);
            $times[] = (hrtime(true) - $start) / 1e6;
            DB::disableQueryLog();
            $log = DB::getQueryLog();
            $page->assertOk();
            preg_match('/(\d+) jobs? found/', $page->getContent(), $matches);
            expect($matches)->toHaveKey(1);
            $total = (int) $matches[1];
            $firstTotal ??= $total;
            expect($total)->toBe($firstTotal);
            if ($name === 'board') {
                expect($total)->toBe($size);
            } elseif ($name !== 'alias') {
                expect($total)->toBeGreaterThan(0)->toBeLessThan($size);
            }
        }
        sort($times);
        $median = ($times[intdiv($runs - 1, 2)] + $times[intdiv($runs, 2)]) / 2;
        printf("scenario=%s matches=%d median=%.1fms p95=%.1fms queries=%d bytes=%d\n",
            $name, $total, $median, $times[(int) ceil(.95 * $runs) - 1], count($log), strlen($page->getContent()));

        if (getenv('CBJ_BENCH_PLAN')) {
            foreach ($log as $query) {
                printf("  %.1fms %.120s\n", $query['time'], $query['query']);
                if (str_starts_with($query['query'], 'select') && str_contains($query['query'], 'job_category_id') && str_contains($query['query'], 'group by')) {
                    foreach (DB::select('EXPLAIN QUERY PLAN '.$query['query'], $query['bindings']) as $step) {
                        echo '    '.$step->detail.PHP_EOL;
                    }
                }
            }
        }
    }
});
