<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $owner = User::factory()->create()->assignRole('employer');
    $candidate = User::factory()->create()->assignRole('candidate');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Summit Motors']);
    $job = JobListing::factory()->published()->remote()->for($company)->create([
        'title' => 'Service lead', 'link_type' => LinkType::OnSite, 'apply_url' => null,
    ]);
    $this->entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'user_id' => $candidate->id, 'owner_id' => $owner->id,
        'company_name' => $company->name, 'job_title' => $job->title, 'rejected_at' => now(),
        'applicant' => ['name' => $candidate->name, 'email' => $candidate->email],
    ]);
    $this->actingAs($candidate);
});

test('a candidate can rate an interview from a phone without exposing scores on their application', function () {
    $this->entry->forceFill(['invitation' => 'video', 'invited_at' => now()->subDays(2),
        'interview_reply' => 'interested', 'replied_at' => now()->subDay()])->save();
    Interview::forceCreate([
        'application_submission_id' => $this->entry->id, 'job_listing_id' => $this->entry->job_listing_id,
        'starts_at' => now()->subHours(2), 'active_until' => now()->subHour(), 'duration' => 60,
        'timezone' => 'America/Denver', 'format' => 'video', 'location' => 'https://meet.example.com/private',
        'slots' => [], 'status' => 'confirmed', 'attendance' => 'completed',
    ]);
    $path = route('candidate.submissions.show', $this->entry, absolute: false);
    visit($path)->on()->mobile()->click('Rate experience')->assertSee('Anonymous and private by default')->assertNotChecked('share_ratings')
        ->assertSee('Interview experience')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('input[name=overall][value="5"]')->click('input[name=communication][value="4"]')
        ->click('input[name=professionalism][value="3"]')->click('input[name=accuracy][value="unknown"]')
        ->click('input[name=interview][value="5"]')->check('input[value="schedule"]')
        ->check('input[value="updates"]')->check('input[value="pay"]')
        ->assertDisabled('input[value="timing"]')->uncheck('input[value="updates"]')->assertEnabled('input[value="timing"]')
        ->check('share_ratings')->assertNotChecked('share_themes')->check('share_themes')
        ->check('consent')->press('Submit feedback')
        ->assertSeeIn('.portal-toast', 'Your anonymous hiring feedback was received.')
        ->assertSee('Feedback submitted')->assertSee('Service lead')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
    visit($path)->assertSee('Feedback submitted')->assertDontSee('Rate experience')->assertDontSee('Easier scheduling');
    expect(DB::table('hiring_feedback')->sole()->interview)->toBe(5)
        ->and(EmployerReputation::sole()->totals['themes'])->toMatchArray(['schedule' => 1, 'pay' => 1]);
});

test('candidates can discover eligible jobs and cancel without leaving a receipt', function () {
    visit(route('candidate.submissions.index', absolute: false))
        ->click('.em-heading a[href*="hiring-feedback"]')->assertSee('Summit Motors')
        ->click('.hiring-feedback-row a')->assertSee('Verified interaction')->assertDontSee('Interview experience')
        ->click('input[name=accuracy][value="3"]')->click('Cancel')
        ->assertSee('Rate experience')->assertNoJavaScriptErrors();
    expect(DB::table('hiring_feedback_receipts')->count())->toBe(0);
});
