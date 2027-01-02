<?php

use App\Models\CandidateInterest;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors', 'accept_general_applications' => true]);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create(['title' => 'Parts Manager', 'first_published_at' => now()]);
    $this->candidate = User::factory()->create(['name' => 'Alex Rivera'])->assignRole('candidate');
    $this->actingAs($this->candidate);
});

test('a mobile candidate can introduce themselves and withdraw without applying', function () {
    visit('/companies/'.$this->company->profile_slug)->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click("I'm interested")->assertSee('Express interest')
        ->assertScript('!document.querySelector("[name=community]").checked && !document.querySelector("[name=consent]").checked')
        ->fill('interest_body', 'I specialize in parts inventory.')->check('input[name=consent]')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->press('Send introduction')->assertSee('Your introduction')->assertSee('I specialize in parts inventory.')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->press('Withdraw interest')->click('dialog[open] .primary')->assertSee('Withdrawn')
        ->assertNoJavaScriptErrors();

    expect(CandidateInterest::sole()->introduction)->toBeNull();
});

test('a listing introduction can receive a job specific invitation', function () {
    visit(parse_url($this->job->publicUrl(), PHP_URL_PATH))
        ->click("I'm interested")->assertSee('Parts Manager')
        ->fill('interest_body', 'I have five years of parts experience.')->check('input[name=consent]')
        ->press('Send introduction')->assertSee('Your introduction')->assertNoJavaScriptErrors();

    $this->actingAs($this->owner);
    visit(parse_url(route('employer.interests.index'), PHP_URL_PATH))->on()->mobile()
        ->assertSee('Alex Rivera')->click('.em-list .listing-line')->assertSee('I have five years of parts experience.')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->press('Send invitation')->click('dialog[open] .primary')->assertSee('Invitation sent')
        ->assertNoJavaScriptErrors();

    $this->actingAs($this->candidate);
    visit(parse_url(route('candidate.interests.index'), PHP_URL_PATH))
        ->assertSee('Summit Motors')->click('.em-list .listing-line')->assertSee('You’re invited to apply')
        ->click('View job and apply')->assertSee('Parts Manager')->assertNoJavaScriptErrors();
});
