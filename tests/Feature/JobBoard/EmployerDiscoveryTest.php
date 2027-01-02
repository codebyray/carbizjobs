<?php

use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\EmployerVerification;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'CO', 'name' => 'Colorado']]);
    $this->shop = Employer::factory()->active()->create(['name' => 'Peak Automotive']);
    $this->shop->user->assignRole('employer');
    $this->url = route('companies.index');
    $this->jobs = fn ($company, $data = []) => JobListing::factory()->published()->remote()->for($company)->create($data);
    $this->identity = fn ($company) => ['employer_id' => $company->id, 'owner_id' => $company->user_id, 'business_name' => $company->name];
    $this->rate = fn ($company, $score) => EmployerReputation::forceCreate(($this->identity)($company) + [
        'version' => Str::uuid()->toString(), 'totals' => [],
        'pending' => ['categories' => ['overall' => ['count' => 20, 'average' => 4.9]]],
        'published' => ['categories' => ['overall' => ['count' => 10, 'average' => $score], 'interview' => ['count' => 10, 'average' => 4.2]]],
    ]);
});

test('the same public opening must satisfy specialty, brand, location and search text', function () {
    $match = ['title' => 'Fleet technician', 'required_specialties' => ['Diesel repair'], 'vehicle_brands' => ['Ford'], 'eligible_states' => ['CA']];
    ($this->jobs)($this->shop, ['vehicle_brands' => ['Kia']] + $match);
    ($this->jobs)($this->shop, ['eligible_states' => ['CO']] + $match);
    ($this->jobs)($this->shop, ['required_specialties' => ['Brakes']] + $match);
    ($this->jobs)($this->shop, ['is_confidential' => true] + $match);
    $url = $this->url.'?q=fleet&location=CA&specialty=dIEsel&brand=ford';
    $this->get($url)->assertOk()->assertSee('No matching companies')->assertDontSee($this->shop->name);
    $job = ($this->jobs)($this->shop, $match);
    $this->get($url)->assertOk()->assertSee('1 matching job')->assertSee($job->publicUrl())->assertSee('noindex');
    $this->get($this->url.'?specialty=%25')->assertSee('No matching companies');
    $job->forceFill(['required_specialties' => null, 'preferred_specialties' => ['Diesel']])->save();
    $this->get($url)->assertSee($job->publicUrl());
    $job->forceFill(['preferred_specialties' => null, 'specialties' => ['Diesel']])->save();
    $this->get($url)->assertSee($job->publicUrl());
});

test('facilities and amenities must occur together at the main workplace or a single branch', function () {
    ($this->jobs)($this->shop);
    $profile = ['service_bays' => 10, 'technicians' => 9, 'climate' => 'both', 'features' => ['adas', 'lockers', 'paid_training']];
    $branch = ['name' => 'East garage', 'zip' => '80202', 'city' => 'Denver', 'state' => 'CO'];
    $this->shop->forceFill([
        'workplace_profile' => ['features' => ['paid_training']] + $profile,
        'career_locations' => [
            $branch + ['workplace' => ['features' => ['paid_training', 'lockers']] + $profile],
            ['name' => 'West garage', 'workplace' => ['features' => ['adas']] + $profile] + $branch,
        ],
    ])->save();
    $url = $this->url.'?service_bays=10&technicians=5&climate=both&features[]=adas&features[]=lockers&features[]=paid_training';
    $this->get($url)->assertOk()->assertSee('No matching companies');
    $this->shop->forceFill(['career_locations' => [$branch + ['workplace' => $profile]]])->save();
    $this->get($url)->assertOk()->assertSee('Workplace match · East garage')->assertSee($this->shop->publicUrl().'?via=directory&workplace=1#facilities-1')
        ->assertDontSee('80202')->assertSee('noindex');
    $this->get($this->url.'?technicians=10')->assertSee('No matching companies');
    $this->shop->forceFill(['career_locations' => null, 'workplace_profile' => $profile])->save();
    $this->get($url)->assertOk()->assertSee('Workplace match · Main workplace');
    $this->get($this->url.'?features[]=ev')->assertSee('No matching companies');
    $this->get($this->url.'?climate=heated')->assertSee('No matching companies');
});

test('trust filters respect current verification and only the current released rating snapshot', function () {
    ($this->jobs)($this->shop);
    $verification = EmployerVerification::forceCreate(($this->identity)($this->shop) + [
        'status' => 'approved', 'method' => 'manual', 'reviewed_at' => now()->subDay(), 'expires_at' => now()->addMonth(),
        'statement' => 'Private evidence',
    ]);
    $ratings = ($this->rate)($this->shop, 4.0);
    $url = $this->url.'?verified=1&rating=4&interview=4';
    $this->get($url)->assertOk()->assertSee($this->shop->name)->assertSee('Interview experience · 4.2/5')
        ->assertDontSee('Private evidence')->assertDontSee('4.9/5');
    $this->get($this->url.'?rating=4.5')->assertSee('No matching companies');
    $this->get($this->url.'?interview=4.5')->assertSee('No matching companies');
    $verification->forceFill(['expires_at' => now()])->save();
    $this->get($url)->assertSee('No matching companies');
    $ratings->forceFill(['on_hold' => true])->save();
    $this->get($this->url.'?rating=published')->assertSee('No matching companies');
    $ratings->forceFill(['on_hold' => false, 'business_name' => 'Original company'])->save();
    $this->get($this->url.'?interview=published')->assertSee('No matching companies');
});

test('highest rating sort keeps unrated companies last and only sorts on public scores', function () {
    $other = Employer::factory()->active()->create(['name' => 'West Auto']);
    $unrated = Employer::factory()->active()->create(['name' => 'AAA Garage']);
    foreach ([$this->shop, $other, $unrated] as $company) {
        ($this->jobs)($company);
    }
    ($this->rate)($this->shop, 3.8);
    ($this->rate)($other, 4.8);
    $this->get($this->url.'?sort=rating')->assertOk()->assertSeeInOrder([$other->name, $this->shop->name, $unrated->name]);
    $this->get($this->url.'?sort=rating&rating=4')->assertSee($other->name)->assertDontSee($this->shop->name)->assertDontSee($unrated->name);
});

test('discovery filters are normalized and preserved across pagination and following an employer', function () {
    foreach (range(1, 13) as $number) {
        $company = Employer::factory()->active()->create(['name' => sprintf('Shop %02d', $number), 'workplace_profile' => ['features' => ['lifts', 'uniforms']]]);
        ($this->jobs)($company, ['specialties' => ['Collision repair']]);
    }
    $filters = ['specialty' => 'collision', 'features' => ['lifts', 'uniforms']];
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $response = $this->get($this->url.'?specialty=collision&features[]=uniforms&features[]=lifts&features[]=lifts&features[]=unknown&features[][]=bad&climate[]=x&rating=6&verified=0')
        ->assertOk()->assertSee('13 companies')->assertSee('Shop 12')->assertDontSee('Shop 13')->assertSee('name="features[]"', false);
    expect($response->viewData('filters'))->toBe($filters);
    $page = $response->viewData('companies')->nextPageUrl();
    $this->get($page)->assertOk()->assertSee('Shop 13')->assertDontSee('Shop 01')->assertViewHas('filters', $filters);
    $this->put(route('candidate.following.store', $company), ['from' => 'directory', 'page' => 2] + $filters)
        ->assertRedirect(route('companies.index', ['page' => 2] + $filters).'#company-'.$company->id);
});
