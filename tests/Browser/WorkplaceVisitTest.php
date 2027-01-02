<?php

use App\Models\Employer;
use App\Models\HiringEvent;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;

beforeEach(function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Valley Service', 'keep_careers_live' => true]);
});

test('an owner schedules a group workplace visit from the multi-company picker on mobile', function () {
    Employer::factory()->active()->for($this->owner)->create(['name' => 'Second shop']);
    $this->actingAs($this->owner);
    $date = now()->addWeek()->format('mdY');
    visit('/hiring-events')->on()->mobile()->click('Schedule a visit')->click('dialog[open] a[href*="/new/'.$this->company->id.'?visit=1"]')->assertSee('Valley Service')
        ->select('visit_type', 'workplace_visit')->fill('title', 'Meet the parts department')
        ->fill('description', 'See our inventory team in action.')->fill('address', '100 Main Street')->fill('zip_code', '92555')
        ->fill('visitor_requirements', 'Wear closed shoes.')->fill('instructions', 'Check in at reception.')
        ->select('timezone', 'America/Los_Angeles')
        ->typeSlowly('#slot-starts_at', $date.'1000a', 20)->typeSlowly('#slot-ends_at', $date.'1100a', 20)
        ->click('input[name=group][value="1"]')->fill('input[type=number][name=capacity]', '4')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->press('Save draft')->assertSee('Group of up to 4')->assertDontSee('Interview slots')
        ->press('Publish visit')->click('dialog[open] .primary')->assertSee('Check-in desk')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')->assertNoJavaScriptErrors();
    expect(HiringEvent::sole()->visit_type)->toBe('workplace_visit');
});

test('candidates can find a tour, reserve it and cancel from My events on mobile', function () {
    HiringEvent::forceCreate([
        'title' => 'Saturday service tour', 'slug' => 'service-tour', 'employer_id' => $this->company->id,
        'owner_id' => $this->owner->id, 'format' => 'in_person', 'visit_type' => 'shop_tour',
        'venue' => 'Service center', 'address' => '100 Main Street', 'city' => 'Moreno Valley', 'state_code' => 'CA', 'zip_code' => '92555',
        'description' => 'Meet our technicians.', 'instructions' => 'Check in at reception.', 'visitor_requirements' => 'Wear closed shoes.',
        'timezone' => 'America/Los_Angeles', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHour(),
        'published_at' => now(), 'accept_rsvps' => true, 'capacity' => 1,
    ]);
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/companies/'.$this->company->profile_slug)->on()->mobile()->click('a[href="#visits"]')
        ->assertSee('One-on-one')->click('#visits a')->assertSee('Wear closed shoes.')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click('Reserve a visit')->check('consent')->press('Reserve a visit')->click('dialog[open] .primary')
        ->assertSee('Visit confirmed')->assertSee('Add visit to calendar')->assertNoJavaScriptErrors();

    visit('/my-events')->on()->mobile()->click('.listing-line')->press('Cancel reservation')
        ->click('dialog[open] .primary')->assertSee('Reservation cancelled')->assertNoJavaScriptErrors();
});
