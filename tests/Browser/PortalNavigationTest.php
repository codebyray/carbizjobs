<?php

use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\User;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

test('mobile candidates can use the bottom bar and shortcuts while keeping access to the full menu', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));

    visit('/dashboard')->on()->mobile()
        ->assertSeeIn('.portal-dock [aria-current]', 'Home')
        ->assertScript('document.querySelector(".portal-dock").getBoundingClientRect().bottom === window.innerHeight')
        ->assertScript('[...document.querySelectorAll(".portal-dock > *")].every(el => el.offsetWidth >= 44 && el.offsetHeight >= 44)')
        ->click('.portal-dock a[href$="/saved-jobs"]')
        ->assertSeeIn('.portal-dock [aria-current]', 'Saved')
        ->click('.portal-dock button')
        ->assertSeeIn('#portal-shortcuts[open]', 'Candidate shortcuts')
        ->assertSeeIn('#portal-shortcuts', 'Job alerts')
        ->assertSeeIn('#portal-shortcuts a[href$="/applications/actions"]', 'Action center')
        ->assertScript('document.querySelector("#portal-shortcuts").scrollWidth <= window.innerWidth')
        ->click('#portal-shortcuts a[href$="/resumes"]')
        ->assertPathIs('/resumes')
        ->click('.portal-dock button')
        ->click('[aria-label="Close shortcuts"]')
        ->assertScript('document.activeElement.matches(".portal-dock button")')
        ->click('[aria-label="Open navigation"]')
        ->assertVisible('.portal-sidebar')
        ->assertNoJavaScriptErrors();
});

test('employers can move between hiring screens and open the posting form on mobile', function () {
    $owner = User::factory()->create()->assignRole('employer');
    Employer::factory()->active()->for($owner)->create();
    $this->actingAs($owner);

    visit('/dashboard')->on()->mobile()
        ->assertSeeIn('.portal-dock', 'Applicants')
        ->click('.portal-dock a[href$="/applicants"]')
        ->assertSeeIn('.portal-dock [aria-current]', 'Applicants')
        ->click('.portal-dock a[href$="/pipeline"]')
        ->assertSeeIn('.portal-dock [aria-current]', 'Pipeline')
        ->click('.portal-dock button')
        ->assertSeeIn('#portal-shortcuts[open]', 'Hiring shortcuts')
        ->click('#portal-shortcuts a[href$="/jobs/create"]')
        ->assertPathIs('/jobs/create')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('reading a conversation clears the mobile and sidebar badges together', function () {
    Notification::fake();
    $owner = User::factory()->create()->assignRole('employer');
    $candidate = User::factory()->create()->assignRole('candidate');
    $profile = CandidateProfile::forceCreate([
        'user_id' => $candidate->id, 'display_name' => 'Alex Rivera', 'handle' => 'alex-rivera',
        'visibility' => 'employers', 'accepts_contact' => true,
    ]);
    $thread = ContactRequest::forceCreate([
        'candidate_profile_id' => $profile->id, 'employer_id' => Employer::factory()->active()->for($owner)->create()->id,
        'sender_id' => $owner->id, 'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Meet our service team.',
    ]);
    $this->actingAs($owner)->postJson(route('messages.show', $thread), [
        'body' => 'Are you available on Friday?', 'client_id' => (string) Str::uuid(),
    ])->assertCreated();
    $this->actingAs($candidate);

    visit('/dashboard')->on()->mobile()
        ->assertSeeIn('.portal-dock [data-unread-threads]', '1')
        ->assertScript('document.querySelectorAll("[data-unread-threads]").length === 2')
        ->click('.portal-dock a[href$="/messages"]')
        ->click('.pm-preview')
        ->assertSee('Are you available on Friday?')
        ->assertScript('document.querySelectorAll("[data-unread-threads]").length === 0')
        ->assertNoJavaScriptErrors();
});

test('the desktop portal keeps sidebar navigation without the bottom bar', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/dashboard')->assertScript('document.querySelector(".portal-dock").offsetHeight === 0')
        ->assertVisible('.portal-sidebar')->assertNoJavaScriptErrors();
});
