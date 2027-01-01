<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CareerGoal;
use App\Models\CertificationReview;
use App\Models\Employer;
use App\Models\EmploymentType;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PlatformSetting;
use App\Models\TradeSchool;
use App\Models\TrainingRecord;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Ridge Service']);
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'title' => 'Brake technician', 'link_type' => LinkType::OnSite, 'apply_url' => null,
        'program_type' => 'apprenticeship', 'experience_years' => 0, 'paid_training' => true, 'mentorship' => true,
    ]);
    $this->school = TradeSchool::forceCreate(['name' => $this->company->name, 'employer_id' => $this->company->id,
        'owner_id' => $this->owner->id, 'city' => 'Fresno', 'state_code' => 'CA', 'status' => 'verified',
        'summary' => 'Learn by doing', 'website' => 'https://example.org', 'evidence' => 'Private evidence']);
    $this->school->jobs()->attach($this->job, ['employer_id' => $this->company->id]);
    $this->link = $this->job->publicUrl('school').'&school='.$this->school->id;
    $this->platform = route('admin.analytics.workforce', ['days' => 7]);
    $this->url = route('employer.analytics.workforce');
    $this->apply = function () {
        $apply = route('candidate.submissions.create', $this->job);
        $this->actingAs($this->candidate)->get($apply)->assertOk();
        $this->post($apply, ['consent' => 1, 'experience' => 'Private history',
            'version' => $this->job->applicationVersion($this->candidate), 'published_at' => $this->job->published_at->timestamp])
            ->assertSessionHasNoErrors();

        return ApplicationSubmission::sole();
    };
});

test('a school referral leads to one application, placement and separately confirmed start across overlapping paths', function () {
    $this->get($this->school->publicUrl())->assertOk()->assertSee($this->link);
    $this->get($this->link)->assertOk();
    $this->get($this->link)->assertOk();
    $application = ($this->apply)();
    $this->assertDatabaseHas('application_origins', ['source' => 'school', 'trade_school_id' => $this->school->id]);
    $this->travel(1)->day();
    $offer = JobOffer::forceCreate(['owner_id' => $this->owner->id, 'candidate_id' => $this->candidate->id,
        'employer_id' => $this->company->id, 'job_listing_id' => $this->job->id, 'application_submission_id' => $application->id,
        'terms' => ['Private offer'], 'status' => 'accepted', 'expires_at' => now()->addDay(), 'hired_at' => now(), 'hiring_started_at' => $application->created_at]);
    DB::table('new_hires')->insert(['job_offer_id' => $offer->id, 'check_in_opens_at' => now(), 'candidate_confirmed_at' => now()]);
    $report = $this->actingAs($this->owner)->get($this->url)->assertOk()->assertDontSee('Private history')
        ->assertDontSee('Career and certification progress')->viewData('report');
    expect($report['totals'])->toMatchArray(['views' => 1, 'applications' => 1, 'hires' => 1, 'starts' => 0])
        ->and($report['sources']['school'])->toBe($report['totals'])
        ->and($report['paths']['apprentice'])->toBe($report['totals'])
        ->and($report['paths']['beginner'])->toBe($report['totals'])
        ->and($report['paths']['paid'])->toBe($report['totals'])
        ->and($report['paths']['mentor'])->toBe($report['totals'])
        ->and($report['progress'])->toBeNull()->and($report['names'])->toBeEmpty();

    DB::table('new_hires')->update(['employer_confirmed_at' => now()]);
    $this->travel(6)->days();
    $report = $this->actingAs($this->admin)->get($this->platform)->assertOk()->assertSee('Ridge Service')
        ->assertDontSee('Private evidence')->assertDontSee('Private offer')->assertDontSee($this->candidate->email)->viewData('report');
    expect($report['previous'])->toMatchArray(['views' => 1, 'applications' => 1, 'hires' => 0])
        ->and($report['totals'])->toMatchArray(['applications' => 0, 'hires' => 1, 'starts' => 1])
        ->and($report['schools'][$this->school->id])->toBe($report['totals']);
    $application->forceFill(['withdrawn_at' => now()])->save();
    expect($this->get($this->platform)->viewData('report')['totals']['hires'])->toBe(0);
});

test('referrals require a verified placement and expire with the seven day visit window', function () {
    $this->school->jobs()->detach();
    $this->get($this->link)->assertOk();
    $this->assertDatabaseHas('listing_events', ['source' => 'direct', 'event' => 'view', 'trade_school_id' => null]);
    $this->school->jobs()->attach($this->job, ['employer_id' => $this->company->id]);
    $this->school->forceFill(['status' => 'suspended'])->save();
    $this->get($this->link)->assertOk()->assertSessionMissing('job_origins.'.$this->job->id);
    $this->school->forceFill(['status' => 'verified'])->save();
    $this->get($this->link)->assertOk()->assertSessionHas('job_origins.'.$this->job->id.'.school', $this->school->id);
    $this->travel(8)->days();
    ($this->apply)();
    $this->assertDatabaseHas('application_origins', ['source' => 'direct', 'trade_school_id' => null]);
});

test('saving and leaving for an external application preserve a verified school source without counting a submission', function () {
    $this->job->forceFill(['link_type' => LinkType::Apply, 'apply_url' => 'https://example.org/jobs'])->save();
    $params = ['direct', $this->job->id, 'school' => $this->school->id];
    $save = route('candidate.bookmark', $params);
    $out = route('jobs.out', ['direct', $this->job->id, 'via' => 'school', 'school' => $this->school->id]);
    $this->actingAs($this->candidate)->get($this->link)->assertOk()->assertSee($save)->assertSee($out);
    $this->put($save, ['via' => 'school', 'return_to' => 'listing'])->assertRedirect();
    $this->get($out)->assertRedirect('https://example.org/jobs');
    $report = $this->actingAs($this->admin)->get($this->platform)->assertOk()->viewData('report');
    expect($report['schools'][$this->school->id])->toMatchArray(['views' => 1, 'saves' => 1, 'clicks' => 1, 'applications' => 0]);
});

test('training views use listing details and ignore job titles and unrelated companies', function () {
    $this->get('/apprenticeships')->assertOk()->assertSee($this->job->publicUrl('training'));
    $this->get($this->job->publicUrl('training'))->assertOk();
    $jobs = JobListing::factory()->published()->remote()->for($this->company);
    $unrelated = $jobs->create(['title' => 'Apprenticeship in name only', 'experience_years' => null]);
    $this->get($unrelated->publicUrl('training'))->assertOk();
    $other = $jobs->create(['program_type' => 'trainee', 'employment_type_id' => EmploymentType::whereSlug('internship')->sole()->id]);
    $this->get($other->publicUrl())->assertOk();
    $foreign = JobListing::factory()->published()->remote()->for(Employer::factory()->active())->create(['program_type' => 'trainee']);
    $this->get($foreign->publicUrl())->assertOk();
    $report = $this->actingAs($this->owner)->get($this->url)->assertOk()->viewData('report');
    expect($report['totals']['views'])->toBe(2)->and($report['sources']['training']['views'])->toBe(1)
        ->and($report['paths']['internship']['views'])->toBe(1)->and($report['paths']['trainee']['views'])->toBe(1);
    $this->get($this->url.'?listing='.$unrelated->id)->assertSee('No training or early career activity');
    $this->get($this->url.'?listing='.$foreign->id)->assertNotFound();
    $this->get($this->url.'?company='.$foreign->employer_id)->assertNotFound();
    $this->getJson($this->url.'?days=365')->assertJsonValidationErrors('days');
});

test('only administrators with reporting access see aggregate progress without private evidence or goals', function () {
    $id = $this->candidate->id;
    foreach ([today(), today(), today()->subWeek()] as $day) {
        TrainingRecord::forceCreate(['user_id' => $id, 'title' => 'Private lesson', 'provider' => 'Hidden school', 'completed_on' => $day, 'hours' => 2.25]);
    }
    CareerGoal::forceCreate(['user_id' => $id, 'title' => 'Secret goal', 'milestones' => [], 'completed_on' => today(), 'created_at' => now()->subWeek()]);
    $cert = $this->candidate->certifications()->forceCreate(['kind' => 'ase', 'name' => 'Hidden credential', 'issued_on' => today()]);
    $cert->reviews()->forceCreate(['status' => 'approved', 'consented_at' => now()->subHour(), 'reviewed_at' => now(),
        'submitted_revision' => 1, 'consent_version' => CertificationReview::CONSENT_VERSION, 'evidence_digest' => str_repeat('a', 64)]);
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    $this->actingAs($this->owner)->get($this->platform)->assertForbidden();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['enforce_plans' => true]])->save();
    $this->get($this->url)->assertSee('Compare plans')->assertViewHas('report', null);
    $this->actingAs($this->admin)->get(route('admin.analytics', ['days' => 7]))->assertSee($this->platform);
    $report = $this->get($this->platform)->assertOk()->assertSee('Learning activity')->assertDontSee('Hidden school')
        ->assertDontSee('Hidden credential')->assertDontSee('Secret goal')->assertDontSee('Private lesson')->viewData('report');
    expect($report['progress']['current'])->toMatchArray(['learners' => 1, 'courses' => 2, 'hours' => 4.5, 'created' => 0, 'completed' => 1, 'credentials' => 1, 'approved' => 1])
        ->and($report['progress']['previous'])->toMatchArray(['learners' => 1, 'courses' => 1, 'created' => 1, 'completed' => 0]);
    $this->admin->roles()->first()->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->platform)->assertForbidden();
});
