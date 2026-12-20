<?php

use App\Enums\BusinessType;
use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'CO', 'name' => 'Colorado']]);
    ZipCode::insert([
        ['code' => '92555', 'city' => 'Moreno Valley', 'state_code' => 'CA', 'latitude' => 33.91, 'longitude' => -117.18, 'aliases' => '[]'],
        ['code' => '92501', 'city' => 'Riverside', 'state_code' => 'CA', 'latitude' => 33.98, 'longitude' => -117.37, 'aliases' => '[]'],
        ['code' => '80202', 'city' => 'Denver', 'state_code' => 'CO', 'latitude' => 39.75, 'longitude' => -104.99, 'aliases' => '[]'],
    ]);
    $this->url = route('companies.index');
    $this->shop = Employer::factory()->active()->create([
        'name' => 'Canyon Auto', 'business_type' => BusinessType::Repair, 'address' => '17 Private Street',
        'phone' => '555-123-9876', 'city' => 'Denver', 'zip_code' => '80202', 'state_code' => 'CO',
    ]);
});

test('public company browsing is distinct from managing companies and shows only live named jobs', function () {
    expect($this->url)->toBe('https://carbizjobs.test/companies');
    $this->get(route('employer.companies.index'))->assertRedirect(route('login'));
    $this->get(route('home'))->assertSee('href="'.$this->url.'"', false);
    $this->get($this->url)->assertOk()->assertSee('No companies hiring')->assertSee('noindex');

    $private = JobListing::factory()->published()->for($this->shop)->create(['title' => 'Private opening', 'is_confidential' => true]);
    JobListing::factory()->for($this->shop)->create(['title' => 'Private draft']);
    JobListing::factory()->published()->for($this->shop)->create(['published_at' => now()->subDays(32)]);
    JobListing::factory()->published()->for($this->shop)->create(['published_at' => now()->addDays(2)]);
    JobListing::factory()->published()->for($this->shop)->create()->delete();
    $this->get($this->url)->assertOk()->assertDontSee($this->shop->name)->assertDontSee($this->shop->publicUrl());
    $this->get(route('sitemap'))->assertDontSee('<loc>'.$this->url.'</loc>', false);

    $public = JobListing::factory()->published()->for($this->shop)->create(['title' => 'Service lead']);
    $this->get($this->url)->assertOk()->assertSee('1 company')->assertSee('1 open job')
        ->assertSee($this->shop->publicUrl())->assertSee($public->publicUrl())->assertSee('Auto repair & service')
        ->assertDontSee($private->title)->assertDontSee('Private draft')->assertDontSee($this->shop->phone)
        ->assertDontSee($this->shop->address)->assertDontSee($this->shop->user->email)->assertDontSee($public->apply_url)
        ->assertDontSee('noindex')->assertHeaderMissing('X-Robots-Tag');
    $this->get(route('sitemap'))->assertSee('<loc>'.$this->url.'</loc>', false);
    $this->get($this->url.'?q=private')->assertDontSee($this->shop->name)->assertSee('No matching companies');
    $this->assertDatabaseCount('listing_views', 0);
    $this->assertDatabaseCount('job_clicks', 0);

    foreach ([EmployerStatus::Pending, EmployerStatus::Rejected, EmployerStatus::Suspended] as $status) {
        $this->shop->forceFill(['status' => $status])->save();
        $this->get($this->url)->assertOk()->assertDontSee($this->shop->name);
    }
});

test('directory searches match the same position for name, title, type and distance', function () {
    $local = JobListing::factory()->published()->for($this->shop)->create(['title' => 'Diesel mechanic']);
    JobListing::factory()->published()->for($this->shop)->create([
        'title' => 'Sales manager', 'city' => 'Denver', 'state_code' => 'CO', 'zip_code' => '80202',
    ]);
    $dealer = Employer::factory()->active()->create(['name' => 'Valley Dealer', 'business_type' => BusinessType::Dealership]);
    JobListing::factory()->published()->for($dealer)->create(['title' => 'Diesel mechanic']);
    $this->get($this->url.'?q=canyon+mechanic&location=Riverside%2C+CA&type=repair')
        ->assertOk()->assertSee('within 25 miles')->assertSee($local->publicUrl())->assertSee('1 matching job')
        ->assertDontSee('Sales manager')->assertDontSee($dealer->name)->assertSee('noindex')
        ->assertSee('rel="canonical" href="'.$this->url.'"', false);
    $this->get($this->url.'?q=manager&location=92555')->assertSee('No matching companies');
    $this->get($this->url.'?location=92501&radius=5')->assertSee('No matching companies');
    $this->get($this->url.'?location=92555&radius=0&type=dealership')->assertSee($dealer->name)->assertDontSee($this->shop->name);
    $this->get($this->url.'?location=Colorado')->assertSee('Sales manager')->assertDontSee('Diesel mechanic');
    $this->get($this->url.'?q=%25')->assertSee('No matching companies');
    $this->get($this->url.'?q[]=bad&sort[]=bad&type[]=bad&radius=bad')->assertOk()->assertSee('2 companies');
});

test('remote openings respect state eligibility and business type is optional', function () {
    $company = Employer::factory()->active()->create();
    JobListing::factory()->published()->for($company)->create([
        'title' => 'Remote sales', 'workplace' => 'remote', 'eligible_states' => ['CO'],
        'city' => null, 'state_code' => null, 'zip_code' => null,
    ]);
    $this->get($this->url.'?location=CO')->assertSee($company->name)->assertSee('Remote · CO');
    $this->get($this->url.'?location=CA')->assertDontSee($company->name);
    $this->get($this->url.'?type=repair')->assertDontSee($company->name);
});

test('sorting and card previews use only matching public openings and cap previews per company', function () {
    $dealer = Employer::factory()->active()->create(['name' => 'Apex Sales']);
    JobListing::factory()->published()->for($dealer)->create(['title' => 'Sales lead', 'published_at' => now()->subHour()]);
    JobListing::factory()->published()->for($dealer)->count(4)->create(['is_confidential' => true]);
    foreach ([4, 3, 2] as $hours) {
        JobListing::factory()->published()->for($this->shop)->create(['title' => "Position $hours", 'published_at' => now()->subHours($hours)]);
    }
    $this->get($this->url)->assertSeeInOrder([$dealer->name, $this->shop->name]);
    $this->get($this->url.'?sort=openings')->assertSeeInOrder([$this->shop->name, 'Position 2', 'Position 3', '3 open jobs', $dealer->name])
        ->assertDontSee('Position 4')->assertSee('1 open job');
    $this->get($this->url.'?sort=newest')->assertSeeInOrder([$dealer->name, $this->shop->name]);
});

test('directory paginates employers with a bounded number of queries and preserves the search', function () {
    foreach (range(1, 13) as $number) {
        $company = Employer::factory()->active()->create(['name' => sprintf('Shop %02d', $number), 'business_type' => BusinessType::Repair]);
        JobListing::factory()->published()->for($company)->create();
    }
    DB::enableQueryLog();
    $response = $this->get($this->url.'?q=shop&type=repair&location=92555&radius=0&sort=openings');
    $queries = collect(DB::getQueryLog());
    DB::disableQueryLog();
    $response->assertOk()->assertSee('13 companies')->assertSee('Shop 12')->assertDontSee('Shop 13')
        ->assertSee('q=shop&amp;location=92555&amp;radius=0&amp;type=repair&amp;sort=openings&amp;page=2#results', false);
    expect($queries->filter(fn ($query) => str_contains($query['query'], 'job_listings'))->count())->toBeLessThanOrEqual(4);
    $this->get($this->url.'?page=2')->assertOk()->assertSee('Shop 13')->assertDontSee('Shop 01')
        ->assertSee('rel="canonical" href="'.$this->url.'?page=2"', false);
    $this->get($this->url.'?page=3')->assertNotFound();
});

test('owners can classify their own company and admins can review the classification', function () {
    $owner = $this->shop->user->assignRole('employer');
    $url = route('employer.companies.update', $this->shop);
    $fields = ['name' => $this->shop->name, 'zip_code' => '80202'];
    $this->actingAs($owner)->get(route('employer.companies.edit', $this->shop))->assertOk()->assertSee('Business type');
    $this->put($url, $fields + ['business_type' => 'invalid'])->assertSessionHasErrors('business_type');
    $this->put($url, $fields + ['business_type' => 'fleet'])->assertSessionHasNoErrors();
    expect($this->shop->refresh()->business_type)->toBe(BusinessType::Fleet)->and($this->shop->status)->toBe(EmployerStatus::Active);
    $this->actingAs(User::factory()->create()->assignRole('employer'))->put($url, $fields)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('admin.companies.show', $this->shop))
        ->assertOk()->assertSee('Fleet & transportation');
});
