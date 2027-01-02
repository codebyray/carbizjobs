<?php

use App\Models\Employer;
use App\Models\EmployerFaq;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->site = 'abcdefghijklmnopqrstuvwx';
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Summit Motors', 'keep_careers_live' => true,
        'career_locations' => [['id' => $this->site, 'name' => 'East Garage', 'city' => 'Riverside', 'state' => 'CA', 'zip' => '92501']],
    ]);
});

test('owners can publish a template and take it back to draft on mobile', function () {
    $this->actingAs($this->owner);
    visit('/companies')->on()->mobile()->click('FAQs')->click('Add FAQ')
        ->select('site', $this->site)->select('topic', 'training')->press('Use template')
        ->assertValue('textarea[name=question]', EmployerFaq::TEMPLATES['training'])
        ->fill('answer', 'Yes, we cover ASE certification fees.')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->press('Publish FAQ')->assertSee('Published')->assertSee('East Garage')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click('Edit')->press('Unpublish and save draft')->assertSee('Draft')->assertNoJavaScriptErrors();
    expect(EmployerFaq::sole()->published_at)->toBeNull();
});

test('mobile readers can search answer text, filter workplaces and change their vote', function () {
    foreach ([
        ['main', 'When does the shop open?', 'We open at eight.'],
        [$this->site, 'What tools do you supply?', 'The shop provides diagnostic scanners.'],
        ['company', 'Is training paid?', 'We reimburse ASE exams.'],
    ] as [$site, $question, $answer]) {
        EmployerFaq::forceCreate([
            'employer_id' => $this->company->id, 'owner_id' => $this->owner->id, 'published_at' => now(),
            'topic' => 'equipment', 'site' => $site, 'question' => $question, 'answer' => $answer,
        ]);
    }

    visit('/companies/'.$this->company->profile_slug)->on()->mobile()->click('a[href="#faqs"]')
        ->select('#faqs select', $this->site)->assertSee('2 answers')
        ->assertSee('Is training paid?')->assertDontSee('When does the shop open?')
        ->fill('#faqs input[type=search]', 'SCANNERS')->assertSee('1 answer')
        ->assertSee('The shop provides diagnostic scanners.')->assertDontSee('Is training paid?')
        ->click('#faqs details[open] button[value="1"]')
        ->assertScript('document.querySelector("#faqs details[open] button[value=\"1\"]").getAttribute("aria-pressed") === "true"')
        ->click('#faqs details[open] button[value="0"]')
        ->assertScript('document.querySelector("#faqs details[open] button[value=\"0\"]").getAttribute("aria-pressed") === "true"')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->fill('#faqs input[type=search]', 'nonexistent')->assertSee('No matching answers')
        ->press('Clear filters')->assertSee('When does the shop open?')->assertNoJavaScriptErrors();
});
