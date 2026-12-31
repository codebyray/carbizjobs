<?php

use App\Models\Employer;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\SalaryInsights;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'TX', 'name' => 'Texas']]);
    ZipCode::insert([
        ['code' => '92555', 'city' => 'Moreno Valley', 'state_code' => 'CA', 'aliases' => '[]'],
        ['code' => '92101', 'city' => 'San Diego', 'state_code' => 'CA', 'aliases' => '[]'],
        ['code' => '78701', 'city' => 'Austin', 'state_code' => 'TX', 'aliases' => '[]'],
    ]);
    config(['app.public_indexing' => true]);
    $this->hub = route('salaries.index');
    $this->role = $this->hub.'/automotive-technician';
    $this->state = $this->role.'/california';
    $this->city = $this->state.'/moreno-valley';
    $this->hourly = ['pay_basis' => 'hourly', 'pay_min_cents' => 2900, 'pay_max_cents' => 4100];
    $this->postings = JobListing::factory()->published()->state($this->hourly);
});

test('public role, state and city pages publish separate medians and link to filtered jobs', function () {
    foreach ([2000, 2600, 3025, 3500, 8500] as $min) {
        $job = $this->postings->create(['pay_min_cents' => $min, 'pay_max_cents' => $min + 1000]);
    }
    $this->postings->count(6)->create(['employer_id' => $job->employer_id, 'pay_min_cents' => 8500, 'pay_max_cents' => 9500]);
    $this->postings->count(5)->create(['pay_basis' => 'flat_rate', 'pay_min_cents' => 3600, 'pay_max_cents' => 4400]);
    $this->postings->count(5)->remote()->create(['pay_basis' => 'annual', 'pay_min_cents' => 7500000, 'pay_max_cents' => 7500000]);

    $this->get($job->publicUrl())->assertOk()->assertSee($this->state);
    $this->get($this->hub)->assertOk()->assertSee($this->role)->assertHeaderMissing('X-Robots-Tag');
    $this->get($this->hub.'?role=automotive-technician&state=')->assertRedirect($this->role);
    $this->get(route('jobs.category', ['category' => 'automotive-technician', 'states' => 'CA']))->assertSee($this->state);
    $this->get($this->hub.'?role=automotive-technician&state=california')->assertRedirect($this->state);
    $this->get($this->role)->assertOk()->assertSee('$75,000')->assertSee('per year')->assertSee($this->state);
    $this->get($this->state)->assertOk()->assertSee('$30.25 – $40.25')->assertSee('$35.25')
        ->assertSee('$36 – $44')->assertDontSee('$75,000')->assertSee($this->city)
        ->assertDontSee($job->employer->name)->assertDontSee('$95')
        ->assertViewHas('ranges', fn ($ranges) => $ranges['hourly']['owners'] === 5);
    $this->get($this->city)->assertOk()->assertSee('Automotive Technician pay in Moreno Valley, CA')
        ->assertSee(route('jobs.category', 'automotive-technician').'?type=full-time')->assertSee('states=CA')->assertSee('radius=0')
        ->assertSee('href="'.$this->city.'"', false)->assertHeaderMissing('X-Robots-Tag');
    $this->get($this->city.'?extra=1')->assertHeader('X-Robots-Tag', 'noindex, follow');
    $this->get(route('sitemap'))->assertOk()->assertSee('<loc>'.$this->hub.'</loc>', false)->assertSee($this->city);
});

test('sparse and invalid groups never expose individual rates or qualify through a different role, location or basis', function () {
    $jobs = $this->postings->count(4)->create();
    $owner = $jobs->first()->employer->user_id;
    $second = Employer::factory()->active()->create(['user_id' => $owner]);
    $this->postings->create(['employer_id' => $second->id]);
    foreach ([
        ['is_confidential' => true], ['apply_url' => 'https://carbizjobs.invalid/preview'],
        ['pay_basis' => 'flat_rate'], ['pay_basis' => 'commission'], ['pay_basis' => 'base_plus_commission'],
        ['pay_max_cents' => null], ['pay_min_cents' => null], ['pay_min_cents' => 0],
        ['employment_type_id' => EmploymentType::whereSlug('part-time')->value('id')],
        ['job_category_id' => JobCategory::whereSlug('diesel-technician')->value('id')],
    ] as $excluded) {
        $this->postings->create($excluded);
    }
    JobListing::factory()->create($this->hourly);
    $this->get($this->hub)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, follow');
    $this->get($this->role)->assertSee('More pay ranges needed')->assertDontSee('$29')->assertViewHas('ranges', []);
    $this->get(route('sitemap'))->assertDontSee($this->hub);
    $this->postings->create(['state_code' => 'TX', 'city' => 'Austin', 'zip_code' => '78701']);
    $this->get($this->role)->assertSee('$29 – $41');
    $this->get($this->state)->assertSee('Compare with US pay')->assertDontSee('$29')->assertHeader('X-Robots-Tag', 'noindex, follow');
    $this->get($this->city)->assertNotFound();
    $this->get($this->role.'/unknown')->assertNotFound();
    $this->get($this->hub.'/unknown')->assertNotFound();
});

test('expiry and moderation immediately withdraw ranges and sitemap entries', function () {
    $jobs = $this->postings->count(5)->create();
    $this->get($this->city)->assertOk();
    $jobs->first()->update(['is_confidential' => true]);
    $this->get($this->city)->assertNotFound();
    $this->get(route('sitemap'))->assertDontSee($this->hub);
    $this->postings->create();
    $this->get($this->role)->assertSee('$29 – $41');
    $this->travel(32)->days();
    $this->get($this->role)->assertViewHas('ranges', []);
    $jobs->first()->category->forceFill(['is_active' => false])->save();
    $this->get($this->role)->assertNotFound();
});

test('employer benchmarks exclude all companies owned by the viewer and choose the nearest qualifying area', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->create(['user_id' => $owner->id]);
    $other = Employer::factory()->active()->create(['user_id' => $owner->id]);
    $listing = JobListing::factory()->create(['employer_id' => $company->id, 'pay_basis' => 'hourly', 'pay_min_cents' => 3000, 'pay_max_cents' => 4700]);
    $this->postings->create(['employer_id' => $other->id]);
    $this->postings->count(4)->create();
    $url = route('employer.listings.show', $listing);
    $this->actingAs($owner)->get($url)->assertOk()->assertSee('Too few other employers');
    $this->postings->remote()->create();
    expect(SalaryInsights::benchmark($listing)['place'])->toBe('United States');
    $this->postings->create(['city' => 'San Diego', 'zip_code' => '92101']);
    expect(SalaryInsights::benchmark($listing)['place'])->toBe('California');
    $this->postings->create();
    $this->get($url)->assertSee('Moreno Valley, CA')->assertSee('5 other employer accounts')
        ->assertSee('$38.50')->assertSee('10% above')->assertSee('median midpoint of $35');
    $listing->update(['pay_max_cents' => null]);
    $this->get($url)->assertSee('Enter both pay limits');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($url)->assertForbidden();
});
