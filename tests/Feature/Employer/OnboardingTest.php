<?php

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\HelpArticle;
use App\Models\HiringMember;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\HelpCenterSeeder;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->actingAs($this->owner);
    $this->home = route('dashboard');
    $this->remote = ['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null];
});

test('first listing guidance follows saved progress from an optional profile through moderation', function () {
    $this->seed(HelpCenterSeeder::class);
    $this->get($this->home)->assertOk()->assertSee('Step 1 of 4')
        ->assertSee(route('help.article', 'post-a-job'))
        ->assertSee(route('employer.companies.create', ['posting' => 1]))->assertDontSee('No job listings yet');
    $this->get(route('employer.companies.create'))->assertOk()->assertSee('postingGuide')
        ->assertSee('Only the company name is required')->assertSee('Save and continue to job');
    $this->post(route('employer.companies.store'), ['posting' => 1, 'name' => 'Test Motors'])->assertSessionHasNoErrors();
    $company = $this->owner->employers()->sole();
    $this->get($this->home)->assertOk()->assertSee('Step 2 of 4')->assertSee('Test Motors · Profile checklist')
        ->assertSee(route('employer.companies.edit', $company).'#about')->assertSee('10%')
        ->assertSee(route('employer.listings.create', ['company' => $company]));
    $this->get(route('employer.listings.create'))->assertOk()->assertSee('postingGuide')
        ->assertSee('Show all fields')->assertSee('Quick Apply');
    $job = JobListing::factory()->for($company)->create($this->remote);
    $this->get($this->home)->assertSee('Step 3 of 4')->assertSee('Preview draft');
    $this->get(route('employer.listings.show', $job))->assertOk()->assertSee('Go to submission options')
        ->assertSee('Submit for review')->assertSee('Open your link');
    $this->post(route('employer.listings.submit', $job))->assertSessionHasNoErrors()->assertRedirect($this->home);
    $this->get($this->home)->assertOk()->assertSee('Step 4 of 4')->assertSee('View submission')
        ->assertSee(route('help.article', 'listing-review'))->assertSee('company also needs approval');
    $this->post(route('employer.listings.unpublish', $job))->assertSessionHasNoErrors();
    $this->get($this->home)->assertSee('Step 3 of 4');
    $this->assertDatabaseCount('job_orders', 0);
});

test('onboarding chooses one owned job and never combines other companies or filtered results', function () {
    $mine = Employer::factory()->for($this->owner)->create(['name' => 'My Shop']);
    $other = Employer::factory()->for($this->owner)->active()->create();
    $pending = JobListing::factory()->for($mine)->create($this->remote + ['status' => ListingStatus::Pending]);
    JobListing::factory()->for($other)->create($this->remote);
    JobListing::factory()->published()->create($this->remote + ['title' => 'Unrelated shop job']);
    $this->get($this->home)->assertOk()->assertSee('My Shop · Profile checklist')->assertDontSee('Unrelated shop job')
        ->assertViewHas('setup', fn ($setup) => $setup->job->is($pending) && $setup->company->is($mine));
    $this->get(route('dashboard', ['status' => 'draft']))->assertOk()->assertDontSee('First job progress');
    $this->get(route('dashboard', ['q' => 'none']))->assertOk()->assertDontSee('First job progress');
});

test('rejected jobs, company revisions and suspensions offer the appropriate next action', function () {
    $company = Employer::factory()->for($this->owner)->active()->create();
    $job = JobListing::factory()->for($company)->create($this->remote + ['status' => ListingStatus::Rejected]);
    $this->get($this->home)->assertSee('Review feedback')->assertSee(route('employer.listings.show', $job));
    $company->forceFill(['status' => EmployerStatus::Rejected])->save();
    $this->get($this->home)->assertSee('Revise company')->assertSee(route('employer.companies.edit', $company));
    $company->forceFill(['status' => EmployerStatus::Suspended])->save();
    $this->get($this->home)->assertSee('Company suspended')->assertDontSee('Revise company')
        ->assertDontSee(route('employer.companies.edit', $company))->assertDontSee('Preview draft');
});

test('direct publication completes setup permanently even after editing and deleting the listing', function () {
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['review_jobs' => false, 'listing_days' => 45]])->save();
    $company = Employer::factory()->for($this->owner)->active()->create();
    $job = JobListing::factory()->for($company)->create($this->remote + ['is_confidential' => true, 'link_type' => 'onsite', 'apply_url' => null]);
    $this->get($this->home)->assertSee('Free for 45 days');
    $this->get(route('employer.listings.show', $job))->assertSee('Publish job')->assertSee('Review the questions')
        ->assertDontSee($company->name);
    $this->post(route('employer.listings.submit', $job))->assertSessionHasNoErrors();
    $job->refresh();
    expect($job->first_published_at->eq($job->published_at))->toBeTrue();
    $this->get($this->home)->assertOk()->assertDontSee('First job progress');
    $this->post(route('employer.listings.unpublish', $job))->assertSessionHasNoErrors();
    $this->put(route('employer.listings.update', $job), [
        'employer_id' => $company->id, 'title' => 'Revised job', 'job_category_id' => $job->job_category_id,
        'employment_type_id' => $job->employment_type_id, 'workplace' => 'remote', 'link_type' => 'onsite',
    ])->assertSessionHasNoErrors();
    expect($job->refresh()->published_at)->toBeNull()->and($job->first_published_at)->not->toBeNull();
    $this->get(route('employer.listings.edit', $job))->assertOk()->assertDontSee('postingGuide');
    $this->delete(route('employer.listings.destroy', $job))->assertSessionHasNoErrors();
    $this->get($this->home)->assertOk()->assertDontSee('First job progress');
});

test('posting controls and permissions suppress guidance and archived help falls back to employer help', function () {
    $this->seed(HelpCenterSeeder::class);
    HelpArticle::whereSlug('post-a-job')->update(['status' => 'archived']);
    $this->get($this->home)->assertSee(route('help.index', ['audience' => 'employer']))
        ->assertDontSee(route('help.article', 'post-a-job'));
    $this->owner->roles()->first()->revokePermissionTo('jobs.own.submit');
    $this->actingAs($this->owner->fresh())->get($this->home)->assertOk()->assertDontSee('First job progress');
    $this->owner->roles()->first()->givePermissionTo('jobs.own.submit');
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['posting' => false]])->save();
    $this->actingAs($this->owner->fresh())->get($this->home)->assertOk()->assertDontSee('First job progress')
        ->assertSee('New job postings are temporarily paused')->assertDontSee(route('employer.listings.create'));
    $this->post(route('employer.companies.store'), ['posting' => 1, 'name' => 'Test Motors'])
        ->assertRedirect(route('employer.companies.index'));
});

test('teammates without owned companies are not prompted to recreate their employer', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->for($owner)->active()->create();
    $this->actingAs($owner)->post(route('employer.teams.invite', $company), ['email' => $this->owner->email, 'role' => 'viewer'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('employer.teams.accept', HiringMember::sole()))->assertSessionHasNoErrors();
    $this->get($this->home)->assertOk()->assertDontSee('First job progress')->assertDontSee('Set up company');
});
