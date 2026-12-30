<?php

use App\Models\FeatureIdea;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\TicketDesk;
use Illuminate\Support\Facades\Notification;

test('guest feedback stays on mobile search results and requires email confirmation', function () {
    Notification::fake();
    visit('/jobs')->on()->mobile()
        ->click('[data-feedback-open]')
        ->assertVisible('#feedback-dialog')
        ->assertScript('document.querySelector("#feedback-dialog").scrollWidth <= window.innerWidth')
        ->click('.feedback-types label:nth-child(2)')
        ->assertSeeIn('#feedback-dialog', 'steps to reproduce')
        ->type('#feedback-dialog input[name=name]', 'Alex')
        ->type('#feedback-dialog input[name=email]', 'alex@example.org')
        ->type('#feedback-dialog input[name=subject]', 'Filter bug')
        ->type('#feedback-dialog textarea', 'The filter resets.')
        ->click('#feedback-dialog button[type=submit]')
        ->assertSeeIn('.portal-toast', 'Check your email')
        ->assertPathIs('/jobs')
        ->assertNoJavaScriptErrors();
    expect(SupportTicket::sole()->feedback_type)->toBe('bug')->and(SupportTicket::sole()->verified_at)->toBeNull();
});

test('signed in members can send feedback from the dashboard and vote on the public board', function () {
    $member = User::factory()->create()->assignRole('candidate');
    $this->actingAs($member);
    $idea = FeatureIdea::forceCreate(['title' => 'Compare jobs', 'summary' => 'Compare pay ranges.', 'published' => true]);
    visit('/dashboard')
        ->click('[data-feedback-open]')
        ->type('#feedback-dialog input[name=subject]', 'Love the new design')
        ->type('#feedback-dialog textarea', 'The profile checklist is helpful.')
        ->click('#feedback-dialog button[type=submit]')
        ->assertSeeIn('.portal-toast', 'My support requests')
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();
    expect(SupportTicket::sole()->user_id)->toBe($member->id);
    visit('/feature-requests')->on()->mobile()
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Suggest a feature')
        ->assertChecked('input[value="idea"]')
        ->click('[data-feedback-close]')
        ->press('Vote')
        ->assertSee('1 vote')
        ->assertSeeIn('.portal-toast', 'Vote recorded')
        ->press('Remove vote')
        ->assertSee('0 votes')
        ->assertNoJavaScriptErrors();
    expect($idea->voters()->count())->toBe(0);
});

test('support staff must confirm a separate summary before publishing it', function () {
    $member = User::factory()->create()->assignRole('employer');
    $ticket = app(TicketDesk::class)->create($member, [
        'feedback_type' => 'idea', 'category' => 'other', 'priority' => 'low',
        'subject' => 'Private suggestion', 'body' => 'Private example',
    ]);
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $page = visit(route('admin.support.show', $ticket, false))
        ->click('New board entry')
        ->type('input[name=title]', 'Custom job labels')
        ->type('textarea[name=summary]', 'Add labels to open jobs.')
        ->select('published', '1')
        ->press('Create and link request')
        ->assertSeeIn('dialog[open]', 'Check the visibility');
    $this->assertDatabaseCount('feature_ideas', 0);
    $page->click('dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Feature request linked')
        ->click('aside a[href*="/support/features"]')
        ->assertSee('Custom job labels')
        ->assertNoJavaScriptErrors();
    expect(FeatureIdea::sole()->published)->toBeTrue();
});
