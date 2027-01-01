<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CalendarConnection;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\InterviewAvailability;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($this->owner)->create();
    $job = JobListing::factory()->published()->for($company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'link_type' => LinkType::OnSite,
    ]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => 'Lead technician', 'company_name' => 'Auto Service', 'applicant' => ['name' => 'Alex Hunter', 'email' => $this->candidate->email],
        'invitation' => 'video', 'invited_at' => now(), 'interview_reply' => 'interested', 'replied_at' => now(),
    ]);
    $this->actingAs($this->owner);
});

test('mobile calendar controls confirm disconnection without submitting weekly hours', function () {
    config(['services.calendars.google' => ['client_id' => 'test', 'client_secret' => 'test']]);
    CalendarConnection::forceCreate([
        'user_id' => $this->owner->id, 'provider' => 'google', 'checked_at' => now(),
        'access_token' => 'browser', 'refresh_token' => 'refresh', 'expires_at' => now()->addHour(),
    ]);
    visit('/interviews/availability')->on()->mobile()->assertSee('Connected calendars')
        ->assertSee('Google Calendar')->assertSee('Check now')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('[aria-label="Disconnect Google Calendar"]')->assertSeeIn('dialog[open]', 'Disconnect Google Calendar?')
        ->click('dialog[open] footer .primary')->assertSee('Google Calendar disconnected.')
        ->assertNoJavaScriptErrors();
    expect(CalendarConnection::count())->toBe(0)->and(InterviewAvailability::count())->toBe(0);
});

test('mobile team collaboration confirms a task, shares an evaluation and shows team history', function () {
    $card = PipelineEntry::forceCreate([
        'user_id' => $this->owner->id, 'employer_id' => $this->entry->listing->employer_id,
        'application_submission_id' => $this->entry->id, 'job_listing_id' => $this->entry->job_listing_id, 'stage' => 'interested',
    ]);
    visit(route('employer.pipeline.record', $card, absolute: false))->on()->mobile()
        ->click('.candidate-record .em-tabs a:last-child')->assertSee('Team tasks')
        ->click('Add task')->fill('#team-tasks input[name=title]', 'Check assessment')
        ->fill('input[name=due_on]', now()->addDays(2)->toDateString())
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Assign task')->assertSeeIn('dialog[open]', 'Share this task')
        ->click('dialog[open] footer .primary')->assertSee('Task assigned.')->assertSee('Check assessment')
        ->click('Add evaluation')->select('recommendation', 'advance')
        ->fill('#team-evaluations textarea', 'Accurate diagnosis')
        ->press('Share evaluation')->click('dialog[open] footer .primary')->assertSee('Accurate diagnosis')
        ->fill('#team-notes textarea', 'Technical review complete')->press('Share note')
        ->click('dialog[open] footer .primary')->assertSee('Team note shared.')
        ->press('Complete task')->click('dialog[open] footer .primary')->assertSee('No open tasks')
        ->click('Activity timeline')->assertSee('Task completed')->assertSee('Evaluation · Advance')->assertSee('Technical review complete');
});

test('mobile recruiting timeline lets employers filter and return to the overview', function () {
    visit('/applicants')->on()->mobile()->click('Candidate record')->click('Activity timeline')
        ->assertSee('Application submitted')->assertSee('Candidate expressed interest')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->select('type', 'interviews')->press('Filter')->assertSee('Video interview invitation sent')
        ->assertDontSee('Application submitted')->click('Reset')->assertSee('Application submitted')
        ->click('Overview')->assertSee('Schedule interview');
});

test('guided workflow displays the current stage and requires confirmation before opting in', function () {
    $card = PipelineEntry::forceCreate([
        'user_id' => $this->owner->id, 'employer_id' => $this->entry->listing->employer_id,
        'application_submission_id' => $this->entry->id, 'job_listing_id' => $this->entry->job_listing_id, 'stage' => 'interested',
    ]);
    visit(route('employer.pipeline.record', $card, absolute: false))->on()->mobile()
        ->assertSeeIn('[aria-current="step"]', 'Interested')->assertSeeIn('#record-next-title', 'Choose interview times')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Enable stage updates')->assertSeeIn('dialog[open]', 'visible to your hiring team')
        ->click('dialog[open] footer [autofocus]')->assertSee('Enable stage updates')
        ->press('Enable stage updates')->click('dialog[open] footer .primary')
        ->assertSee('Disable stage updates')->assertSee('Automatic stage updates enabled.');
    expect($card->refresh()->auto_advance)->toBeTrue();
});

test('mobile applicants can start scheduling directly from the candidate record', function () {
    visit('/applicants')->on()->mobile()->click('Candidate record')
        ->assertSee('Alex Hunter')->assertSee('Contact & consent')->assertSee('Schedule interview')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.record-buttons [data-interview-action]')->assertSee('Interview type');
});

test('shortlist and pipeline records open the same job without automatically linking an application', function () {
    $job = $this->entry->listing;
    $profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'alex-hunter', 'display_name' => 'Alex Hunter',
        'headline' => 'Technician', 'intro' => 'Automotive technician', 'visibility' => 'public', 'accepts_contact' => true,
    ]);
    $this->owner->savedCandidates()->create(['candidate_profile_id' => $profile->id]);
    $card = PipelineEntry::forceCreate([
        'user_id' => $this->owner->id, 'employer_id' => $job->employer_id, 'candidate_profile_id' => $profile->id,
        'job_listing_id' => $job->id, 'stage' => 'interviewing',
    ]);
    visit(route('employer.shortlists.index', absolute: false))->click('Candidate record')
        ->assertSee('Positions')->click('.record-link')->assertSee('Application #'.$this->entry->id)
        ->assertSee('Interviewing')->assertSee('Pipeline activity')->assertSee('Schedule interview');
    visit('/pipeline')->click('Candidate record')->assertSee('Application #'.$this->entry->id)
        ->assertSee('Professional profile')->assertSee('Schedule interview')->click('Request contact')
        ->assertValue('#contact-dialog[open] select[name=employer_id]', (string) $job->employer_id)
        ->assertSee('Acceptance lets you discuss other jobs at this company too.');
    expect($card->refresh()->application_submission_id)->toBeNull();
});

test('a pipeline introduction selects the card company and job even with another conversation', function () {
    $company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Northline Motors']);
    $job = JobListing::factory()->published()->for($company)->create([
        'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null,
    ]);
    $profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'alex-hunter', 'display_name' => 'Alex Hunter', 'headline' => 'Technician',
        'intro' => 'Automotive technician', 'visibility' => 'public', 'accepts_contact' => true,
    ]);
    ContactRequest::forceCreate([
        'sender_id' => $this->owner->id, 'candidate_profile_id' => $profile->id, 'employer_id' => $this->entry->listing->employer_id,
        'introduction' => 'We would like to connect with you.', 'status' => 'accepted',
    ]);
    PipelineEntry::forceCreate([
        'user_id' => $this->owner->id, 'employer_id' => $company->id, 'candidate_profile_id' => $profile->id,
        'job_listing_id' => $job->id, 'stage' => 'interviewing',
    ]);

    visit(route('employer.pipeline.index', absolute: false))->click('Request contact')
        ->assertValue('#contact-dialog[open] select[name=employer_id]', (string) $company->id)
        ->assertValue('#contact-dialog select[name=job_listing_id]', (string) $job->id)
        ->fill('introduction', 'We would like to discuss this position with you.')
        ->press('Send request')->assertSee('View request');
});

test('the collapsed applicant row opens a focused interview invitation', function () {
    $this->entry->forceFill(['invitation' => null, 'invited_at' => null, 'interview_reply' => null, 'replied_at' => null])->save();
    visit('/applicants')->on()->mobile()->click('summary [data-interview-action]')
        ->assertSee('Interview format')->select('select[name=choice]', '1')
        ->press('Preview invitation')->assertSee('Review interview invitation')
        ->press('Send interview invitation')->click('dialog[open] footer .primary')
        ->assertSee('Awaiting interview reply')->assertNoJavaScriptErrors();
    expect($this->entry->refresh()->invitation->value)->toBe('video');
});

test('owners can type continuously and choose a second date and time from the mobile calendar', function () {
    $first = now('America/Chicago')->addDays(3);
    $second = now('America/Chicago')->addMonthNoOverflow()->startOfMonth()->addDays(6);
    visit('/applicants')->on()->mobile()->click('summary [data-interview-action]')
        ->assertSee('Schedule interview')->select('select[name=timezone]', 'America/Chicago')
        ->fill('location', 'https://meet.example.com/private')
        ->typeSlowly('#slot-0', $first->format('mdY').'0130p', 25)
        ->assertValue('#slot-0', $first->format('m/d/Y').' 01:30')
        ->assertScript('document.querySelector("[name=\"slots[]\"]").value === "'.$first->toDateString().'T13:30"')
        ->click('[aria-label="Choose date and time for option 2"]')
        ->assertSeeIn('dialog[open]', 'Choose date and time')->click('dialog[open] [aria-label="Next month"]')
        ->click('.iv-picker[open] [data-day="'.$second->toDateString().'"]')
        ->select('dialog[open] select[x-model=hour]', '11')->select('dialog[open] select[x-model=minute]', '45')
        ->select('dialog[open] select[x-model=meridiem]', 'AM')
        ->assertScript('document.querySelector(".iv-picker[open]").scrollWidth <= window.innerWidth')
        ->click('dialog[open] footer .primary')->assertValue('#slot-1', $second->format('m/d/Y').' 11:45')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Send interview times')->click('dialog[open] footer .primary')->assertSee('Interview times sent.')
        ->assertNoJavaScriptErrors();

    expect(Interview::sole()->slots)->toBe([
        $first->setTime(13, 30)->utc()->toDateTimeString(), $second->setTime(11, 45)->utc()->toDateTimeString(),
    ]);
});

test('an employer can set weekly availability and send a booking invitation', function () {
    visit('/interviews')->click('Availability')->assertSee('Weekly hours')
        ->select('select[name=enabled]', '1')->select('select[name=timezone]', 'America/Chicago')
        ->press('Add date off')->fill('input[type=date]', now()->addMonth()->toDateString())
        ->assertScript('new FormData(document.querySelector(".iv-availability")).get("hours[1][0][start]") === "09:00"')
        ->press('Save availability')->assertSeeIn('dialog[open]', 'Update your availability')
        ->click('dialog[open] footer .primary')->assertSee('Interview availability saved.')
        ->assertNoJavaScriptErrors();

    expect(InterviewAvailability::sole()->hours)->toHaveCount(5);
    visit('/interviews/application/'.$this->entry->id)->assertSee('Scheduling method')
        ->select('select[name=mode]', 'availability')->assertSee('Self-scheduling')
        ->fill('location', 'https://meet.example.com/private')
        ->press('Send interview times')->click('dialog[open] footer .primary')
        ->assertSee('Self-scheduling open')->assertNoJavaScriptErrors();

    expect(Interview::sole()->booking_until)->not->toBeNull();
});

test('an invited candidate can book from a phone after reviewing the time', function () {
    $this->put(route('interviews.availability.update'), [
        'revision' => 0, 'enabled' => 1, 'timezone' => 'America/Chicago', 'buffer' => 10, 'notice' => 12,
        'hours' => [now('America/Chicago')->addDays(3)->dayOfWeekIso => [['start' => '09:00', 'end' => '12:00']]],
    ])->assertSessionHasNoErrors();
    $this->post(route('interviews.application.store', $this->entry), [
        'mode' => 'availability', 'duration' => 45, 'format' => 'video', 'location' => 'https://meet.example.com/private',
    ])->assertSessionHasNoErrors();
    $meeting = Interview::sole();
    $this->actingAs($this->candidate);
    visit('/interviews/availability')->on()->mobile()->assertSee('Weekly hours')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
    visit('/interviews/'.$meeting->id)->on()->mobile()->assertSee('Choose an interview time')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->select('select[name=zone]', 'America/Los_Angeles')->press('Update')
        ->assertSeeIn('.iv-openings[open]', '7:00 AM')
        ->click('.iv-openings[open] form:first-child button')
        ->assertSeeIn('dialog[open]', 'Book 45 minutes with Auto Service')
        ->click('dialog[open] footer .primary')->assertSee('Confirmed appointment')
        ->assertSee('Calendar (.ics)')->assertNoJavaScriptErrors();

    expect($meeting->refresh()->status)->toBe('confirmed');
});
