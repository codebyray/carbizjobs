<?php

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);

    $this->admin = User::factory()->create()->assignRole('admin');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->for($this->owner)->create(['name' => 'West Coast Motors']);
    $this->job = JobListing::factory()->for($this->company)->create([
        'title' => 'Evening transmission specialist', 'status' => ListingStatus::Pending,
        'submitted_at' => now()->subDays(4), 'is_confidential' => true,
    ]);

    $this->companyPage = route('admin.companies.show', $this->company);
    $this->jobPage = route('admin.listings.show', $this->job);
    $this->reviewCompany = route('admin.companies.review', $this->company);
    $this->reviewJob = route('admin.listings.review', $this->job);

    $this->decision = function (string $action, ?string $notes = null) {
        $job = in_array($action, ['publish', 'reject-job', 'close']);
        $page = $job ? $this->jobPage : $this->companyPage;
        $version = $this->get($page)->assertOk()->viewData('version');

        return $this->from($page)->post($job ? $this->reviewJob : $this->reviewCompany, [
            'action' => $action === 'reject-job' ? 'reject' : $action,
            'version' => $version,
            'notes' => $notes,
        ]);
    };
});

test('review queues are admin only and publishing needs its own permission', function () {
    $this->get($this->jobPage)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))
        ->get($this->companyPage)->assertRedirect(route('verification.notice'));
    foreach ([$this->owner, User::factory()->create()->assignRole('candidate')] as $user) {
        $this->actingAs($user);
        $this->get(route('admin.companies.index'))->assertForbidden();
        $this->get($this->jobPage)->assertForbidden();
        $this->post($this->reviewJob, ['action' => 'publish'])->assertForbidden();
        $this->post($this->reviewCompany, ['action' => 'approve'])->assertForbidden();
    }

    $limited = User::factory()->create()->givePermissionTo('admin.access');
    $this->actingAs($limited)->get(route('admin.dashboard'))->assertOk()->assertDontSee($this->company->name);
    $this->get($this->companyPage)->assertForbidden();
    $this->get($this->jobPage)->assertForbidden();
    $limited->givePermissionTo(['jobs.view', 'jobs.moderate', 'employers.view']);
    $this->post($this->reviewCompany)->assertForbidden();
    $this->company->forceFill(['status' => 'active'])->save();
    $this->get($this->jobPage)->assertOk()->assertDontSee('Publish free');
    ($this->decision)('publish')->assertForbidden();
    $this->actingAs($this->owner->assignRole('admin'));
    ($this->decision)('publish')->assertForbidden();
    ($this->decision)('suspend', 'test')->assertForbidden();
    $this->assertDatabaseCount('moderation_reviews', 0);
});

test('queues filter by status and query and keep drafts and deleted companies out of review', function () {
    $this->actingAs($this->admin);
    $draft = JobListing::factory()->for($this->company)->create(['title' => 'Private unsent opening']);
    $expired = JobListing::factory()->published()->create(['title' => 'Old vacancy', 'published_at' => now()->subDays(31)]);
    $deleted = JobListing::factory()->create(['status' => 'pending', 'title' => 'Removed vacancy']);
    $deleted->employer->delete();
    $this->get(route('admin.dashboard'))->assertOk()->assertViewHas('jobCount', 1)->assertViewHas('companyCount', 1)
        ->assertSee($this->job->title)->assertSee($this->company->name)->assertDontSee($draft->title)->assertDontSee($deleted->title);
    $this->get(route('admin.companies.index', ['q' => $this->owner->email, 'status' => 'pending']))
        ->assertSee($this->company->name)->assertDontSee($expired->employer->name);
    $this->get(route('admin.listings.index', ['q' => 'West Coast']))->assertOk()->assertSee($this->job->title)
        ->assertDontSee($draft->title)->assertDontSee($expired->title);
    $this->get(route('admin.listings.index', ['status' => 'expired']))->assertSee($expired->title)->assertDontSee($this->job->title);
    $this->get(route('admin.listings.index', ['status' => 'published']))->assertDontSee($expired->title);
    $this->get($this->companyPage)->assertSee($this->job->title)->assertDontSee($draft->title);
    foreach ([$draft, $deleted] as $job) {
        $this->get(route('admin.listings.show', $job))->assertNotFound();
        $this->post(route('admin.listings.review', $job), ['action' => 'publish'])->assertNotFound();
    }
});

test('company approval is separate from publication and the term starts on publication', function () {
    $this->actingAs($this->admin);
    $this->get($this->jobPage)->assertOk()->assertSee('Review company')->assertDontSee('Publish free');
    ($this->decision)('publish')->assertSessionHasErrors('company');
    expect($this->job->refresh()->published_at)->toBeNull();
    ($this->decision)('approve')->assertRedirect($this->companyPage);
    expect($this->company->refresh()->status)->toBe(EmployerStatus::Active)
        ->and($this->job->refresh()->status)->toBe(ListingStatus::Pending);
    $this->travel(2)->days();
    $this->get($this->jobPage)->assertSee('Publish free')->assertSee('Confidential')->assertSee($this->job->apply_url);
    ($this->decision)('publish')->assertRedirect($this->jobPage);
    $job = $this->job->refresh();
    expect($job->status)->toBe(ListingStatus::Published)->and($job->published_at->equalTo(now()))->toBeTrue()
        ->and($job->expires_at->equalTo(now()->addDays(30)))->toBeTrue()
        ->and($job->reviewed_by)->toBe($this->admin->id)->and($job->reviewed_at->equalTo(now()))->toBeTrue()
        ->and($job->orders()->count())->toBe(0)->and($job->reviews()->sole()->reviewer->is($this->admin))->toBeTrue()
        ->and($this->company->reviews()->sole()->status)->toBe('active');
    $this->get(route('home'))->assertSee($job->title)->assertDontSee($this->company->name);
    $this->get(route('jobs.out', ['direct', $job->id]))->assertRedirect($job->apply_url);
    ($this->decision)('publish')->assertSessionHasErrors('action');
    $this->travel(30)->days();
    $this->get(route('jobs.out', ['direct', $job->id]))->assertNotFound();
    $this->get(route('admin.dashboard'))->assertViewHas('liveCount', 0);
    ($this->decision)('close', 'Expired')->assertSessionHasErrors('action');
    $this->assertDatabaseCount('moderation_reviews', 2);
});

test('companies and jobs can correct feedback and resubmit without losing decision history', function () {
    $this->actingAs($this->admin);
    ($this->decision)('reject')->assertSessionHasErrors('notes');
    ($this->decision)('reject-job', '   ')->assertSessionHasErrors('notes');
    ($this->decision)('reject', 'Please include the shop website.')->assertRedirect($this->companyPage);
    ($this->decision)('reject-job', 'Use a direct link.')->assertRedirect($this->jobPage);
    $this->actingAs($this->owner);
    $this->get(route('employer.companies.index'))->assertOk()->assertSee('Please include the shop website.')->assertDontSee('Use a direct link.');
    $this->get(route('employer.companies.edit', $this->company))->assertSee('Resubmit company');
    $this->get(route('employer.listings.show', $this->job))->assertSee('Use a direct link.');
    $this->put(route('employer.companies.update', $this->company), [
        'name' => $this->company->name, 'website' => 'https://example.com/business', 'status' => 'active',
    ])->assertSessionHasNoErrors();
    expect($this->company->refresh()->status)->toBe(EmployerStatus::Pending);
    $this->put(route('employer.listings.update', $this->job), [
        'title' => $this->job->title, 'employer_id' => $this->company->id, 'job_category_id' => $this->job->job_category_id,
        'employment_type_id' => $this->job->employment_type_id, 'workplace' => 'onsite', 'zip_code' => '92555',
        'apply_url' => 'https://example.com/jobs/technician', 'link_type' => 'apply',
    ])->assertSessionHasNoErrors();
    $this->post(route('employer.listings.submit', $this->job))->assertRedirect(route('dashboard'));
    $this->actingAs($this->admin);
    ($this->decision)('approve')->assertSessionHasNoErrors();
    ($this->decision)('publish')->assertSessionHasNoErrors();
    $this->get($this->jobPage)->assertOk()->assertSee('Use a direct link.')->assertSee('Pending → Published');
    $this->get($this->companyPage)->assertSee('Please include the shop website.')->assertDontSee('Use a direct link.');
    expect($this->job->refresh()->review_notes)->toBeNull()->and($this->job->reviews()->count())->toBe(2);
});

test('suspension hides jobs immediately, reinstatement preserves expiry and closure requires a reason', function () {
    $this->actingAs($this->admin);
    ($this->decision)('approve');
    ($this->decision)('publish');
    $end = $this->job->refresh()->expires_at;
    $url = route('jobs.out', ['direct', $this->job->id]);
    ($this->decision)('suspend')->assertSessionHasErrors('notes');
    ($this->decision)('suspend', 'Ownership disputed.')->assertSessionHasNoErrors();
    $this->get($url)->assertNotFound();
    $this->actingAs($this->owner)->get(route('employer.companies.index'))->assertSee('Ownership disputed.');
    $this->put(route('employer.companies.update', $this->company), ['name' => 'Changed'])->assertForbidden();
    $this->travel(3)->days();
    $this->actingAs($this->admin);
    ($this->decision)('reinstate')->assertSessionHasNoErrors();
    expect(JobListing::visible()->sole()->expires_at->equalTo($end))->toBeTrue();
    ($this->decision)('close')->assertSessionHasErrors('notes');
    ($this->decision)('close', 'Destination no longer works.')->assertSessionHasNoErrors();
    expect($this->job->refresh()->status)->toBe(ListingStatus::Archived);
    $this->get($url)->assertNotFound();
    $this->actingAs($this->owner)->get(route('employer.listings.show', $this->job))->assertSee('Destination no longer works.');
});

test('stale decisions never approve altered content or reverse another review', function () {
    $this->actingAs($this->admin);
    $version = $this->get($this->companyPage)->viewData('version');
    $this->company->update(['name' => 'Changed while reviewing']);
    $this->post($this->reviewCompany, ['action' => 'approve', 'version' => $version])->assertSessionHasErrors('version');
    ($this->decision)('approve')->assertSessionHasNoErrors();
    $version = $this->get($this->jobPage)->viewData('version');
    $this->job->update(['apply_url' => 'https://example.com/changed']);
    $this->post($this->reviewJob, ['action' => 'publish', 'version' => $version])->assertSessionHasErrors('version');
    $version = $this->get($this->jobPage)->viewData('version');
    ($this->decision)('reject-job', 'New link required.')->assertSessionHasNoErrors();
    $this->post($this->reviewJob, ['action' => 'publish', 'version' => $version])->assertSessionHasErrors('version');
    expect($this->job->refresh()->status)->toBe(ListingStatus::Rejected)->and($this->job->reviews()->count())->toBe(1);
});

test('publication checks the current destination and taxonomy again', function () {
    $this->actingAs($this->admin);
    ($this->decision)('approve');
    $this->job->update(['apply_url' => 'https://carbizjobs.invalid/demo']);
    ($this->decision)('publish')->assertSessionHasErrors('apply_url');
    $this->job->update(['apply_url' => 'https://example.com/job']);
    $this->job->category->forceFill(['is_active' => false])->save();
    ($this->decision)('publish')->assertSessionHasErrors('category');
    expect($this->job->refresh()->status)->toBe(ListingStatus::Pending)->and($this->job->reviews()->exists())->toBeFalse();
});

test('recent publications and the live jobs filter respect company visibility and review permissions', function () {
    $live = JobListing::factory()->published()->create(['title' => 'Newly published mechanic']);
    $hidden = JobListing::factory()->published()->for($this->company)->create(['title' => 'Awaiting company approval']);
    $expired = JobListing::factory()->published()->create(['title' => 'Old mechanic', 'published_at' => now()->subDays(31)]);
    $url = route('admin.listings.index', ['status' => 'live']);

    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
        ->assertSee($url)->assertSee($live->title)->assertDontSee($hidden->title)->assertDontSee($expired->title);
    $this->get($url)->assertOk()->assertSee($live->title)->assertDontSee($this->job->title)
        ->assertDontSee($hidden->title)->assertDontSee($expired->title);

    $limited = User::factory()->create()->givePermissionTo(['admin.access', 'employers.view']);
    $this->actingAs($limited)->get(route('admin.dashboard'))->assertOk()
        ->assertDontSee($live->title)->assertDontSee($url)->assertViewMissing('recentJobs');
});
