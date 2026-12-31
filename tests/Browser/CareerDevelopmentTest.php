<?php

use App\Models\CandidateCertification;
use App\Models\User;

beforeEach(function () {
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->candidate);
});

test('a candidate manages milestones and completes a goal on mobile', function () {
    visit('/career-development')->on()->mobile()
        ->assertSee('What would you like to achieve?')
        ->press('Add goal')
        ->fill('#goals-new input[name=title]', 'Build diagnostic skills')
        ->select('#goals-new select', 'automotive-technician')
        ->fill('#goals-new textarea', 'Attend a workshop')
        ->click('#goals-new button[type=submit]')
        ->assertSeeIn('.portal-toast', 'Goal added.')
        ->assertSeeIn('#next-steps .gap-ideas', 'Brakes')
        ->assertSee('0 of 1 milestones')
        ->click('.development-step')
        ->assertSee('1 of 1 milestones')
        ->press('Complete goal')
        ->assertSee('Completed goals (1)')
        ->click('.development-completed summary')
        ->press('Reopen goal')
        ->assertSee('1 of 1 milestones')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('role suggestions, private training records and confirmed removal work together', function () {
    CandidateCertification::forceCreate(['user_id' => $this->candidate->id, 'kind' => 'ase', 'name' => 'A6', 'expires_on' => today()->addWeek()]);
    visit('/skills-gap?role=automotive-technician')
        ->click('a[href*="/career-development?role="]')
        ->press('Plan this role')
        ->fill('#goals-new input[name=title]', 'Grow my shop skills')
        ->click('#goals-new .em-link')
        ->click('#goals-new button[type=submit]')
        ->assertSeeIn('#goals ul', 'Practice Brakes')
        ->press('Log training')
        ->fill('#training-new input[name=title]', 'Summer workshop')
        ->fill('#training-new input[name=hours]', '2.5')
        ->click('#training-new button[type=submit]')
        ->assertSeeIn('#training-history h3', 'Summer workshop')
        ->assertSeeIn('.em-stats', '2.5')
        ->assertSeeIn('#renewals', 'Due soon')
        ->click('#training-history .danger')
        ->assertSeeIn('.account-dialog[open]', 'Permanently delete')
        ->click('.account-dialog[open] footer .primary')
        ->assertSee('No training logged yet')
        ->assertNoJavaScriptErrors();
});
