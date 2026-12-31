<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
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
        ->click('[data-day="'.$second->toDateString().'"]')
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
