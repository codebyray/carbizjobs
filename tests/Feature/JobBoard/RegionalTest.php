<?php

use App\Enums\EmployerStatus;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\State;
use App\Models\ZipCode;
use App\Support\RegionalJobs;
use Database\Seeders\JobTaxonomySeeder;

beforeEach(function () {
    $this->seed(JobTaxonomySeeder::class);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'NY', 'name' => 'New York']]);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]', 'latitude' => 33.91, 'longitude' => -117.18]);
    ZipCode::insert(['code' => '10001', 'state_code' => 'NY', 'city' => 'New York', 'aliases' => '[]', 'latitude' => 33.91, 'longitude' => -117.18]);
    $this->hub = route('jobs.locations');
    $this->stateUrl = route('jobs.place', 'california');
    $this->cityUrl = route('jobs.place', ['california', 'moreno-valley']);
    $this->departmentUrl = route('jobs.department.place', ['technicians', 'california', 'moreno-valley']);
    $this->categoryState = url('/jobs/category/automotive-technician/in/california');
    $this->categoryCity = $this->categoryState.'/moreno-valley';
    $this->legacy = url('/jobs/category/automotive-technician/california');
    $this->xml = fn ($url) => '<loc>'.$url.'</loc>';
});

test('regional indexing and sitemap eligibility follow live supply and variety', function () {
    $xml = $this->xml;
    $this->get($this->hub)->assertOk()->assertSee('No local jobs')->assertSee('noindex');
    $this->get($this->cityUrl)->assertNotFound();
    $first = JobListing::factory()->published()->create();
    $this->get($first->publicUrl())->assertSee($this->departmentUrl);
    $this->get($this->cityUrl)->assertOk()->assertSee('noindex, follow')->assertDontSee('BreadcrumbList');
    $second = JobListing::factory()->published()->create(['employer_id' => $first->employer_id]);
    $this->get($this->stateUrl)->assertHeader('X-Robots-Tag', 'noindex, follow');
    $this->get(route('sitemap'))->assertDontSee($xml($this->cityUrl), false);
    $second->update(['title' => 'Lead technician']);
    $this->get($this->cityUrl)->assertOk()->assertSee('BreadcrumbList')->assertDontSee('JobPosting')
        ->assertHeaderMissing('X-Robots-Tag')->assertSee($this->departmentUrl);
    $this->get($this->departmentUrl)->assertOk()->assertSee('noindex');
    $this->get(route('sitemap'))->assertSee($xml($this->cityUrl), false)->assertDontSee($xml($this->departmentUrl), false);
    $third = JobListing::factory()->published()->create();
    $this->get($this->departmentUrl)->assertHeaderMissing('X-Robots-Tag')->assertSee('BreadcrumbList')
        ->assertSee('rel="canonical" href="'.$this->departmentUrl.'"', false)
        ->assertSee(route('jobs.department', ['department' => 'technicians', 'radius' => '0', 'location' => 'Moreno Valley, CA']));
    $this->get(route('sitemap'))->assertSee($xml($this->departmentUrl), false)->assertDontSee($xml($this->hub), false);
    expect(RegionalJobs::sitemap(collect([$first])))->toContain($this->departmentUrl)
        ->and(RegionalJobs::sitemap(collect([$third])))->not->toContain($this->departmentUrl);
    $third->employer->forceFill(['status' => EmployerStatus::Suspended])->save();
    $this->get(route('sitemap'))->assertDontSee($xml($this->departmentUrl), false);
    $this->travel(31)->days();
    $this->get($this->departmentUrl)->assertNotFound();
    $this->get(route('sitemap'))->assertDontSee($this->stateUrl);
});

test('regional category links keep the selected role, city and state across navigation and search', function () {
    $first = JobListing::factory()->published()->create(['title' => 'Local hybrid tech', 'workplace' => 'hybrid']);
    $second = JobListing::factory()->published()->create(['title' => 'Local shop tech']);
    JobListing::factory()->published()->create(['title' => 'Distant tech', 'state_code' => 'NY', 'zip_code' => '10001']);
    JobListing::factory()->published()->create(['title' => 'Local sales job', 'job_category_id' => JobCategory::whereSlug('vehicle-sales')->sole()->id]);
    JobListing::factory()->published()->create(['city' => 'Riverside', 'job_category_id' => JobCategory::whereSlug('vehicle-sales')->sole()->id]);

    $this->get($first->publicUrl())->assertSee($this->categoryState)->assertSee($this->categoryCity)->assertDontSee($this->legacy);
    $this->get($this->stateUrl)->assertSee($this->categoryState);
    $this->get($this->cityUrl)->assertSee($this->categoryCity);
    $this->get($this->departmentUrl)->assertSee($this->categoryCity)->assertDontSee('/jobs/category/vehicle-sales/in/');
    $this->get($this->categoryState)->assertOk()->assertSee($this->categoryCity)
        ->assertDontSee($this->categoryState.'/riverside')->assertDontSee('Distant tech');
    $response = $this->get($this->categoryCity)->assertOk()->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('<h1>Automotive Technician jobs in Moreno Valley, CA</h1>', false)
        ->assertSee('rel="canonical" href="'.$this->categoryCity.'"', false)
        ->assertSee('property="og:url" content="'.$this->categoryCity.'"', false)
        ->assertSee('BreadcrumbList')->assertDontSee('JobPosting')
        ->assertSee('href="'.$first->publicUrl().'"', false)->assertDontSee('?via=search')
        ->assertSee('Local hybrid tech')->assertSee('Local shop tech')->assertDontSee('Local sales job')->assertDontSee('Distant tech')
        ->assertSee($this->cityUrl)->assertSee($this->categoryState)
        ->assertSee(route('jobs.category', ['category' => 'automotive-technician', 'radius' => '0', 'location' => 'Moreno Valley, CA']))
        ->assertSee(route('candidate.alerts.create', ['category' => 'automotive-technician', 'radius' => '0', 'location' => 'Moreno Valley, CA']));
    expect(array_column($response->viewData('breadcrumbs'), 'item'))->toBe([
        route('jobs.index'), route('jobs.category', 'automotive-technician'), $this->categoryState, $this->categoryCity,
    ]);
    expect(RegionalJobs::sitemap(collect([$first])))->toContain($this->categoryState, $this->categoryCity)
        ->and(RegionalJobs::sitemap(collect([$second])))->not->toContain($this->categoryState, $this->categoryCity);
    $this->get($this->categoryState.'/riverside')->assertNotFound();
    $first->category->forceFill(['is_active' => false])->save();
    $this->get($this->categoryCity)->assertNotFound();
    $this->get($this->legacy)->assertNotFound();
    $this->get($this->cityUrl)->assertDontSee($this->categoryCity);
});

test('regional category indexing depends on distinct local supply at each level', function () {
    $this->get($this->legacy)->assertNotFound();
    $job = JobListing::factory()->published()->create();
    JobListing::factory()->published()->create(['employer_id' => $job->employer_id]);
    JobListing::factory()->published()->create(['title' => 'Sample', 'apply_url' => 'https://carbizjobs.invalid/sample']);
    JobListing::factory()->published()->remote()->create();
    JobListing::factory()->published()->create(['city' => 'Riverside']);
    $this->get($this->categoryState)->assertOk()->assertHeaderMissing('X-Robots-Tag');
    $this->get($this->categoryCity)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
        ->assertSee('2 openings')->assertDontSee('BreadcrumbList');
    $this->get(route('sitemap'))->assertSee(($this->xml)($this->categoryState), false)
        ->assertDontSee(($this->xml)($this->categoryCity), false)->assertDontSee($this->legacy);
    $job->category->department->forceFill(['is_active' => false])->save();
    $this->get($this->categoryState)->assertNotFound();
    $this->get($this->categoryCity)->assertNotFound();
});

test('location and department scopes exclude demos and remote jobs and respect confidentiality', function () {
    $private = JobListing::factory()->published()->create(['is_confidential' => true, 'title' => 'Hybrid tech', 'workplace' => 'hybrid']);
    JobListing::factory()->published()->create(['title' => 'NY position', 'state_code' => 'NY', 'zip_code' => '10001']);
    JobListing::factory()->published()->create(['title' => 'Sales position', 'job_category_id' => JobCategory::whereSlug('vehicle-sales')->sole()->id]);
    JobListing::factory()->published()->create(['title' => 'Example opening', 'apply_url' => 'https://carbizjobs.invalid/sample']);
    JobListing::factory()->published()->remote()->create(['title' => 'Remote opening']);
    $this->get($this->hub)->assertOk()->assertSee('2 jobs')->assertSee('New York')->assertSee($this->stateUrl)->assertDontSee('noindex');
    $this->get(route('sitemap'))->assertSee(($this->xml)($this->hub), false);
    $this->get($this->departmentUrl)->assertOk()->assertSee('Hybrid tech')->assertDontSee($private->employer->name)
        ->assertDontSee('Sales position')->assertDontSee('Example opening')->assertDontSee('NY position')->assertDontSee('Remote opening');
    $this->get($this->cityUrl)->assertSee('Sales position')->assertDontSee('NY position');
    $private->category->department->forceFill(['is_active' => false])->save();
    $this->get($this->departmentUrl)->assertNotFound();
    $this->get($this->cityUrl)->assertDontSee($this->departmentUrl);
});

test('pagination, tracking parameters and the indexing switch keep clean regional URLs', function () {
    JobListing::factory()->published()->count(21)->create();
    $this->get($this->legacy)->assertStatus(301)->assertRedirect($this->categoryState);
    $query = '?page=2&utm_source=dealers&city=riverside';
    $this->get($this->legacy.$query)->assertStatus(301)->assertRedirect($this->categoryState.$query);
    $this->get($this->categoryState.$query)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow')
        ->assertSee('rel="canonical" href="'.$this->categoryState.'?page=2"', false)->assertDontSee('BreadcrumbList');
    $this->get($this->categoryCity.'?page=2')->assertOk()->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('rel="canonical" href="'.$this->categoryCity.'?page=2"', false)->assertSee('Page 2');
    $this->get($this->categoryState.'?page=1')->assertOk()->assertSee('rel="canonical" href="'.$this->categoryState.'"', false);
    $this->get($this->legacy.'?page=3')->assertNotFound();
    $this->get('/jobs/category/automotive-technician/in')->assertNotFound();
    $this->get('/jobs/category/automotive-technician/in/unknown')->assertNotFound();
    $this->get($this->cityUrl.'?page=2')->assertOk()->assertSee('Page 2')
        ->assertSee('rel="canonical" href="'.$this->cityUrl.'?page=2"', false);
    $this->get($this->cityUrl.'?utm_source=dealers')->assertSee('noindex, follow')
        ->assertSee('rel="canonical" href="'.$this->cityUrl.'"', false);
    foreach (['3', '-1', 'abc'] as $page) {
        $this->get($this->cityUrl.'?page='.$page)->assertNotFound();
    }
    config(['app.public_indexing' => false]);
    $this->get($this->categoryCity)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('BreadcrumbList');
    $this->get($this->departmentUrl)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('BreadcrumbList');
    $this->get(route('sitemap'))->assertNotFound();
});
