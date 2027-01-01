<?php

use App\Models\Employer;
use App\Models\EventVisit;
use App\Models\HiringEvent;
use App\Models\User;

test('a host checks in a guest and records a walk-in interview on mobile', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $event = HiringEvent::forceCreate(['title' => 'Service open house', 'slug' => 'service-open-house', 'employer_id' => $company->id,
        'owner_id' => $owner->id, 'format' => 'virtual', 'description' => 'Meet our team', 'instructions' => 'Register online',
        'timezone' => 'America/Chicago', 'starts_at' => now()->subMinutes(10), 'ends_at' => now()->addHour(),
        'published_at' => now(), 'accept_rsvps' => true, 'capacity' => 2]);

    $candidate = User::factory()->create()->assignRole('candidate');

    $event->registrations()->forceCreate(['user_id' => $candidate->id, 'status' => 'confirmed']);
    $this->actingAs($owner);
    visit('/hiring-events/'.$event->id)->on()->mobile()->click('Check-in desk')
        ->assertSee($candidate->name)->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Check in')->click('dialog[open] .primary')->assertSee('Guest checked in.')
        ->press('Add walk-in')->fill('name', 'Rae Guest')->check('consent')->press('Check in walk-in')
        ->click('dialog[open] .primary')->assertSee('Rae Guest')->select('interview', 'completed')
        ->fill('notes', 'Met at the shop')->press('Save interview')->assertSee('Interview details saved.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('a[href*="/desk?tab=here"]')->assertSee('Rae Guest')->assertSee('Interview · Completed')->assertNoJavaScriptErrors();
    expect(EventVisit::whereNotNull('walk_in_key')->sole()->notes)->toBe('Met at the shop');
});
