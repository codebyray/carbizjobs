<?php

use App\Models\Employer;
use App\Models\HiringEvent;
use App\Models\User;

test('a candidate finds an event on mobile, registers and books an interview without exposing the guest list', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $event = HiringEvent::forceCreate(['title' => 'Service open house', 'slug' => 'service-open-house', 'employer_id' => $company->id,
        'owner_id' => $owner->id, 'format' => 'virtual', 'description' => 'Meet our team', 'instructions' => 'Register online',
        'timezone' => 'America/Chicago', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHour(),
        'published_at' => now(), 'accept_rsvps' => true, 'capacity' => 2]);
    $slot = $event->slots()->forceCreate(['starts_at' => $event->starts_at, 'ends_at' => $event->starts_at->addMinutes(30)]);
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/events')->on()->mobile()->assertSee('Service open house')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.company-card')->click('a[href*="/my-events/"]')
        ->check('consent')->press('RSVP')->click('dialog[open] .primary')->assertSee('RSVP confirmed')
        ->select('slot', (string) $slot->id)->press('Book interview')->click('dialog[open] .primary')
        ->assertSee('Your interview')->assertSee('Add interview to calendar')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Cancel RSVP')->click('dialog[open] .primary')->assertSee('RSVP cancelled')->assertNoJavaScriptErrors();
    expect($slot->booking()->exists())->toBeFalse();
});
