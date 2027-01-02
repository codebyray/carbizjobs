<?php

use App\Enums\NoticeTopic;
use App\Models\User;
use App\Services\NoticeCenter;

test('portal menus keep the page in place during :dataset navigation', function (bool $keyboard) {
    $user = User::factory()->create()->assignRole('admin');
    $this->actingAs($user);
    NoticeCenter::send($user, NoticeTopic::Support, 'Support request updated', 'Your request has a new reply.', 'notifications.index');

    $page = visit('/settings/profile')->assertVisible('[data-test="notification-bell"]');
    // Give the page enough scroll range at any viewport height.
    $page->script('document.querySelector("[data-flux-main]").style.minHeight = "200vh"');
    $page->script('window.scrollTo(0, 400)');
    $page->assertScript('window.scrollY === 400');

    // Flux finishes closing a menu asynchronously. Start each input method on a fresh page.
    foreach (['notification-bell', 'appearance-menu-button', 'user-menu-button'] as $button) {
        $trigger = '[data-test="'.$button.'"]';

        if ($keyboard) {
            $page->keys($trigger, 'ArrowDown')
                ->assertScript('document.querySelector("[data-flux-menu]:popover-open :focus") !== null');
        } else {
            $page->click($trigger)
                ->assertScript('document.querySelector("[data-flux-menu]:popover-open:focus-within") !== null');
        }

        $page->assertScript('window.scrollY === 400')
            ->keys(':focus', 'Escape')
            ->assertScript('!document.querySelector("[data-flux-menu]:popover-open")')
            ->assertScript('window.scrollY === 400');
    }
})->with(['mouse' => [false], 'keyboard' => [true]]);

test('portal menus follow the active appearance with a distinct notification header', function () {
    $user = User::factory()->create()->assignRole('employer');
    $this->actingAs($user);
    NoticeCenter::send($user, NoticeTopic::Support, 'Support request updated', 'Your request has a new reply.', 'notifications.index');

    $page = visit('/settings/profile')->on()->mobile();
    $menuMatchesTheme = <<<'JS'
        (() => {
            const menu = document.querySelector('[data-flux-menu]:popover-open:focus-within');
            if (!menu) return false;

            const panel = getComputedStyle(document.querySelector('.portal-topbar')).backgroundColor;
            const header = menu.querySelector('.portal-menu-header');
            return getComputedStyle(menu).backgroundColor === panel
                && getComputedStyle(header).backgroundColor !== panel
                && menu.scrollWidth <= menu.clientWidth;
        })()
        JS;

    foreach (['light', 'dark'] as $theme) {
        $page->click('[data-test="appearance-menu-button"]')
            ->click('[data-flux-menu-radio][value="'.$theme.'"]')
            ->assertScript('document.documentElement.classList.contains("dark") === '.($theme === 'dark' ? 'true' : 'false'))
            ->click('[data-test="notification-bell"]')
            ->assertSeeIn('[data-live-total]', '1 unread')
            ->assertSeeIn('[data-live-recent]', 'Support request updated')
            ->assertScript($menuMatchesTheme)
            ->keys(':focus', 'Escape')
            ->assertScript('!document.querySelector("[data-flux-menu]:popover-open")')
            ->click('[data-test="user-menu-button"]')
            ->assertVisible('[data-test="logout-button"]')
            ->assertScript($menuMatchesTheme)
            ->keys(':focus', 'Escape')
            ->assertScript('!document.querySelector("[data-flux-menu]:popover-open")');
    }
    $page->assertNoJavaScriptErrors();
});
