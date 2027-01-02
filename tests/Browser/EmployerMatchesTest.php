<?php

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $this->shop = Employer::factory()->active()->create([
        'name' => 'Summit Automotive', 'workplace_profile' => ['features' => ['lifts']],
    ]);
    JobListing::factory()->published()->remote()->for($this->shop)->create(['title' => 'Parts advisor']);
});

test('mobile candidates can match, compare, save privately and separately follow a company', function () {
    visit(route('candidate.employers.index', absolute: false))->on()->mobile()
        ->assertSee('Summit Automotive')->click('.match-options summary')->check('input[value="lifts"]')
        ->press('Save employer preferences')->assertSee('View workplace')->assertSee('Parts advisor')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('[data-compare-company]')->assertSeeIn('.compare-tray', '1 of 4')
        ->press('Save employer')->assertSeeIn('.portal-toast', 'Employer saved privately.')
        ->click('Add private note')->assertSee('Private shortlists')
        ->fill('note', 'Ask about training')->fill('new_list', 'First choices')->press('Save changes')
        ->assertSee('First choices (1)')->assertSeeIn('.match-highlight', 'Ask about training')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Follow for openings')->assertSee('Following · Weekly')
        ->click('.employer-list-link:last-child')->assertSee('Rename shortlist')->assertSee('Ask about training')->assertNoJavaScriptErrors();
});

test('directory saves preserve active filters and reopen the private editor', function () {
    visit(route('companies.index', ['features' => ['lifts']], absolute: false))
        ->click('[aria-label="Save Summit Automotive privately"]')
        ->assertSeeIn('.discovery-chips', 'Vehicle lifts')->click('[aria-label="Edit private note for Summit Automotive"]')
        ->assertSee('Edit note and shortlists')->fill('note', 'Training opportunities')->press('Save changes')
        ->assertSeeIn('.match-highlight', 'Training opportunities')->assertNoJavaScriptErrors();
});
