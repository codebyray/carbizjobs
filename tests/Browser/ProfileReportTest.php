<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PortfolioProject;
use App\Models\ProfileReport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'casey-park', 'display_name' => 'Casey Park',
        'headline' => 'Mechanic', 'intro' => 'Restoration technician', 'visibility' => 'public']);
    $this->project = PortfolioProject::forceCreate(['user_id' => $this->candidate->id, 'title' => 'Engine restoration',
        'details' => ['description' => 'Replaced camshaft', 'skills' => [], 'tools' => [], 'completed' => null, 'result' => null],
        'before_photo' => (string) Str::uuid(), 'visibility' => 'profile']);
});

test('a mobile visitor can report a profile then a specific photo without leaving the page', function () {
    Storage::fake('local');
    Storage::disk('local')->put($this->project->path($this->project->before_photo), UploadedFile::fake()->image('test.jpg', 250, 200)->get());
    visit('/candidates/@casey-park')->on()->mobile()
        ->click('[data-kind="profile"][data-endpoint]')->assertVisible('#profile-report[open]')
        ->assertSeeIn('#profile-report-subject', 'Casey Park')
        ->select('#profile-report select[name="reason"]', 'credentials')->fill('#profile-report textarea', 'Check this claim')
        ->press('Send report')->assertSeeIn('.portal-toast', 'Thank you. Your report was sent to our review team.')
        ->assertMissing('#profile-report[open]')
        ->click('[data-kind="project"][data-endpoint]')->assertSeeIn('#profile-report-subject', 'Engine restoration')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->select('#profile-report select[name="part"]', 'before_photo')->select('#profile-report select[name="reason"]', 'stolen')
        ->press('Send report')->assertMissing('#profile-report[open]')->assertSee('Engine restoration')->assertNoJavaScriptErrors();
    expect(ProfileReport::orderBy('id')->pluck('reason')->all())->toBe(['credentials', 'stolen'])
        ->and(ProfileReport::latest('id')->first()->part)->toBe('before_photo')
        ->and(ProfileReport::latest('id')->first()->details)->toBeNull();
});

test('employers can flag a work sample selected for an application without disclosing the profile', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create(['link_type' => LinkType::OnSite]);
    $this->project->forceFill(['before_photo' => null, 'visibility' => 'employers'])->save();
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $owner->id, 'user_id' => $this->candidate->id,
        'job_title' => $job->title, 'company_name' => $company->name,
        'applicant' => ['name' => 'Casey', 'email' => $this->candidate->email, 'experience' => 'Service', 'responses' => []],
    ]);
    $entry->portfolioProjects()->attach($this->project);
    $this->actingAs($owner);
    visit(route('employer.applicants.record', $entry, absolute: false).'#portfolio')
        ->assertDontSee('Report profile')->click('[data-kind="project"][data-endpoint]')
        ->assertVisible('#profile-report[open]')->select('#profile-report select[name="reason"]', 'misrepresented')
        ->press('Send report')->assertSeeIn('.portal-toast', 'Thank you. Your report was sent to our review team.')
        ->assertNoJavaScriptErrors();
    expect(ProfileReport::sole()->part)->toBe('project');
});

test('moderators confirm report review in a styled dialog', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    ProfileReport::create(['report_key' => str_repeat('a', 64), 'candidate_profile_id' => $this->profile->id, 'label' => 'Casey Park', 'part' => 'profile', 'revision' => 1, 'reason' => 'impersonation']);
    visit(route('admin.profile-reports.index', absolute: false))->press('Mark reviewed')
        ->assertSeeIn('#admin-confirm-subject', 'as reviewed?')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('Report marked as reviewed.')->assertNoJavaScriptErrors();
    expect(ProfileReport::sole()->reviewed_at)->not->toBeNull();
});
