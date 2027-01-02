<?php

use App\Enums\EmployerStatus;
use App\Enums\LinkType;
use App\Enums\UserStatus;
use App\Models\ApplicationSubmission;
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
    State::insert(['code' => 'CO', 'name' => 'Colorado']);
    $this->url = route('companies.compare');
    $this->add = fn ($company) => $this->postJson($this->url, ['action' => 'add', 'key' => (string) $company->id]);
    $this->shop = Employer::factory()->active()->create([
        'name' => 'Summit Automotive', 'keep_careers_live' => true, 'phone' => '555-123-9876',
        'address' => '36 Private Street', 'city' => 'Denver', 'state_code' => 'CO',
        'career_locations' => [['name' => 'Service center', 'city' => 'Aurora', 'state' => 'CO', 'zip' => '80012']],
        'benefits' => "Tuition assistance\nPaid vacation", 'culture' => 'Small teams', 'career_growth' => 'Paid ASE exams',
    ]);
    $this->opening = fn (array $data = []) => JobListing::factory()->published()->remote()->for($this->shop)->create($data);
});

test('visitors compare up to four distinct employers in selection order independently of jobs', function () {
    $this->get($this->url)->assertOk()->assertSee('No employers selected')->assertHeaderContains('Cache-Control', 'no-store')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $others = Employer::factory()->count(4)->active()->create(['keep_careers_live' => true]);
    $this->withSession(['comparison.jobs' => ['direct-9']]);
    ($this->add)($this->shop)->assertOk()->assertExactJson([
        'items' => [['key' => (string) $this->shop->id, 'title' => $this->shop->name, 'place' => null]],
        'error' => false, 'message' => 'Employer added to comparison.',
    ]);
    ($this->add)($this->shop)->assertJsonCount(1, 'items');
    foreach ([2, 1, 0] as $n) {
        ($this->add)($others[$n])->assertOk();
    }
    ($this->add)($others[3])->assertUnprocessable()->assertJsonCount(4, 'items')->assertJsonPath('error', true);
    $this->get($this->url)->assertOk()->assertSeeInOrder([$this->shop->name, $others[2]->name, $others[1]->name, $others[0]->name])
        ->assertSee('Service center · Aurora, CO')->assertSee('Tuition assistance')->assertSee('Paid ASE exams')->assertSee('Small teams')
        ->assertSee('No current openings')->assertDontSee('80012')->assertDontSee($this->shop->phone)
        ->assertDontSee($this->shop->address)->assertDontSee($this->shop->user->email);
    $this->post($this->url, ['action' => 'remove', 'key' => $this->shop->id])->assertRedirect($this->url);
    $this->get($this->url)->assertDontSee($this->shop->name);
    $this->post($this->url, ['action' => 'clear'])->assertRedirect($this->url)->assertSessionHas('comparison.jobs', ['direct-9']);
    $this->get($this->url)->assertSee('No employers selected');
    $this->postJson($this->url, ['action' => 'add', 'key' => 'direct-9'])->assertJsonValidationErrors('key');
    $this->postJson($this->url, ['action' => 'other'])->assertJsonValidationErrors('action');
});

test('private and unavailable companies are excluded and stale selections free a slot', function () {
    $other = Employer::factory()->active()->create(['name' => 'Unlisted Motors']);
    ($this->add)($other)->assertUnprocessable()->assertDontSee($other->name);
    $job = JobListing::factory()->published()->remote()->for($other)->create();
    ($this->add)($other)->assertOk();
    $companies = Employer::factory()->count(3)->active()->create(['keep_careers_live' => true]);
    foreach ($companies as $company) {
        ($this->add)($company)->assertOk();
    }
    $job->forceFill(['is_confidential' => true])->save();
    ($this->add)($this->shop)->assertOk()->assertJsonCount(4, 'items')->assertDontSee($other->name);
    $companies[0]->forceFill(['status' => EmployerStatus::Suspended])->save();
    $companies[1]->user->forceFill(['status' => UserStatus::Suspended])->save();
    $companies[2]->delete();
    $this->get($this->url)->assertSee('Unavailable employers were removed')->assertSessionHas('comparison.companies', [$this->shop->id])
        ->assertDontSee($companies[0]->name)->assertDontSee($companies[1]->name)->assertDontSee($companies[2]->name);
});

test('the comparison limits previews per company, keeps pay attached to jobs and omits hidden jobs', function () {
    ($this->opening)(['title' => 'Private sale', 'is_confidential' => true, 'pay_min_cents' => 999900]);
    ($this->opening)(['title' => 'Expired role', 'published_at' => now()->subDays(35)]);
    JobListing::factory()->remote()->for($this->shop)->create(['title' => 'Draft position']);
    $job = ($this->opening)(['title' => 'Brake specialist', 'pay_basis' => 'flat_rate', 'pay_min_cents' => 3300, 'pay_max_cents' => 4100]);
    ($this->opening)(['title' => 'Service advisor', 'pay_basis' => 'annual', 'pay_min_cents' => 8000000]);
    ($this->opening)(['title' => 'Helper', 'pay_basis' => 'hourly', 'pay_min_cents' => 2550]);
    ($this->opening)(['title' => 'Newest without pay']);
    ($this->add)($this->shop);
    $dealer = Employer::factory()->active()->create();
    JobListing::factory()->published()->remote()->for($dealer)->create(['title' => 'Sales associate', 'pay_basis' => 'commission']);
    ($this->add)($dealer)->assertOk();
    $this->get($this->url)->assertOk()->assertSee('4 open jobs')->assertSee('View all 4 openings')
        ->assertSee('Sales associate')->assertSee('Commission')
        ->assertSee($job->publicUrl())->assertSee('$33 – $41 flat rate')->assertSee('From $25.50 / hr')->assertSee('From $80,000 / yr')
        ->assertDontSee('Newest without pay')->assertDontSee('Private sale')->assertDontSee('Expired role')->assertDontSee('Draft position')
        ->assertDontSee($job->apply_url);
    $this->assertDatabaseCount('listing_views', 0);
});

test('only live public trust indicators and released ratings appear in a comparison', function () {
    $shop = $this->shop;
    $shop->user->assignRole('employer');
    $identity = ['employer_id' => $shop->id, 'owner_id' => $shop->user_id, 'business_name' => $shop->name];
    $verification = EmployerVerification::forceCreate($identity + [
        'status' => 'approved', 'method' => 'manual', 'reviewed_at' => now()->subDay(), 'expires_at' => now()->addMonth(),
        'statement' => 'Private evidence', 'email' => 'secret@shop.example',
    ]);
    $profile = EmployerReputation::forceCreate($identity + [
        'version' => Str::uuid()->toString(), 'totals' => [],
        'pending' => ['categories' => ['overall' => ['count' => 20, 'average' => 2.9]]],
        'published' => ['categories' => ['overall' => ['count' => 10, 'average' => 4.3], 'interview' => ['count' => 10, 'average' => 4.8]]],
    ]);
    $opening = ($this->opening)(['link_type' => LinkType::OnSite, 'apply_url' => null]);
    foreach (User::factory()->count(10)->create() as $candidate) {
        ApplicationSubmission::forceCreate([
            'job_listing_id' => $opening->id, 'owner_id' => $shop->user_id, 'company_name' => $shop->name, 'job_title' => $opening->title,
            'user_id' => $candidate->id, 'created_at' => now()->subDays(12), 'rejected_at' => now()->subDays(11)->addHours(5),
            'applicant' => ['name' => 'Confidential candidate'],
        ]);
    }
    ($this->add)($shop);
    $this->get($this->url)->assertOk()->assertSee('Verified business')->assertSee('Usually responds within 48 hours')
        ->assertSee('4.3/5 · 10 ratings')->assertSee('4.8/5 · 10 ratings')->assertDontSee('2.9/5')
        ->assertDontSee('Private evidence')->assertDontSee('secret@shop.example')->assertDontSee('Confidential candidate');
    $verification->forceFill(['expires_at' => now()])->save();
    $profile->forceFill(['on_hold' => true])->save();
    $this->get($this->url)->assertDontSee('Verified business')->assertDontSee('4.3/5')->assertDontSee('4.8/5');
});
