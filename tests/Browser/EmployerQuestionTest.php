<?php

use App\Models\Employer;
use App\Models\EmployerQuestion;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create(['title' => 'Parts Manager', 'first_published_at' => now()]);
    $this->candidate = User::factory()->create(['name' => 'Alex Rivera'])->assignRole('candidate');
    $this->actingAs($this->candidate);
});

test('a candidate can ask privately on mobile and find the thread in Messages', function () {
    visit('/companies/'.$this->company->profile_slug)->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click('Ask an employer')
        ->assertSee('Start a private conversation')
        ->assertScript('!document.querySelector("[name=share_name]").checked')
        ->select('topic', 'equipment')->fill('question_body', 'Do you provide scan tools?')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->press('Send question')->assertSee('Awaiting reply')
        ->assertSee('Your name is hidden')->assertSee('Do you provide scan tools?')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->assertNoJavaScriptErrors();

    visit('/messages')->on()->mobile()->click('.em-tabs a[href*="questions"]')
        ->assertSeeIn('.pm-preview', 'Tools and equipment')
        ->click('.pm-preview')->assertSee('Do you provide scan tools?')->assertNoJavaScriptErrors();

    expect(EmployerQuestion::sole()->shared_name)->toBeNull();
});

test('a job question can include a name and the owner can answer in the live composer', function () {
    visit(parse_url($this->job->publicUrl(), PHP_URL_PATH))
        ->click('Ask an employer')->assertSee('Parts Manager')
        ->select('topic', 'schedule')->fill('question_body', 'Do you rotate weekends?')
        ->check('input[name=share_name]')->press('Send question')
        ->assertSee('You shared your name as Alex Rivera')->assertNoJavaScriptErrors();

    $this->actingAs($this->owner);
    visit('/messages')->assertSeeIn('.pm-preview', 'Alex Rivera')->click('.pm-preview')
        ->assertSee('Do you rotate weekends?')->assertDontSee('View candidate profile')
        ->fill('body', 'Every other Saturday.')->press('Send')
        ->assertSeeIn('.pm-history', 'Every other Saturday.')->assertSeeIn('[data-question-status]', 'Answered')
        ->assertNoJavaScriptErrors();
});
