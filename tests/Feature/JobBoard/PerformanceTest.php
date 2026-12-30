<?php

use App\Models\Department;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\State;
use App\Models\ZipCode;
use App\Support\JobFacets;
use App\Support\JobLocation;
use App\Support\JobReferenceData;
use App\Support\JobSearch;
use Database\Seeders\JobTaxonomySeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(JobTaxonomySeeder::class);
    State::insert(['code' => 'CO', 'name' => 'Colorado']);
    ZipCode::insert([
        'code' => '80202', 'city' => 'Denver', 'state_code' => 'CO',
        'aliases' => '["Downtown"]', 'latitude' => 39.7526, 'longitude' => -104.9981,
    ]);
    $this->local = ['zip_code' => '80202', 'city' => 'Denver', 'state_code' => 'CO'];
});

test('cached reference data is reused and invalidated when departments and aliases change', function () {
    expect(JobReferenceData::filters()['departments'])->toHaveKey('sales');
    expect(JobReferenceData::aliases()['downtown'])->toBe(['80202']);

    DB::enableQueryLog();
    $facets = new JobFacets(['department' => 'sales']);
    JobReferenceData::aliases();
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect($queries)->toBeEmpty()
        ->and($facets->selected['department'])->toHaveKey('sales')
        ->and((new JobFacets([]))->selected['department'])->toBeEmpty();

    Department::whereSlug('sales')->sole()->forceFill(['is_active' => false])->save();
    ZipCode::findOrFail('80202')->forceFill(['aliases' => ['LoDo']])->save();
    expect(JobReferenceData::filters()['departments'])->not->toHaveKey('sales');
    expect(JobReferenceData::aliases())->toBe(['lodo' => ['80202']]);
});

test('distance ordering preserves city-only listings without assigning a false distance', function () {
    $noZip = JobListing::factory()->published()->create(['zip_code' => null] + $this->local);
    $near = JobListing::factory()->published()->create($this->local);
    JobListing::factory()->published()->create(['zip_code' => null, 'city' => 'Aurora'] + $this->local);
    $facets = new JobFacets([]);
    $jobs = JobSearch::filter(JobListing::visible(), new JobLocation('80202', '5'), $facets, '', 'nearest')->get();

    expect($facets->totalFor(JobListing::class))->toBe(2)
        ->and($jobs->modelKeys())->toBe([$near->id, $noZip->id])
        ->and((float) $jobs->first()->distance_miles)->toBe(0.0)
        ->and($jobs->last()->distance_miles)->toBeNull();
});

test('a full page keeps query counts bounded and reflects newly hidden listings immediately', function () {
    $employer = Employer::factory()->active()->create();
    $source = JobSource::factory()->create(['is_enabled' => true]);
    JobListing::factory()->published()->for($employer)->count(12)->create($this->local);
    ExternalJob::factory()->for($source, 'source')->count(12)->create($this->local);

    $url = route('jobs.index', ['location' => '80202', 'sort' => 'nearest']);
    $this->get($url)->assertOk()->assertSee('24 jobs found');
    DB::enableQueryLog();
    $this->get($url)->assertOk()->assertSee('24 jobs found');
    $queries = DB::getQueryLog();
    DB::disableQueryLog();
    expect(count($queries))->toBeLessThanOrEqual(12);

    $source->forceFill(['is_enabled' => false])->save();
    $this->get($url)->assertOk()->assertSee('12 jobs found');
    $this->travel(31)->days();
    $this->get($url)->assertOk()->assertSee('No jobs match');
});
