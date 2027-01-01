<?php

use App\Models\Employer;
use App\Models\HiringEvent;
use App\Models\User;

test('an owner opens the event desk on mobile and switches companies from a desktop report', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $event = HiringEvent::forceCreate(['title' => 'Technician open house', 'slug' => 'service-open-house', 'employer_id' => $company->id,
        'owner_id' => $owner->id, 'format' => 'virtual', 'description' => 'Meet our team', 'instructions' => 'Register online',
        'timezone' => 'America/Chicago', 'starts_at' => now()->subDays(2), 'ends_at' => now()->subDay(),
        'published_at' => now()->subWeek(), 'accept_rsvps' => true]);
    $entry = $event->registrations()->forceCreate(['user_id' => User::factory()->create()->assignRole('candidate')->id, 'status' => 'confirmed']);
    $event->visits()->forceCreate(['event_registration_id' => $entry->id, 'checked_in_at' => $event->starts_at, 'interview' => 'completed']);
    $this->actingAs($owner);
    visit('/hiring-events')->on()->mobile()->click('Event analytics')
        ->assertSee('Hiring event analytics')
        ->assertScript('getComputedStyle(document.querySelector("#comparison tbody tr")).display === "grid"')
        ->assertScript('document.querySelector("#comparison td").dataset.label === "RSVP attendance"')
        ->assertSee('Compare events')->assertSee('100%')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.analytics-period a[href*="days=7"]')->assertQueryStringHas('days', '7')
        ->click('#comparison tbody a')->assertSee('Full event history')->assertQueryStringHas('event', (string) $event->id)
        ->assertSee('Event interviews')->assertSee('100%')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Check-in desk')->assertSee('Attendance')->assertNoJavaScriptErrors();

    $other = Employer::factory()->active()->for($owner)->create();
    visit('/analytics/events?company='.$company->id)
        ->assertSee('Compare events')
        ->assertScript('getComputedStyle(document.querySelector("#comparison tbody tr")).display === "table-row"')
        ->click('#comparison tbody a')->assertSee('Full event history')
        ->select('company', (string) $other->id)->assertSee('No events started in this period')
        ->assertQueryStringHas('company', (string) $other->id)->assertNoJavaScriptErrors();
});
