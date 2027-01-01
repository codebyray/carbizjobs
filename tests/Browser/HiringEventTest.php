<?php

use App\Models\Employer;
use App\Models\HiringEvent;
use App\Models\JobListing;
use App\Models\User;

test('an owner can create, preview, publish and cancel a virtual event from a phone', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->remote()->published()->for($company)->create(['title' => 'Technician apprentice']);
    $date = now()->addWeek()->format('mdY');
    $this->actingAs($owner);

    visit('/hiring-events')->on()->mobile()->click('New event')
        ->fill('title', 'Virtual technician open house')->fill('description', 'Meet the technicians.')
        ->click('input[value="virtual"]')->fill('instructions', 'Request a link from the host.')
        ->select('timezone', 'America/Chicago')
        ->typeSlowly('#slot-starts_at', $date.'1000a', 20)
        ->typeSlowly('#slot-ends_at', $date.'1130a', 20)
        ->check('input[name="jobs[]"]')->fill('capacity', '50')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Save draft')->assertSee('Private draft')->click('Preview event')
        ->assertSee('Private preview')->assertSee('Technician apprentice')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.careers-preview a')->assertSee('Private draft')
        ->press('Publish event')
        ->click('dialog[open] .primary')
        ->assertSee('Public event page')->fill('count', '2')->press('Add interview slots')
        ->assertSee('Remove slot')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Cancel event')->click('dialog[open] .primary')
        ->assertSee('Event cancelled')->assertNoJavaScriptErrors();
    expect(HiringEvent::sole()->cancelled_at)->not->toBeNull();
});
