<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\InterviewAnswer;
use App\Models\InterviewPractice;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create([
        'name' => 'Summit Motors', 'description' => 'A family-owned dealership with a dedicated service team.',
    ]);
    $job = JobListing::factory()->remote()->published()->for($company)->create([
        'title' => 'Technical Support Specialist', 'link_type' => LinkType::OnSite,
        'description' => 'Help service teams troubleshoot electrical faults and review diagnostic reports.',
        'required_skills' => ['Electrical diagnostics'], 'preferred_skills' => ['Customer service'],
    ]);
    $candidate = User::factory()->create()->assignRole('candidate');
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $owner->id, 'user_id' => $candidate->id,
        'job_title' => $job->title, 'company_name' => $company->name, 'applicant' => ['name' => 'Alex Hunter', 'email' => $candidate->email],
        'invitation' => 'video', 'invited_at' => now(), 'interview_reply' => 'interested', 'replied_at' => now(),
    ]);
    $this->meeting = Interview::forceCreate([
        'application_submission_id' => $entry->id, 'job_listing_id' => $job->id,
        'starts_at' => now()->addDay(), 'active_until' => now()->addDay()->addHour(), 'duration' => 60,
        'timezone' => 'America/Denver', 'format' => 'video', 'location' => 'https://meet.example.com/private',
        'slots' => [], 'status' => 'confirmed',
    ]);
    $this->actingAs($candidate);
});

test('mobile candidates check off tasks and save private text from the interviews list', function () {
    visit('/interviews')->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.prep-link')->assertSee('Preparation checklist')->assertSee('0 of 5 done')
        ->click('a[href="#prep-context"]')->assertSee('Job description')
        ->click('a[href="#prep-checklist"]')
        ->check('input[value=logistics]')->assertSee('1 of 5 done')->assertSee('Unsaved changes')
        ->fill('textarea[name=talking_points]', 'Training junior technicians')
        ->fill('textarea[name=notes]', 'Ask about the service team')
        ->press('Save preparation')->assertSee('Interview preparation saved.')
        ->assertChecked('input[value=logistics]')->assertSee('1 of 5 done')
        ->assertValue('textarea[name=notes]', 'Ask about the service team')
        ->assertValue('textarea[name=talking_points]', 'Training junior technicians')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('dashboard shortcut opens the correct interview alongside its role details', function () {
    visit('/dashboard')->click('.prep-link')->assertPathIs('/interviews/'.$this->meeting->id.'/prepare')
        ->assertSee('Preferred skills')->assertSee('Summit Motors')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('talking points accept a private example only when it fits and the candidate confirms', function () {
    InterviewAnswer::forceCreate(['user_id' => auth()->id(), 'kind' => 'accomplishment', 'title' => 'Training',
        'competency' => 'teamwork', 'details' => ['action' => 'Coached two apprentices.', 'result' => 'Both qualified.']]);
    $draft = str_repeat('A', 2999);
    visit('/interviews/'.$this->meeting->id.'/prepare')
        ->fill('textarea[name=talking_points]', $draft)
        ->click('Use a saved example')->assertVisible('.answer-picker select')
        ->select('.answer-picker select', 'Accomplishment · Training · Teamwork')->assertSee('Both qualified.')
        ->assertValue('textarea[name=talking_points]', $draft)
        ->press('Append to talking points')->assertSee('There is not enough room')
        ->assertValue('textarea[name=talking_points]', $draft)
        ->fill('textarea[name=talking_points]', 'Training story')
        ->press('Append to talking points')->press('Save preparation')->assertSee('Interview preparation saved.')
        ->assertValue('textarea[name=talking_points]', "Training story\n\nCoached two apprentices.\n\nBoth qualified.")
        ->assertNoJavaScriptErrors();
});

test('a mobile candidate saves employer questions, reflects on a past round and personalizes a thank-you', function () {
    visit('/interviews/'.$this->meeting->id.'/prepare')->on()->mobile()
        ->fill('textarea[name=questions]', 'How large is the team?')
        ->click('Browse suggested questions')->click('Expectations')
        ->assertValue('textarea[name=questions]', "How large is the team?\n\nWhat would you like me to accomplish in my first 90 days?")
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Save preparation')->assertSee('Interview preparation saved.');

    $this->meeting->forceFill(['starts_at' => now()->subHours(2), 'active_until' => now()->subHour()])->save();
    visit('/interviews')->on()->mobile()->click('History')
        ->click('.prep-link')->assertSee('Interview follow-up')->assertSee('How large is the team?')
        ->assertSee('first 90 days')->fill('textarea[name=answers]', 'Six technicians')
        ->fill('textarea[name=next_steps]', 'Send work samples')
        ->select('select[aria-label="Thank-you template"]', 'After a shop visit')
        ->assertSee('Thank you for showing me around Summit Motors')->assertValue('textarea[name=thank_you]', '')
        ->press('Append template')
        ->assertScript('document.querySelector("[name=thank_you]").value.includes("Summit Motors")')
        ->fill('textarea[name=thank_you]', 'Thank you for showing me the service bays.')
        ->press('Copy message')->assertVisible('#thank-you [role=status]')
        ->check('input[name=thank_you_sent]')
        ->fill('input[name=follow_up_on]', now()->addDays(2)->toDateString())
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Save follow-up')->assertSee('Interview follow-up saved privately.')
        ->assertValue('textarea[name=answers]', 'Six technicians')
        ->assertValue('textarea[name=thank_you]', 'Thank you for showing me the service bays.')
        ->assertChecked('input[name=thank_you_sent]')->assertSee('Scheduled')
        ->check('input[name=follow_up_done]')->press('Save follow-up')
        ->assertSee('Completed')->assertChecked('input[name=follow_up_done]')
        ->assertNoJavaScriptErrors();
});

test('mobile readiness links directly to focused practice for the next interview', function () {
    InterviewPractice::forceCreate([
        'user_id' => auth()->id(), 'role_name' => 'Service Advisor', 'completed_at' => now(),
        'questions' => [['topic' => 'customer'], ['topic' => 'technical']],
        'responses' => [['rating' => 'retry', 'submitted' => true], ['rating' => 'ready', 'submitted' => true]],
    ]);
    visit('/interviews')->on()->mobile()->click('.em-heading a[href$="/readiness"]')
        ->assertSee('0 of 5 done')->assertSee('Practice customer service')->assertSee('50%')
        ->click('7 days')->assertVisible('a[aria-current=page][href$="days=7"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Practice customer service')->assertValue('select[name=topic]', 'customer')
        ->assertSee('Technical Support Specialist')->assertNoJavaScriptErrors();
});

test('past round readiness opens the correct private follow-up', function () {
    $this->meeting->forceFill(['starts_at' => now()->subHours(2), 'active_until' => now()->subHour()])->save();
    visit('/interviews/readiness')->assertSee('Round 1')->assertSee('No ratings')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Reflect on your last interview')->assertPathIs('/interviews/'.$this->meeting->id.'/follow-up')
        ->assertSee('Private reflection')->assertNoJavaScriptErrors();
});
