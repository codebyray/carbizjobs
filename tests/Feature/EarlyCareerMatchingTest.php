<?php

use App\Enums\LinkType;
use App\Jobs\SendJobAlert;
use App\Models\CandidateProfile;
use App\Models\CandidateSearch;
use App\Models\Employer;
use App\Models\EmploymentType;
use App\Models\JobAlert;
use App\Models\JobInvitation;
use App\Models\JobListing;
use App\Models\TradeSchool;
use App\Models\User;
use App\Notifications\JobAlertMatches;
use App\Services\CandidateDigest;
use App\Support\JobSearch;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo('2027-02-01 12:00:05 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Automotive']);
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'riley-tech', 'display_name' => 'Riley Park', 'headline' => 'New to the field',
        'visibility' => 'employers', 'discoverable' => true, 'accepts_contact' => true, 'career_stage' => 'student',
        'opportunity_types' => ['apprenticeship'], 'graduation_month' => '2028-06', 'available_from' => '2028-05',
        'training_program' => 'Diesel systems', 'practical_skills' => 'Brake inspections', 'schedule_preferences' => ['evenings'],
        'school_name' => 'Private Academy', 'certifications_in_progress' => 'ASE A5',
    ]);
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'title' => 'Diesel workshop', 'program_type' => 'apprenticeship', 'work_schedule' => 'evening', 'mentorship' => true,
        'link_type' => LinkType::OnSite, 'apply_url' => null, 'required_skills' => ['Brake inspections'],
        'ase_certifications' => ['A5'], 'published_at' => now()->subDay(),
    ]);
    $this->school = TradeSchool::forceCreate([
        'owner_id' => $this->owner->id, 'employer_id' => $this->company->id, 'name' => $this->company->name, 'status' => 'verified',
        'city' => 'Fresno', 'state_code' => 'CA', 'website' => 'https://example.org', 'summary' => 'Technical training', 'evidence' => 'Internal only',
    ]);
    $this->program = $this->school->programs()->create(['name' => 'Diesel systems', 'credential' => 'Diploma', 'months' => 10, 'format' => 'Hybrid', 'description' => 'Hands on']);
    $this->campus = ['campus' => 'program-'.$this->program->id];
    $this->board = route('employer.schools.feature', [$this->school, 'jobs']);
    $this->feature = ['item' => $this->job->id, 'school_program_id' => $this->program->id];
});

test('employers can save inclusive early career filters and invite a match without seeing private school data', function () {
    $this->actingAs($this->owner);
    $query = ['company' => $this->company->id, 'career_stage' => 'student', 'opportunity' => 'apprenticeship', 'schedule' => 'evenings',
        'graduating_from' => '2028-06', 'graduating_by' => '2028-06', 'available_by' => '2028-05'];
    $search = route('employer.search.index');
    $this->get(route('employer.search.index', $query))->assertOk()->assertSee('Riley Park')->assertSee('Jun 2028')->assertDontSee('Private Academy');
    $this->post($search, $query + ['name' => 'June graduates', 'frequency' => 'instant'])->assertSessionHasNoErrors();
    expect(CandidateSearch::sole()->filters)->toMatchArray(Arr::except($query, 'company'));
    $this->assertDatabaseCount('candidate_search_matches', 1);
    foreach (['graduating_from' => '2028-07', 'available_by' => '2028-04', 'opportunity' => 'trainee', 'schedule' => 'part_time', 'career_stage' => 'entry_level'] as $field => $value) {
        $this->get(route('employer.search.index', [$field => $value]))->assertOk()->assertDontSee('Riley Park');
    }
    $this->getJson($search.'?graduating_from=2028-03&graduating_by=2028-01&available_by=2028-13')->assertUnprocessable()->assertJsonValidationErrors(['graduating_by', 'available_by']);
    $suggestions = route('employer.search.recommendations', $query + ['job' => $this->job->id]);
    $this->get($suggestions)->assertOk()->assertSee('Riley Park')->assertSee('Seeking · Apprenticeship')
        ->assertSee('Practical skill · Brake inspections')->assertSee('Preferred schedule')->assertSee('Invite to apply')
        ->assertDontSee('Listed credential · A5')->assertDontSee('Private Academy');
    $this->get(route('employer.search.recommendations', ['available_by' => '2028-04']))->assertDontSee('Riley Park');
    $this->post(route('employer.invitations.store', $this->profile), ['employer_id' => $this->company->id, 'job_listing_id' => $this->job->id,
        'message' => 'Hello {first_name}, please apply to our {job} opening at {company}.'])->assertSessionHasNoErrors();
    expect(JobInvitation::sole()->job_listing_id)->toBe($this->job->id);
    $this->get($suggestions)->assertDontSee('Riley Park');
    $this->profile->forceFill(['discoverable' => false])->save();
    $this->get(route('employer.search.index', $query))->assertDontSee('Riley Park');
});

test('personal recommendations use structured opportunities even on a private profile and leave employer visibility unchanged', function () {
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $other = JobListing::factory()->published()->remote()->for($this->company);
    $other->create(['title' => 'Apprenticeship by title only', 'work_schedule' => 'evening']);
    $other->create(['title' => 'Day position', 'program_type' => 'apprenticeship', 'work_schedule' => 'day', 'mentorship' => false, 'paid_training' => false]);
    $other->create(['title' => 'Summer placement', 'employment_type_id' => EmploymentType::whereSlug('internship')->sole()->id]);
    $this->actingAs($this->candidate)->get(route('candidate.recommendations.index'))->assertOk()
        ->assertSeeInOrder(['Diesel workshop', 'Day position'])->assertSee('Matches your early career goals')
        ->assertDontSee('Apprenticeship by title only')->assertDontSee('Summer placement');
    $this->profile->forceFill(['opportunity_types' => ['internship']])->save();
    $this->get(route('candidate.recommendations.index'))->assertSee('Summer placement')->assertDontSee('Diesel workshop');
    $this->actingAs($this->owner)->get(route('employer.search.recommendations'))->assertDontSee('Riley Park');
});

test('school and program alerts recognize new placements, respect other filters and deduplicate deliveries', function () {
    $school = ['campus' => 'school-'.$this->school->id];
    $this->actingAs($this->candidate)->get($this->school->publicUrl())->assertOk()->assertSee(route('candidate.alerts.create', $this->campus));
    $this->get(route('candidate.alerts.create', $this->campus))->assertOk()->assertSee('Summit Automotive · Diesel systems');
    $this->post(route('candidate.alerts.store'), $this->campus + ['name' => 'New placements', 'frequency' => 'instant'])->assertSessionHasNoErrors();
    $alert = JobAlert::sole();
    $this->travel(10)->seconds();
    $this->actingAs($this->owner)->post($this->board, $this->feature)->assertSessionHasNoErrors();
    $this->get(route('employer.schools.index'))->assertOk()->assertSee('Update program');
    $this->actingAs($this->candidate)->get(JobSearch::url($this->campus))->assertOk()->assertSee('Diesel workshop');
    $this->postJson(route('candidate.alerts.preview'), $school)->assertJson(['count' => 1]);
    $this->postJson(route('candidate.alerts.preview'), $this->campus + ['program' => 'trainee'])->assertJson(['count' => 0]);
    $this->postJson(route('candidate.alerts.preview'), $this->campus)->assertJson(['count' => 1]);
    $this->travel(1)->minute();
    expect(JobAlert::dueBy(now())->pluck('id')->all())->toBe([$alert->id]);
    (new SendJobAlert($alert->id))->handle();
    Notification::assertSentTo($this->candidate, JobAlertMatches::class, fn ($notice) => $notice->matches[0]['title'] === 'Diesel workshop');
    $this->actingAs($this->owner)->delete($this->board, ['item' => $this->job->id]);
    $this->travel(1)->minute();
    $this->post($this->board, $this->feature);
    $this->travel(1)->minute();
    (new SendJobAlert($alert->id))->handle();
    Notification::assertSentToTimes($this->candidate, JobAlertMatches::class, 1);
    $this->school->forceFill(['status' => 'suspended'])->save();
    expect((new CandidateDigest($alert, $this->campus))->count())->toBe(0);
    $this->travel(1)->minute();
    (new SendJobAlert($alert->id))->handle();
    expect($alert->refresh()->is_enabled)->toBeFalse();
    $this->actingAs($this->candidate)->get(JobSearch::url($this->campus))->assertOk()->assertDontSee('Diesel workshop');
});

test('program filters stay scoped to one verified school and cannot broaden after removal', function () {
    $second = TradeSchool::forceCreate(['owner_id' => $this->owner->id, 'employer_id' => Employer::factory()->active()->for($this->owner)->create(['name' => 'Other College'])->id,
        'name' => 'Other College', 'status' => 'verified', 'city' => 'Oakland', 'state_code' => 'CA', 'summary' => 'Other', 'website' => 'https://example.org', 'evidence' => 'Staff']);
    $program = $second->programs()->create(['name' => 'Diesel systems', 'months' => 4, 'credential' => 'Certificate', 'format' => 'Hybrid', 'description' => 'Practice']);
    $this->actingAs($this->owner)->post($this->board, ['school_program_id' => $program->id] + $this->feature)->assertSessionHasErrors('school_program_id');
    $this->post($this->board, ['item' => $this->job->id])->assertSessionHasNoErrors();
    $count = fn () => (new CandidateDigest(new JobAlert, $this->campus))->count();
    expect($count())->toBe(0);
    $this->post($this->board, $this->feature)->assertSessionHasNoErrors();
    expect($count())->toBe(1);
    $this->program->delete();
    expect($count())->toBe(0);
    $this->actingAs($this->candidate)->postJson(route('candidate.alerts.preview'), $this->campus)->assertUnprocessable();
});
