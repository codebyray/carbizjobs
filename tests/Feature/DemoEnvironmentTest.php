<?php

use App\Actions\BulkListings;
use App\Enums\ApplicationStatus;
use App\Enums\ListingStatus;
use App\Jobs\CheckListingLink;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\HiringMember;
use App\Models\Interview;
use App\Models\JobAlert;
use App\Models\JobApplication;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Services\CandidateDigest;
use Database\Seeders\JobBoardSeeder;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Http\Middleware\PreventRequestForgery;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->job = JobListing::factory()->for($this->company)->remote()->published()->create([
        'apply_url' => 'https://carbizjobs.invalid/cbj-example-tech',
    ]);
    $this->apply = route('candidate.submissions.create', $this->job);
    $this->data = [
        'experience' => 'Fictional workshop experience', 'consent' => 1, 'share_with_recruiter' => 1,
        'published_at' => $this->job->published_at->timestamp, 'version' => $this->job->applicationVersion($this->candidate),
    ];
    config(['app.show_environment_banner' => true]);
    // Switching Laravel's environment below also switches off its built-in test CSRF exemption.
    $this->withoutMiddleware(PreventRequestForgery::class);
    Http::preventStrayRequests();
});

test('test sites show a banner and route sample applications to the real hiring inbox', function (string $env) {
    $this->app->detectEnvironment(fn () => $env);
    $label = ucfirst($env).' environment';
    $this->get(route('home'))->assertOk()->assertSee($label);
    $this->get(route('login'))->assertOk()->assertSee($label);
    $this->get($this->job->publicUrl())->assertSee('Sign in to apply')->assertSee('noindex')->assertDontSee('JobPosting');
    $this->actingAs($this->candidate)->get(route('jobs.index'))->assertOk()
        ->assertSee('Quick Apply')->assertDontSee('Applications are disabled')->assertDontSee('https://carbizjobs.invalid');
    $this->get($this->apply)->assertOk()->assertSee($label)->assertSee('test employer');
    $this->post($this->apply, $this->data)->assertSessionHasNoErrors();
    $entry = ApplicationSubmission::sole();
    expect($entry->owner_id)->toBe($this->owner->id);
    $this->get($this->job->publicUrl())->assertSee('View application');
    $this->actingAs($this->owner)->get(route('employer.listings.show', $this->job))->assertOk()->assertSee($label)->assertSee('Quick Apply');
    $this->get(route('employer.applicants.index'))->assertSee('Fictional workshop experience');
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('admin.dashboard'))->assertOk()->assertSee($label);
    Http::assertNothingSent();
})->with(['local', 'dev', 'staging']);

test('hiding the environment banner leaves sample hiring enabled', function (string $environment) {
    $this->app->detectEnvironment(fn () => $environment);
    config(['app.show_environment_banner' => false]);
    $this->get(route('home'))->assertOk()->assertDontSee('environment-banner');
    $this->get(route('login'))->assertOk()->assertDontSee('environment-banner');
    $this->actingAs($this->candidate)->get($this->apply)->assertOk()->assertDontSee('environment-banner');
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('admin.dashboard'))->assertOk()->assertDontSee('environment-banner');
})->with(['local', 'dev', 'staging']);

test('an assigned recruiter can move a shared demo application and the owner can schedule an interview', function () {
    $this->app->detectEnvironment(fn () => 'local');
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->actingAs($this->owner)->post(route('employer.teams.invite', $this->company), [
        'email' => $recruiter->email, 'role' => 'recruiter',
    ])->assertSessionHasNoErrors();
    $this->actingAs($recruiter)->post(route('employer.teams.accept', HiringMember::sole()))->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->post($this->apply, $this->data)->assertSessionHasNoErrors();
    $entry = ApplicationSubmission::sole();
    $this->actingAs($recruiter)->get(route('employer.applicants.index'))->assertDontSee('Fictional workshop experience');
    $this->actingAs($this->owner)->post(route('employer.applicants.pipeline', $entry), [
        'assigned_to' => $recruiter->id, 'revision' => 0, 'stage' => 'interested',
    ])->assertSessionHasNoErrors();
    $card = PipelineEntry::sole();
    $this->actingAs($recruiter)->get(route('employer.applicants.index'))->assertSee('Fictional workshop experience');
    $this->patchJson(route('employer.pipeline.update', $card), ['revision' => $card->revision, 'stage' => 'interviewing'])->assertOk();
    $this->actingAs($this->owner)->post(route('employer.applicants.update', $entry), [
        'template' => 'video', 'status' => 'Submitted',
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->patch(route('candidate.submissions.reply', $entry), ['reply' => 'interested'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->post(route('interviews.application.store', $entry), [
        'timezone' => 'America/Denver', 'format' => 'video', 'location' => 'https://meet.example.com/demo',
        'duration' => 45, 'slots' => [now()->addDays(3)->format('Y-m-d').'T10:00'],
    ])->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->patchJson(route('interviews.show', Interview::sole()), [
        'action' => 'confirm', 'revision' => 1, 'slot' => 0,
    ])->assertRedirect();
    expect(Interview::sole()->status)->toBe('confirmed');
});

test('sample jobs stay disabled and banner-free outside the three allowed environments', function (string $env) {
    $this->app->detectEnvironment(fn () => $env);
    $this->get(route('login'))->assertDontSee('environment-banner');
    $this->actingAs($this->candidate)->get($this->job->publicUrl())->assertOk()->assertDontSee('environment-banner')
        ->assertSee('Applications are disabled')->assertDontSee($this->apply);
    $this->get($this->apply)->assertNotFound();
    $this->post($this->apply, $this->data)->assertNotFound();
    $this->get(route('dashboard'))->assertDontSee('environment-banner');
    $this->artisan('jobs:demo')->assertFailed();
    $this->artisan('users:demo --recruiter')->assertFailed();
    $this->assertDatabaseCount('application_submissions', 0);
})->with(['production', 'other']);

test('demo workflows keep the marker, skip outbound checks and respect closure and access controls', function () {
    Queue::fake();
    $this->app->detectEnvironment(fn () => 'staging');
    $this->job->forceFill(['confirmed_open_at' => now()->subDays(22)])->save();
    $this->get(route('jobs.out', ['direct', $this->job->id]))->assertNotFound();
    $this->artisan('listings:maintain')->assertSuccessful();
    Queue::assertNotPushed(CheckListingLink::class);
    expect($this->job->fresh()->isSample())->toBeTrue()
        ->and($this->job->fresh()->stale_reminded_at)->not->toBeNull()
        ->and(BulkListings::options($this->job, $this->owner))->toContain('enable')->not->toContain('check')
        ->and((new CandidateDigest(new JobAlert, []))->count())->toBe(1)
        ->and(JobListing::discoverable()->count())->toBe(0);
    $this->actingAs($this->candidate)->get(route('employer.applicants.index'))->assertForbidden();
    $this->job->forceFill(['status' => ListingStatus::Archived])->save();
    $this->post($this->apply, $this->data)->assertNotFound();
    $this->assertDatabaseCount('application_submissions', 0);
});

test('a sample partner application uses only the private tracker', function () {
    $this->app->detectEnvironment(fn () => 'dev');
    $partner = ExternalJob::factory()->for(JobSource::factory()->state(['is_enabled' => true]), 'source')->create(['workplace' => 'remote', 'zip_code' => null, 'state_code' => null, 'city' => null,
        'apply_url' => 'https://carbizjobs.invalid/partner']);
    $url = route('candidate.applications.track', ['partner', $partner->id, 'simulate' => 1]);
    $this->actingAs($this->candidate)->get($partner->publicUrl())->assertOk()->assertSee($url)->assertSee('Simulate partner application');
    $this->get($url)->assertSee('Save a simulated application')->assertSee('value="applied" selected', false);
    $this->post($url, ['status' => 'applied'])->assertSessionHasNoErrors();
    $this->get(route('jobs.out', ['partner', $partner->id]))->assertNotFound();
    expect(JobApplication::sole()->status)->toBe(ApplicationStatus::Applied);
    $this->assertDatabaseCount('application_submissions', 0);
    Http::assertNothingSent();
});

test('seeded samples still refresh and clean up after a Quick Apply submission', function () {
    $this->seed(JobBoardSeeder::class);
    $this->owner->update(['email' => 'preview@carbizjobs.invalid']);
    $this->app->detectEnvironment(fn () => 'dev');
    $this->artisan('jobs:demo')->assertSuccessful();
    $sample = JobListing::whereSlug('cbj-example-summit-motor-group-automotive-technician')->sole();
    expect($sample->ase_certifications)->toBe(['A5', 'A6'])->and($sample->guaranteed_hours)->toBe(35);
    $sample->update(['guaranteed_hours' => 38]);
    $this->actingAs($this->candidate)->post(route('candidate.submissions.store', $sample), [
        'version' => $sample->applicationVersion($this->candidate), 'experience' => 'Sample resume',
        'consent' => 1, 'published_at' => $sample->published_at->timestamp,
    ])->assertSessionHasNoErrors();
    $this->artisan('jobs:demo')->assertSuccessful();
    expect($sample->refresh()->isSample())->toBeTrue()->and($sample->submissions()->count())->toBe(1)
        ->and($sample->guaranteed_hours)->toBe(38);
    $this->artisan('jobs:demo --remove')->assertSuccessful();
    expect(JobListing::find($sample->id))->toBeNull()->and($this->job->fresh())->not->toBeNull();
});

test('an employer can edit and resubmit a sample while preserving its marker and questions', function () {
    $this->app->detectEnvironment(fn () => 'local');
    $this->actingAs($this->owner);
    $this->job->forceFill(['status' => ListingStatus::Archived])->save();
    $this->get(route('employer.listings.edit', $this->job))->assertOk()->assertSee('value="onsite" selected', false)
        ->assertDontSee('https://carbizjobs.invalid/');
    $fields = $this->job->only('title', 'job_category_id', 'employment_type_id', 'employer_id');
    $this->put(route('employer.listings.update', $this->job), $fields + [
        'workplace' => 'remote', 'link_type' => 'onsite', 'application_questions' => ['What skills do you bring?'],
    ])->assertSessionHasNoErrors();
    $this->post(route('employer.listings.submit', $this->job))->assertSessionHasNoErrors();
    expect($this->job->refresh()->isSample())->toBeTrue()
        ->and($this->job->status)->toBe(ListingStatus::Pending)
        ->and($this->job->application_questions)->toBe(['What skills do you bring?']);
});

test('the optional recruiter login is separate and receives no automatic team membership', function () {
    $this->artisan('users:demo --recruiter')->assertSuccessful();
    try {
        $account = User::whereEmail('recruiter@carbizjobs.invalid')->sole();
        expect($account->hasExactRoles(['employer']))->toBeTrue()
            ->and($account->hasVerifiedEmail())->toBeTrue()
            ->and(HiringMember::count())->toBe(0);
        $this->artisan('users:demo --recruiter')->assertSuccessful();
    } finally {
        $this->artisan('users:demo --recruiter --remove')->assertSuccessful();
    }
    expect(User::whereEmail('recruiter@carbizjobs.invalid')->exists())->toBeFalse();
});

test('a real outbound job stays external in a test environment', function () {
    $this->app->detectEnvironment(fn () => 'staging');
    $this->job->update(['apply_url' => 'https://example.com/jobs/real']);
    $this->actingAs($this->candidate)->get($this->job->publicUrl())->assertSee('Apply now')->assertDontSee('Quick Apply');
    $this->post($this->apply, $this->data)->assertNotFound();
    $this->assertDatabaseCount('application_submissions', 0);
});
