<?php

use App\Enums\EmployerStatus;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Support\TrainingDirectory;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    config(['app.public_indexing' => true]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'CO', 'name' => 'Colorado']]);
    ZipCode::insert([
        ['code' => '80239', 'city' => 'Denver', 'state_code' => 'CO', 'latitude' => 39.79, 'longitude' => -104.83, 'aliases' => '[]'],
        ['code' => '80202', 'city' => 'Denver', 'state_code' => 'CO', 'latitude' => 39.75, 'longitude' => -104.99, 'aliases' => '[]'],
        ['code' => '92555', 'city' => 'Moreno Valley', 'state_code' => 'CA', 'latitude' => 33.91, 'longitude' => -117.18, 'aliases' => '[]'],
    ]);
    $this->url = route('training.index');
});

test('the public catalog links unique providers and the sitemap includes only the clean directory', function () {
    $this->get(route('home'))->assertSee('href="'.$this->url.'"', false);
    $this->get(route('sitemap'))->assertSee('<loc>'.$this->url.'</loc>', false)->assertDontSee('/training?');
    $page = $this->get($this->url)->assertOk()->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('Automotive training & education')->assertSee('Honda PACT')->assertSee('Apprenticeship Finder');
    $categories = JobCategory::pluck('slug')->all();
    $urls = [];
    foreach (config('training') as $program) {
        expect($program['url'])->toStartWith('https://')
            ->and($urls)->not->toContain($program['url'])
            ->and(array_diff($program['types'], array_keys(TrainingDirectory::TYPES)))->toBeEmpty()
            ->and(array_diff($program['specialties'], $categories))->toBeEmpty();
        $urls[] = $program['url'];
        $page->assertSee('href="'.$program['url'].'" target="_blank" rel="noopener noreferrer"', false);
    }
    config(['app.public_indexing' => false]);
    $this->get($this->url)->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('training type, keyword and specialty combine without duplicate school and sponsor results', function () {
    $this->get($this->url.'?q=ase+A6&type=certification&specialty=automotive-technician')
        ->assertOk()->assertSee('Certification tests and study guides')->assertDontSee('Honda PACT')
        ->assertHeader('X-Robots-Tag', 'noindex, follow')->assertSee('rel="canonical" href="'.$this->url.'"', false);
    $this->get($this->url.'?type=sponsored')->assertSee('Honda PACT')->assertSee('Caliber Collision')->assertDontSee('Lincoln Tech');
    $this->get($this->url.'?type=school')->assertSee('Honda PACT')->assertDontSee('Caliber Collision');
    $this->get($this->url.'?q=ev')->assertSee('Santa Fe Community College')->assertDontSee('Caliber Collision');
    $this->get($this->url.'?q=notarealprovider')->assertSee('No matching training opportunities');
    $this->get($this->url.'?specialty=unknown')->assertNotFound();
    $this->get($this->url.'?type=unknown')->assertNotFound();
    $this->get($this->url.'?page=2')->assertNotFound();
    $this->get($this->url.'?q[]=invalid&location[]=invalid')->assertOk();
});

test('campuses and jobs share exact city, state, ZIP and distance rules without claiming national programs are local', function () {
    $job = JobListing::factory()->published()->create([
        'title' => 'Diesel apprentice', 'city' => 'Denver', 'state_code' => 'CO', 'zip_code' => '80239',
        'job_category_id' => JobCategory::whereSlug('diesel-technician')->sole()->id,
    ]);
    foreach (['Denver, CO', 'Colorado', 'CO', '80202', '80239'] as $input) {
        $this->get($this->url.'?location='.urlencode($input).'&specialty=diesel-technician')
            ->assertOk()->assertSee($job->publicUrl())->assertSee('Lincoln Tech')->assertDontSee('Apprenticeship Finder')
            ->assertSee('Search nationwide');
    }
    foreach (['80202&radius=0', '80202&radius=5', 'Denver%2C+CA', 'California', '92555'] as $input) {
        $this->get($this->url.'?location='.$input)->assertOk()->assertDontSee($job->publicUrl())->assertDontSee('Lincoln Tech');
    }
    $this->get($this->url.'?location=Denver&specialty=ev-technician')->assertDontSee($job->publicUrl())->assertDontSee('Lincoln Tech');
});

test('only eligible public jobs appear and employer details stay confidential', function () {
    $factory = JobListing::factory()->published()->remote();
    $private = $factory->create(['title' => 'Weekend service tech', 'is_confidential' => true, 'paid_training' => true]);
    $reimbursed = $factory->create(['title' => 'Certified mechanic', 'certification_reimbursement' => true, 'eligible_states' => ['CO']]);
    $apprentice = $factory->create(['title' => 'New apprentice']);
    $closed = $factory->create(['paid_training' => true, 'published_at' => now()->subDays(40)]);
    $ordinary = $factory->create();
    $sample = $factory->create(['paid_training' => true, 'apply_url' => 'https://carbizjobs.invalid/sample']);
    $inactive = $factory->create(['certification_reimbursement' => true]);
    $inactive->employer->forceFill(['status' => EmployerStatus::Suspended])->save();
    $this->get($this->url)->assertSee($private->publicUrl())->assertSee('Confidential')->assertDontSee($private->employer->name)
        ->assertDontSee($private->apply_url)->assertSee($reimbursed->publicUrl())->assertSee('Certification reimbursement')
        ->assertSee($apprentice->publicUrl())->assertDontSee($closed->publicUrl())->assertDontSee($ordinary->publicUrl())
        ->assertDontSee($sample->publicUrl())->assertDontSee($inactive->publicUrl());
    $this->get($this->url.'?q='.urlencode($private->employer->name))->assertDontSee($private->publicUrl());
    $this->get($this->url.'?q=Paid+training')->assertSee($private->publicUrl())->assertDontSee($reimbursed->publicUrl());
    $this->get($this->url.'?q=certification+reimbursement')->assertSee($reimbursed->publicUrl())->assertDontSee($private->publicUrl());
    $this->get($this->url.'?type=apprenticeship')->assertSee($apprentice->publicUrl())->assertDontSee($private->publicUrl());
    $this->get($this->url.'?type=sponsored&location=CA')->assertSee($private->publicUrl())->assertDontSee($reimbursed->publicUrl())->assertDontSee($apprentice->publicUrl());
    $this->get($this->url.'?type=school')->assertDontSee('Jobs with training');
    $this->assertDatabaseCount('listing_views', 0);
});

test('training jobs paginate independently and retain filters', function () {
    $jobs = JobListing::factory()->published()->remote()->count(4)->create(['paid_training' => true]);
    $url = $this->url.'?type=sponsored&specialty=automotive-technician';
    $this->get($url)->assertOk()->assertSee('page=2#training-jobs')->assertDontSee($jobs->first()->publicUrl());
    $this->get($url.'&page=2')->assertOk()->assertSee($jobs->first()->publicUrl())->assertDontSee($jobs->last()->publicUrl());
    $this->get($url.'&page=3')->assertNotFound();
});

test('career guides and private skills reports lead to the public specialty without profile details', function () {
    $url = route('training.index', ['specialty' => 'ev-technician']);
    $this->get(route('careers.show', 'technicians'))->assertSee('href="'.$url.'"', false);
    $this->actingAs(User::factory()->create()->assignRole('candidate'))
        ->get(route('candidate.skills-gap', ['role' => 'ev-technician']))->assertOk()->assertSee('href="'.$url.'"', false);
    $this->get($url)->assertSee('Santa Fe Community College')->assertSee(route('careers.show', 'technicians').'#ev-technician');
});
