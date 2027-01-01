<?php

use App\Enums\EmployerStatus;
use App\Livewire\JobBoard;
use App\Models\Department;
use App\Models\ExternalJob;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\State;
use App\Models\ZipCode;
use App\Services\StripeCheckout;
use Database\Seeders\JobTaxonomySeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed(JobTaxonomySeeder::class);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'NY', 'name' => 'New York']]);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]', 'latitude' => 33.91, 'longitude' => -117.18]);
    $this->opening = JobListing::factory()->published()->create([
        'summary' => 'Repair domestic vehicles.',
        'description' => "Inspect vehicles.\nMaintain records.",
        'pay_basis' => 'hourly', 'pay_min_cents' => 2550, 'pay_max_cents' => 3500,
    ]);
    $this->schema = function ($response) {
        $response->assertOk();
        preg_match_all('~<script type="application/ld\+json">(.*?)</script>~s', $response->getContent(), $matches);
        expect($matches[1])->toHaveCount(1);

        return json_decode($matches[1][0], true, flags: JSON_THROW_ON_ERROR);
    };
});

test('board links and legacy and stale bookmarks resolve to one current address without recording a click', function () {
    $job = $this->opening;
    $old = $job->publicUrl();
    expect($old)->toBe(route('home').'/jobs/automotive-technician-moreno-valley-ca-'.$job->id);
    $this->get(route('home'))->assertSee('href="'.$old.'"', false)->assertDontSee('JobPosting');
    $legacy = route('jobs.show', ['direct', $job->id]);
    $this->get($legacy)->assertStatus(301)->assertRedirect($old);
    $job->update(['title' => 'F&I Assistant / Manager']);
    $this->get($old)->assertStatus(301)->assertRedirect($job->publicUrl());
    $this->get($legacy)->assertStatus(301)->assertRedirect($job->publicUrl());
    $this->get($job->publicUrl().'?utm_source=board')->assertOk()->assertSee('rel="canonical" href="'.$job->publicUrl().'"', false);
    $this->assertDatabaseCount('job_clicks', 0);
    $job->employer->forceFill(['status' => EmployerStatus::Suspended])->save();
    $this->get($legacy)->assertNotFound();
    $this->get($old)->assertNotFound();
    $this->get($job->publicUrl())->assertNotFound();
});

test('structured data matches the visible position, location, compensation and expiry', function () {
    $job = $this->opening;
    $related = JobListing::factory()->published()->create(['title' => 'Service Technician']);
    $schema = ($this->schema)($this->get($job->publicUrl())->assertSee($related->publicUrl())->assertSee('Apply now')->assertSee('$25.50'));
    expect($schema['@type'])->toBe('JobPosting')
        ->and($schema['url'])->toBe($job->publicUrl())
        ->and($schema['hiringOrganization']['name'])->toBe($job->employer->name)
        ->and($schema['datePosted'])->toBe($job->published_at->toAtomString())
        ->and($schema['validThrough'])->toBe($job->expires_at->toAtomString())
        ->and($schema['description'])->toContain('<p>', '<br>', 'Inspect vehicles.')
        ->and($schema['jobLocation']['address'])->toMatchArray(['addressCountry' => 'US', 'addressLocality' => 'Moreno Valley', 'addressRegion' => 'CA', 'postalCode' => '92555'])
        ->and($schema['employmentType'])->toBe('FULL_TIME')
        ->and($schema['baseSalary']['value'])->toMatchArray(['unitText' => 'HOUR', 'minValue' => 25.5, 'maxValue' => 35]);
    $this->travel(31)->days();
    $this->get($job->publicUrl())->assertNotFound();
    $this->get(route('sitemap'))->assertDontSee($job->publicUrl());
});

test('remote roles honor restrictions and private employer details never reach metadata', function () {
    $job = $this->opening;
    $job->employer->update(['name' => 'Secret Dealer', 'description' => 'Hidden company biography']);
    $job->update(['is_confidential' => true, 'workplace' => 'remote', 'eligible_states' => ['CA', 'NY'], 'city' => null, 'state_code' => null, 'zip_code' => null,
        'pay_max_cents' => null, 'description' => 'Work online </script><script>alert(123)</script>']);
    $html = $this->get($job->publicUrl())->assertDontSee('Secret Dealer')->assertDontSee('Hidden company biography')
        ->assertDontSee('</script><script>alert(123)', false)->assertDontSee($job->apply_url);
    $schema = ($this->schema)($html);
    expect($schema['hiringOrganization'])->toBe(['@type' => 'Organization', 'name' => 'confidential'])
        ->and($schema)->not->toHaveKeys(['jobLocation', 'baseSalary'])
        ->and($schema['jobLocationType'])->toBe('TELECOMMUTE')
        ->and(array_column($schema['applicantLocationRequirements'], 'name'))->toBe(['California, US', 'New York, US']);
    $job->update(['eligible_states' => null]);
    expect(($this->schema)($this->get($job->publicUrl()))['applicantLocationRequirements'])->toBe(['@type' => 'Country', 'name' => 'US']);
    $this->get(route('jobs.place', 'california'))->assertNotFound();
});

test('partner pages, demo listings, filtered boards, accounts and outbound URLs stay out of search results', function () {
    $partner = ExternalJob::factory()->for(JobSource::factory()->create(['is_enabled' => true]), 'source')->create(['title' => 'Shop Manager', 'description' => 'Lead a team']);
    $demo = JobListing::factory()->published()->create(['apply_url' => 'https://carbizjobs.invalid/sample', 'description' => 'Example']);
    $this->get(route('jobs.show', ['partner', $partner->id]))->assertStatus(301)->assertRedirect($partner->publicUrl());
    $this->get($partner->publicUrl())->assertHeader('X-Robots-Tag', 'noindex, follow')->assertSee('noindex')->assertDontSee('JobPosting')
        ->assertSee('Departments')->assertSee('Listed via')->assertSee('Partner listing')
        ->assertSee(route('jobs.out', ['partner', $partner->id]))->assertDontSee('Follow employer');
    $this->get($demo->publicUrl())->assertOk()->assertSee('noindex')->assertDontSee('JobPosting');
    $this->get(route('login'))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(route('jobs.index'))->assertDontSee('name="robots"', false)->assertDontSee('rel="preload" href="'.asset('images/automotive.webp').'"', false);
    $this->get(route('jobs.index', ['q' => 'technician']))->assertSee('noindex')->assertSee('rel="canonical" href="'.route('jobs.index').'"', false);
    $this->get(route('jobs.out', ['direct', $this->opening->id]))->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(route('sitemap'))->assertDontSee($demo->publicUrl())->assertDontSee($partner->publicUrl())->assertDontSee('/out');
});

test('only populated public directories are linked and every sitemap entry resolves', function () {
    $job = $this->opening;
    $second = JobListing::factory()->published()->create(['title' => 'Second technician']);
    $draft = JobListing::factory()->create();
    $this->get(route('robots'))->assertOk()->assertSee('Sitemap: '.route('sitemap'));
    $this->get('https://app.carbizjobs.test/robots.txt')->assertSee('Disallow: /')->assertDontSee('Sitemap');
    $map = $this->get(route('sitemap'))->assertOk()->assertHeader('Content-Type', 'application/xml; charset=UTF-8')
        ->assertDontSee($draft->publicUrl())->assertSee($job->publicUrl());
    $xml = simplexml_load_string($map->getContent());
    $urls = array_map(fn ($node) => (string) $node->loc, iterator_to_array($xml->url, false));
    $careerUrls = [route('careers.index'), ...Department::pluck('slug')->map(fn ($slug) => route('careers.show', $slug))];
    expect($urls)->toHaveCount(21 + count($careerUrls))->toContain(route('training.index'), route('for-candidates'), route('apprenticeships.index'))->toContain(...$careerUrls)
        ->toContain(route('pricing'), route('info.about'), route('info.contact'), route('info.accessibility'), route('jobs.department', 'technicians'), route('employers'), route('companies.index'), $job->employer->publicUrl(), $second->employer->publicUrl(),
            route('jobs.place', ['california', 'moreno-valley']),
            route('jobs.category.place', ['automotive-technician', 'california', 'moreno-valley']),
            route('jobs.category.place', ['automotive-technician', 'california']));
    $this->get(route('jobs.department', 'technicians'))->assertOk()->assertSee('Second technician')
        ->assertDontSee('noindex, follow')->assertHeaderMissing('X-Robots-Tag');
    foreach ($urls as $url) {
        $this->get($url)->assertOk()->assertSee('rel="canonical" href="'.$url.'"', false);
    }
    $city = route('jobs.category.place', ['automotive-technician', 'california', 'moreno-valley']);
    $trail = ($this->schema)($this->get($city));
    expect($trail['@type'])->toBe('BreadcrumbList')
        ->and(array_column($trail['itemListElement'], 'position'))->toBe([1, 2, 3, 4])
        ->and(array_column($trail['itemListElement'], 'item'))->toBe([
            route('jobs.index'), route('jobs.category', 'automotive-technician'),
            route('jobs.category.place', ['automotive-technician', 'california']), $city,
        ]);
    $this->get(route('jobs.place', 'california'))->assertSee('Second technician')->assertDontSee('JobPosting');
    $this->get(route('jobs.place', 'new-york'))->assertNotFound();
    $this->get(route('jobs.place', ['california', 'riverside']))->assertNotFound();
    $this->get(route('jobs.place', ['california', 'page' => 2]))->assertNotFound();
    $this->get(route('sitemap.jobs', 2))->assertNotFound();
    $job->category->forceFill(['is_active' => false])->save();
    $this->get(route('jobs.category', 'automotive-technician'))->assertNotFound();
    $this->get(route('sitemap'))->assertDontSee('/jobs/category/');
});

test('national categories show direct and partner jobs with canonical breadcrumbs and indexing limited to direct inventory', function () {
    $category = JobCategory::whereSlug('sales-management')->sole();
    $url = route('jobs.category', $category->slug);
    $mapEntry = '<loc>'.$url.'</loc>';
    $this->get($url)->assertOk()->assertSee('No jobs match')->assertSee('Get alerts for this search')
        ->assertHeader('X-Robots-Tag', 'noindex, follow')->assertDontSee('BreadcrumbList');
    $this->get(route('jobs.category', 'missing-role'))->assertNotFound();

    $source = JobSource::factory()->create(['is_enabled' => true]);
    ExternalJob::factory()->for($source, 'source')->create(['job_category_id' => $category->id, 'title' => 'Partner sales lead']);
    $this->get($url)->assertOk()->assertSee('Sales Management jobs in the automotive industry')
        ->assertSee('rel="canonical" href="'.$url.'"', false)->assertSee('Partner sales lead')
        ->assertSee('1 job found')->assertSee('noindex, follow')->assertDontSee('BreadcrumbList')
        ->assertDontSee($this->opening->publicUrl());
    $this->get(route('sitemap'))->assertDontSee($mapEntry, false);

    $direct = JobListing::factory()->published()->remote()->create(['title' => 'National sales lead', 'job_category_id' => $category->id]);
    $page = $this->get($url)->assertOk()->assertHeaderMissing('X-Robots-Tag')->assertDontSee('name="robots"', false)
        ->assertSee('2 jobs found')->assertSeeInOrder(['National sales lead', 'Partner sales lead'])
        ->assertSee('aria-label="Breadcrumb"', false)->assertSee('Remove Sales Management')->assertDontSee('JobPosting');
    $schema = ($this->schema)($page);
    expect($schema['@type'])->toBe('BreadcrumbList')
        ->and(array_column($schema['itemListElement'], 'item'))->toBe([route('jobs.index'), route('jobs.department', 'sales'), $url]);
    $this->get(route('sitemap'))->assertSee($mapEntry, false);
    $this->get($url.'?workplace=remote')->assertOk()->assertSee('1 job found')->assertSee($direct->publicUrl())
        ->assertDontSee('Partner sales lead')->assertHeader('X-Robots-Tag', 'noindex, follow')
        ->assertSee('rel="canonical" href="'.$url.'"', false)->assertDontSee('BreadcrumbList');
    $direct->update(['apply_url' => 'https://carbizjobs.invalid/sample']);
    $this->get($url)->assertOk()->assertSee('noindex, follow');
    $this->get(route('sitemap'))->assertDontSee($mapEntry, false);
    $category->department->forceFill(['is_active' => false])->save();
    $this->get($url)->assertNotFound();
});

test('category redirects preserve search filters and never override the category in the path', function () {
    $url = route('jobs.category', 'sales-management');
    $this->get('/?category=sales-management')->assertStatus(301)->assertRedirect($url);
    $this->get('/jobs?category=sales-management')->assertStatus(301)->assertRedirect($url);
    $filters = '?q=sales%20lead&radius=0&location=Denver&type=full-time&sort=oldest&utm_source=test';
    $this->get('/jobs'.$filters.'&category=sales-management')->assertStatus(301)->assertRedirect($url.$filters);
    $this->get('/jobs/department/sales?category=sales-management')->assertStatus(301)->assertRedirect($url.'?department=sales');
    $this->get($url.'?category=parts-counter&pay=listed')->assertStatus(301)->assertRedirect($url.'?pay=listed');
    $this->get(route('jobs.category.place', ['automotive-technician', 'california']))->assertOk()
        ->assertSee(route('jobs.category', 'automotive-technician').'?location=California');
});

test('large sitemaps split into reachable pages with stable boundaries', function () {
    $attributes = $this->opening->getAttributes();
    unset($attributes['id']);
    foreach (array_chunk(range(1, 2500), 25) as $numbers) {
        DB::table('job_listings')->insert(array_map(fn ($n) => ['slug' => 'example-job-'.$n] + $attributes, $numbers));
    }
    $last = JobListing::latest('id')->firstOrFail();
    $this->get(route('sitemap'))->assertOk()->assertSee('<sitemapindex', false)
        ->assertSee(route('sitemap.jobs', 1))->assertSee(route('sitemap.jobs', 2));
    $this->get(route('sitemap.jobs', 1))->assertOk()->assertSee($this->opening->publicUrl())->assertDontSee($last->publicUrl());
    $this->get(route('sitemap.jobs', 2))->assertOk()->assertSee($last->publicUrl())->assertDontSee($this->opening->publicUrl());
    $this->get(route('sitemap.jobs', 3))->assertNotFound();
});

test('reusing facet totals preserves pagination and counts multi-state remote positions once', function () {
    JobListing::factory()->count(10)->published()->create(['employer_id' => $this->opening->employer_id]);
    JobListing::factory()->published()->create(['workplace' => 'remote', 'eligible_states' => ['CA', 'NY'], 'state_code' => null, 'zip_code' => null, 'city' => null]);
    DB::enableQueryLog();
    $component = Livewire::test(JobBoard::class)->assertViewHas('direct', fn ($jobs) => $jobs->total() === 12 && $jobs->count() === 10);
    $queries = collect(DB::getQueryLog())->pluck('query');
    DB::disableQueryLog();
    expect($queries->filter(fn ($q) => preg_match('/from ["`]?employment_types["`]?/i', $q)))->toHaveCount(1);
    expect($queries->filter(fn ($q) => str_contains($q, 'count(*) as aggregate') && str_contains($q, 'job_listings')))->toBeEmpty();
    $component->call('setPage', 2, 'directPage')->assertViewHas('direct', fn ($jobs) => $jobs->count() === 2)
        ->set('states', 'CA,NY')->assertSee('12 jobs found')->set('states', 'NY')->assertSee('1 job found');
});

test('launch preflight reports demo data without sending jobs or showing credentials', function () {
    Http::fake();
    Queue::fake();
    config(['promotions.stripe_secret' => 'sk_test_hidden', 'promotions.webhook_secret' => 'whsec_private']);
    $this->opening->update(['apply_url' => 'https://carbizjobs.invalid/example']);
    $this->artisan('jobs:launch-check')->expectsOutputToContain('[CHECK] No demo accounts')
        ->doesntExpectOutputToContain('sk_test_hidden')->doesntExpectOutputToContain('whsec_private')->assertFailed();
    Http::assertNothingSent();
    Queue::assertNothingPushed();
    $this->app->detectEnvironment(fn () => 'production');
    expect(StripeCheckout::enabled())->toBeFalse();
});
