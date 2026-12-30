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
    $this->get($this->cityUrl.'?page=2')->assertOk()->assertSee('Page 2')
        ->assertSee('rel="canonical" href="'.$this->cityUrl.'?page=2"', false);
    $this->get($this->cityUrl.'?utm_source=dealers')->assertSee('noindex, follow')
        ->assertSee('rel="canonical" href="'.$this->cityUrl.'"', false);
    foreach (['3', '-1', 'abc'] as $page) {
        $this->get($this->cityUrl.'?page='.$page)->assertNotFound();
    }
    config(['app.public_indexing' => false]);
    $this->get($this->departmentUrl)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertDontSee('BreadcrumbList');
    $this->get(route('sitemap'))->assertNotFound();
});
