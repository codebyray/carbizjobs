<?php

use App\Models\Employer;
use App\Models\State;
use App\Models\TradeSchool;
use App\Models\User;

beforeEach(function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    $this->rep = User::factory()->create()->assignRole('employer');
    $this->college = Employer::factory()->active()->for($this->rep)->create(['name' => 'Sierra Auto College', 'city' => 'Fresno', 'state_code' => 'CA']);
    $this->school = fn (string $status = 'verified') => TradeSchool::forceCreate([
        'employer_id' => $this->college->id, 'owner_id' => $this->rep->id, 'name' => $this->college->name, 'city' => 'Fresno',
        'state_code' => 'CA', 'website' => 'https://example.org', 'summary' => 'Learn hands-on automotive service.',
        'evidence' => 'Staff directory entry', 'status' => $status,
    ]);
});

test('school representatives can submit a private verification request from a phone', function () {
    $this->actingAs($this->rep);
    visit(route('employer.schools.index', absolute: false))->on()->mobile()
        ->click('Represent a trade school? Request verification')
        ->fill('summary', 'Learn to maintain and diagnose electric vehicles.')
        ->fill('evidence', 'Staff directory entry for our program director')
        ->check('authorized')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Submit for verification')
        ->assertSeeIn('dialog[open]', 'Sierra Auto College')
        ->click('dialog[open] footer button.primary')
        ->assertSee('School submitted for verification.')
        ->assertSee('Pending')->assertNoJavaScriptErrors();
    expect(TradeSchool::sole()->status)->toBe('pending');
});

test('staff can verify a school through the confirmation dialog', function () {
    $school = ($this->school)('pending');
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.schools.index', absolute: false))->on()->mobile()
        ->select('status', 'pending')->press('Filter')
        ->assertSee('Staff directory entry')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Verify school')->assertSeeIn('dialog[open]', 'Sierra Auto College')
        ->click('dialog[open] footer button.primary')
        ->assertSee('School review saved.')->assertNoJavaScriptErrors();
    expect($school->refresh()->status)->toBe('verified');
});

test('a verified school can publish from its workspace and visit the public program', function () {
    ($this->school)();
    $this->actingAs($this->rep);
    visit(route('employer.schools.index', absolute: false))->on()->mobile()
        ->click('Add program')
        ->fill('#programs input[name="name"]', 'Chassis service')
        ->fill('credential', 'Certificate')->fill('months', '6')
        ->fill('description', 'Align wheels and inspect brakes.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Publish program')->assertSeeIn('dialog[open]', 'Sierra Auto College')
        ->click('dialog[open] footer button.primary')
        ->assertSee('Program published.')->click('View school page')
        ->assertSee('Chassis service')->assertSee('6 months')->assertNoJavaScriptErrors();
});

test('visitors can find a verified program and school without seeing evidence', function () {
    $school = ($this->school)();
    $school->programs()->create(['name' => 'Hybrid diagnostics', 'format' => 'On campus', 'credential' => 'Diploma', 'months' => 10, 'description' => 'Troubleshoot electric powertrains.']);
    visit('/training')->on()->mobile()
        ->click('Verified trade schools')->assertPathIs('/trade-schools')
        ->fill('q', 'diagnostics')->select('state', 'CA')->press('Search schools')
        ->assertSee('Sierra Auto College')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Sierra Auto College')
        ->assertSee('10 months')->assertSee('Troubleshoot electric powertrains.')
        ->assertDontSee('Staff directory entry')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
