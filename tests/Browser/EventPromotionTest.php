<?php

use App\Models\Employer;
use App\Models\GeneralApplication;
use App\Models\HiringEvent;
use App\Models\User;

test('a host creates a tracked event graphic and confirms invitations on mobile', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $event = HiringEvent::forceCreate(['title' => 'Service open house', 'slug' => 'service-open-house', 'employer_id' => $company->id,
        'owner_id' => $owner->id, 'format' => 'virtual', 'description' => 'Meet our team', 'instructions' => 'Register online',
        'timezone' => 'America/Chicago', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHour(),
        'published_at' => now(), 'accept_rsvps' => true, 'capacity' => 2]);

    $candidate = User::factory()->create()->assignRole('candidate');
    GeneralApplication::forceCreate(['employer_id' => $company->id, 'owner_id' => $owner->id,
        'user_id' => $candidate->id, 'company_name' => $company->name, 'department' => 'Parts', 'consented_at' => now(), 'community_at' => now(), 'applicant' => ['name' => 'Private name']]);

    $this->actingAs($owner);
    visit('/hiring-events/'.$event->id)->on()->mobile()->click('Promote event')
        ->assertScript('document.querySelector("canvas").width === 1080')
        ->select('format', 'wide')->assertScript('document.querySelector("canvas").width === 1200')
        ->select('format', 'flyer')->assertScript('document.querySelector("canvas").height === 2200')
        ->select('channel', 'linkedin')->assertScript('document.querySelector("[data-kit-post]").value.includes("/linkedin")')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('a[href*="audience=community"]')->assertSee('Private name')
        ->check('input[name="recipients[]"]')->press('Send invitations')->assertScript('document.querySelector("dialog[open]").textContent.includes("Private name")')->click('dialog[open] .primary')
        ->assertSee('Invitations sent.')->assertSee('1 invited')->assertNoJavaScriptErrors();
    expect($event->invitations()->sole()->user_id)->toBe($candidate->id);
});
