<?php

use App\Models\User;
use Illuminate\Foundation\Http\Events\RequestHandled;

beforeEach(function () {
    // The isolated browser server runs all routes on one loopback host.
    config(['fortify.domain' => '127.0.0.1']);
});

test('a candidate can open and close the mobile installation guide without leaving the dashboard', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $page = visit('/dashboard')->on()->mobile()
        ->assertScript('navigator.serviceWorker.controller?.scriptURL.endsWith("/portal-worker.js")')
        ->click('[data-test="user-menu-button"]')
        ->click('[data-install-open]')
        ->assertSeeIn('#portal-install[open]', 'Install the app')
        ->assertScript('document.querySelector("#portal-install").scrollWidth <= document.querySelector("#portal-install").clientWidth');

    $page->script('document.querySelector("[data-device=ios]").open = true');
    $page->assertSeeIn('[data-device=ios]', 'Add to Home Screen')
        ->click('[data-device=android] summary')
        ->assertSeeIn('#portal-install', 'Install and create shortcut')
        ->click('[data-install-close]')
        ->assertScript('!document.querySelector("#portal-install").open')
        ->assertPathIs('/dashboard')
        ->assertNoJavaScriptErrors();
});

test('employers control native prompts and installation removes the menu action', function () {
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $page = visit('/settings/profile')
        ->click('.em-tabs a[href*="settings/appearance"]')
        ->assertPathIs('/settings/appearance')
        ->assertScript('document.querySelector("[data-install-open]")?.hidden === false');
    $page->script(<<<'JS'
        (() => {
            window.promptCalls = 0;
            window.offerInstall = (outcome) => {
                const event = new Event('beforeinstallprompt', {cancelable: true});
                event.prompt = async () => { window.promptCalls++; };
                event.userChoice = Promise.resolve({outcome});
                window.dispatchEvent(event);
            };
            window.offerInstall('dismissed');
        })()
        JS);
    $page->click('[data-test="user-menu-button"]')->click('[data-install-open]')
        ->assertVisible('[data-install-prompt]')
        ->assertScript('window.promptCalls === 0')
        ->click('[data-install-prompt]')
        ->assertScript('window.promptCalls === 1 && !document.querySelector("#portal-install").open');
    $page->script('window.offerInstall("accepted")');
    $page->click('[data-test="user-menu-button"]')->click('[data-install-open]')->click('[data-install-prompt]')
        ->assertScript('window.promptCalls === 2 && document.querySelector("[data-install-open]").hidden');
    $page->script('window.dispatchEvent(new Event("appinstalled"))');
    $page->assertSeeIn('.portal-toast', 'Car Business Jobs installed.')->assertNoJavaScriptErrors();
});

test('a disconnected member keeps their work and must submit it explicitly after reconnecting', function ($device, $role) {
    $member = User::factory()->create()->assignRole($role);
    $this->actingAs($member);
    $page = visit('/settings/profile')->on()->$device()
        ->assertScript('!!navigator.serviceWorker.controller')
        ->assertScript('document.querySelector("[data-update-notice]").hidden')
        ->fill('input[autocomplete="name"]', 'Unsubmitted change');

    $page->script(<<<'JS'
        Object.defineProperty(navigator, 'onLine', { configurable: true, value: false });
        window.dispatchEvent(new Event('offline'));
        true
        JS);
    $page->assertSeeIn('[data-connection-notice]', 'You’re offline')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->assertScript('document.querySelector("[data-connection-retry]").offsetHeight >= 44')
        ->click('[data-test="update-profile-button"]')
        ->assertSeeIn('.portal-toast', 'Nothing was sent.')
        ->assertValue('input[autocomplete="name"]', 'Unsubmitted change');

    $page->script('delete navigator.onLine; window.dispatchEvent(new Event("online"))');
    $page->assertSeeIn('.portal-toast', 'Your inbox is up to date.')
        ->assertScript('document.querySelector("[data-connection-notice]").hidden')
        ->assertValue('input[autocomplete="name"]', 'Unsubmitted change');
    expect($member->fresh()->name)->not->toBe('Unsubmitted change');
    $page->click('[data-test="update-profile-button"]')->assertSee('Saved.')->assertNoJavaScriptErrors();
    expect($member->fresh()->name)->toBe('Unsubmitted change');
})->with([
    'small phone' => ['iPhoneSE', 'candidate'],
    'Android phone' => ['pixel8', 'employer'],
    'tablet' => ['iPadMini', 'candidate'],
    'desktop' => ['desktop', 'employer'],
]);

test('a failed refresh can be retried without confusing a server interruption with being offline', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $page = visit('/notifications')->assertSeeIn('[data-live-status]', 'Auto-refresh');
    $page->script(<<<'JS'
        const originalFetch = window.fetch;
        window.fetch = (...args) => {
            if (!String(args[0]).includes('/live/')) return originalFetch(...args);
            window.fetch = originalFetch;
            return Promise.resolve(new Response('', {status: 503}));
        };
        window.dispatchEvent(new Event('portal-inbox-sync'));
        true
        JS);
    $page->assertSeeIn('[data-connection-notice]', 'Updates interrupted')
        ->assertSeeIn('[data-live-status]', 'Reconnecting')
        ->click('[data-connection-retry]')
        ->assertSeeIn('[data-live-status]', 'Auto-refresh')
        ->assertSeeIn('.portal-toast', 'Your inbox is up to date.')
        ->assertNoJavaScriptErrors();
});

test('releases wait for consent before replacing an open page', function (bool $activatedElsewhere) {
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $page = visit('/settings/profile')->on()->pixel8()
        ->assertScript('!!navigator.serviceWorker.controller')
        ->fill('input[autocomplete="name"]', 'Draft name');
    // Simulate a deployment on the test server without touching the built assets.
    app('events')->listen(RequestHandled::class, function (RequestHandled $event) {
        if ($event->request->is('portal-worker.js')) {
            $event->response->setContent($event->response->getContent()."\n// Second build");
        }
    });
    $page->script('window.beforeUpdate = true; navigator.serviceWorker.ready.then(reg => reg.update()); true');
    $page->assertSeeIn('[data-update-notice]', 'App update available')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click('[data-update-later]')
        ->assertScript('document.querySelector("[data-update-notice]").hidden');

    if ($activatedElsewhere) {
        // Simulate a second tab approving this release while this tab is editing.
        $page->script(<<<'JS'
            window.oldController = navigator.serviceWorker.controller;
            navigator.serviceWorker.ready.then(reg => reg.waiting.postMessage('activate-update'));
            true
            JS);
        $page->assertScript('window.beforeUpdate && window.oldController !== navigator.serviceWorker.controller');
    }

    $page->assertValue('input[autocomplete="name"]', 'Draft name')
        ->click('[data-test="user-menu-button"]')
        ->click('[data-check-update]')
        ->assertVisible('[data-update-apply]');
    // Click once. Retrying a Playwright action across a document replacement targets the new page.
    $page->script('document.querySelector("[data-update-apply]").click()');
    $page->assertScript('!window.beforeUpdate && !!navigator.serviceWorker.controller && document.querySelector("[data-update-notice]")?.hidden')
        ->assertPathIs('/settings/profile')
        ->click('[data-test="user-menu-button"]')
        ->click('[data-check-update]')
        ->assertSeeIn('.portal-toast', 'Your app is up to date.')
        ->assertNoJavaScriptErrors();
})->with(['this tab' => [false], 'another tab' => [true]]);
