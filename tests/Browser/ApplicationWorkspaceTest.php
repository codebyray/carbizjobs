<?php

use App\Enums\ApplicationStatus;
use App\Models\JobApplication;
use App\Models\User;

beforeEach(function () {
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->candidate);
});

test('a candidate can add an outside job and organize it by touch or keyboard', function () {
    visit('/dashboard')->on()->mobile()->click('.portal-dock button')
        ->click('#portal-shortcuts a[href$="/applications/board"]')->assertSee('Start your job board')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Add outside job')->assertSeeIn('.workspace dialog[open]', 'Job title')
        ->fill('label', 'Service manager')->fill('private_company', 'Apex Automotive')
        ->select('dialog[open] select[name=priority]', 'high')->fill('notes', 'Call Wednesday')
        ->assertScript('document.querySelector(".workspace dialog").scrollWidth <= window.innerWidth')
        ->press('Add job')->assertSeeIn('[data-stage=saved]', 'Service manager')
        ->assertSee('Added to your private workspace.')
        ->click('[data-stage=saved] [data-editor]')->assertSeeIn('.workspace dialog[open]', 'Edit private card')
        ->assertValue('textarea[name=notes]', 'Call Wednesday')
        ->select('dialog[open] select[name=status]', 'interviewing')->press('Save changes')
        ->assertSeeIn('[data-stage=interviewing]', 'Service manager')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();

    expect(JobApplication::sole()->status)->toBe(ApplicationStatus::Interviewing);
});

test('dragging a saved card updates its personal stage and preserves follow-ups', function () {
    $item = $this->candidate->applications()->create(['label' => 'Collision technician', 'private_company' => 'Summit Motors',
        'priority' => 'high', 'notes' => 'Ask about training', 'follow_up_on' => now()->addDay()->toDateString()]);
    $this->candidate->applications()->create(['label' => 'Parts manager', 'private_company' => 'Lakefront Automotive', 'status' => 'interviewing']);
    visit('/applications/board')->assertSeeIn('[data-stage=saved]', 'Collision technician')
        ->drag('[data-stage=saved] article', '[data-stage=applied] .pipeline-drop')
        ->assertSeeIn('[data-stage=applied]', 'Collision technician')
        ->assertDontSeeIn('[data-stage=saved]', 'Collision technician')
        ->assertSee('Private tracker updated · Applied')->assertNoJavaScriptErrors();

    expect($item->refresh()->status)->toBe(ApplicationStatus::Applied)
        ->and($item->notes)->toBe('Ask about training')->and($item->follow_up_on)->not->toBeNull();
});
