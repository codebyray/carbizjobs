<?php

use App\Enums\NoticeTopic;
use App\Models\Announcement;
use App\Models\User;
use App\Services\NoticeCenter;

test('administrators preview the audience and message before publication and can unpublish on mobile', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.announcements.index', absolute: false))
        ->click('New announcement')
        ->assertSee('Save unpublished')
        ->select('audience', 'employer')
        ->select('severity', 'urgent')
        ->fill('title', 'Employer tools maintenance')
        ->fill('body', 'Please save your drafts.')
        ->assertSeeIn('.announcement-editor aside', 'Employers only')
        ->assertSeeIn('.announcement-box', 'Please save your drafts.')
        ->assertSeeIn('.announcement-box', 'Urgent')
        ->select('enabled', '1')
        ->press('Save and publish')
        ->assertSeeIn('.announcement-row', 'Live')
        ->assertSee('Employer tools maintenance')
        ->assertNoJavaScriptErrors();

    $post = Announcement::sole();
    visit(route('admin.announcements.edit', $post, absolute: false))->on()->mobile()
        ->assertSeeIn('.announcement-editor aside', 'Employers only')
        ->assertSeeIn('.announcement-box', 'Employer tools maintenance')
        ->assertSeeIn('.announcement-box', 'Please save your drafts.')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click('[aria-label="Choose date and time for starts"]')
        ->assertSeeIn('dialog.iv-picker[open]', 'UTC')
        ->click('dialog.iv-picker[open] [aria-label="Close"]')
        ->select('enabled', '0')
        ->press('Save unpublished')
        ->assertSeeIn('.announcement-row', 'Unpublished')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->assertNoJavaScriptErrors();
    expect($post->fresh()->enabled)->toBeFalse();
    visit(route('admin.announcements.index', absolute: false))
        ->click('.announcement-row form button')
        ->assertSeeIn('#admin-confirm-subject', 'Employer tools maintenance')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('No announcements yet')
        ->assertNoJavaScriptErrors();
    expect(Announcement::count())->toBe(0);
});

test('candidates can open their dashboard announcement on mobile and clear it without losing access', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    Announcement::forceCreate([
        'title' => 'Upcoming maintenance', 'body' => 'Please save your work.',
        'enabled' => true, 'audience' => 'all', 'severity' => 'warning',
    ]);

    visit(route('dashboard', absolute: false))->on()->mobile()
        ->assertSeeIn('.announcement-summary', 'Upcoming maintenance')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click('View announcements')
        ->press('Mark as read')
        ->assertSee('You’re all caught up')
        ->click('.em-empty a')
        ->assertSee('Upcoming maintenance')
        ->assertSee('Mark unread')
        ->assertNoJavaScriptErrors();
});

test('the top bar announcement drawer stays separate from notifications and preserves the current page', function (string $role) {
    $user = User::factory()->create()->assignRole($role);
    $this->actingAs($user);
    NoticeCenter::send($user, NoticeTopic::Support, 'Test request', 'Your request has a reply.', 'notifications.index');
    foreach (['all', 'candidate', 'employer'] as $audience) {
        Announcement::forceCreate([
            'title' => ucfirst($audience).' maintenance', 'body' => 'Save your work before Friday.',
            'enabled' => true, 'audience' => $audience, 'severity' => 'urgent',
        ]);
    }

    $trigger = '[data-test="announcement-button"]';
    $page = visit(route('notifications.index', absolute: false));
    if ($role === 'candidate') {
        $page = $page->on()->mobile();
    }
    $page = $page->assertVisible($trigger)
        ->assertSeeIn($trigger.' [data-announcement-badge]', '2')
        ->assertSeeIn('[data-test="notification-bell"] [data-live-count]', '1')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth');
    $page->assertVisible($trigger.' svg[fill="currentColor"]')
        ->assertVisible('[data-test="notification-bell"] svg[fill="currentColor"]');
    $page->script('document.querySelector("[data-flux-main] .employer").style.minHeight = "200vh"');
    $page->script('window.scrollTo(0, 400)');
    // Hold the first response so the loading and loaded layouts can be compared without a timer.
    $page->script(<<<'JS'
        (() => {
            const panel = document.getElementById('announcement-panel');
            const original = window.fetch;
            window.fetch = (url, options) => {
                if (String(url) !== panel.dataset.url) return original(url, options);
                window.fetch = original;
                window.openingHeader = panel.querySelector('header');
                return new Promise(resolve => {
                    window.releaseAnnouncements = () => resolve(original(url, options));
                });
            };
        })()
        JS);
    $page->assertScript('window.scrollY === 400')
        ->click($trigger)
        ->assertVisible('#announcement-panel[open]')
        ->assertSeeIn('.announcement-progress', 'Loading announcements…')
        ->assertScript('window.openingHeader?.getBoundingClientRect().top === 0 && window.openingHeader.offsetHeight > 0');
    $page->script('window.releaseAnnouncements()');
    $page->assertSeeIn('.announcement-results', ucfirst($role).' maintenance')
        ->assertScript('window.openingHeader === document.querySelector("#announcement-panel header") && window.openingHeader.getBoundingClientRect().top === 0')
        ->assertSeeIn('.announcement-tools', 'Unread (2)')
        ->assertScript('document.querySelector("#announcement-panel").scrollWidth <= innerWidth')
        ->click('.announcement-item:first-child [data-open]')
        ->assertSeeIn('.announcement-message', 'Save your work')
        ->click('.announcement-pane footer [data-mark]')
        ->assertSeeIn('.announcement-pane footer', 'Mark unread')
        ->assertSeeIn($trigger.' [data-announcement-badge]', '1')
        ->click('[data-back]')
        ->assertSeeIn('.announcement-tools', 'Unread (1)')
        ->click('.announcement-tools [data-mark]')
        ->assertSeeIn('.announcement-empty', 'You’re all caught up')
        ->assertScript('document.querySelector("[data-test=announcement-button] [data-announcement-badge]").hidden')
        ->assertVisible($trigger.' svg[fill="none"]')
        ->assertVisible('[data-test="notification-bell"] svg[fill="currentColor"]')
        ->click('.announcement-tools [data-filter="0"]')
        ->assertSeeIn('.announcement-item:first-child > small', 'Read')
        ->keys(':focus', 'Escape')
        ->assertMissing('#announcement-panel[open]')
        ->assertScript('document.activeElement.matches("[data-test=announcement-button]") && window.scrollY === 400')
        ->assertSeeIn('[data-test="notification-bell"] [data-live-count]', '1')
        ->click($trigger)
        ->assertSeeIn('.announcement-item:first-child > small', 'Read')
        ->click('.announcement-close')
        ->assertMissing('#announcement-panel[open]')
        ->assertNoJavaScriptErrors();
    $this->assertDatabaseCount('announcement_reads', 2);
})->with(['candidate', 'employer']);
