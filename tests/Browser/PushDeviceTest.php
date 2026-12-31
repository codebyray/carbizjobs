<?php

use App\Models\PushDevice;
use App\Models\User;
use Minishlink\WebPush\VAPID;

test('a mobile candidate explicitly enables push, edits topics and confirms removal', function () {
    config(['fortify.domain' => '127.0.0.1', 'services.push' => VAPID::createVapidKeys() + ['subject' => 'https://board.example']]);
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $page = visit('/notifications/preferences')->on()->mobile()
        ->assertScript('document.querySelector("[data-push-status]").textContent.startsWith("Push is ")')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');

    $page->script(<<<'JS'
        // The headless browser may block notifications by policy.
        Object.defineProperty(Notification, 'permission', {value: 'default'});
        const panel = document.getElementById('push-devices');
        const fresh = panel.cloneNode(true);
        delete fresh.dataset.ready;
        panel.replaceWith(fresh);
        document.dispatchEvent(new Event('livewire:navigated'));
        window.prompts = 0;
        Notification.requestPermission = async () => ++window.prompts === 1 ? 'denied' : 'granted';
        PushManager.prototype.subscribe = async ({applicationServerKey, userVisibleOnly}) => {
            if (!userVisibleOnly || applicationServerKey.length !== 65) throw new Error();
            return { toJSON: () => ({
                endpoint: 'https://fcm.googleapis.com/fcm/send/browser-test',
                keys: {p256dh: document.querySelector('#push-devices').dataset.key, auth: 'a'.repeat(22)}
            }) };
        };
        true;
        JS);
    $page->assertSeeIn('[data-push-status]', 'Push is off')
        ->click('[data-push-connect] summary')
        ->assertScript('window.prompts === 0')
        ->fill('[data-push-register] input[name="name"]', 'Personal phone')
        ->click('[data-push-register] button')
        ->assertSee('Notification permission was not granted.')
        ->assertScript('window.prompts === 1')
        ->click('[data-push-register] button')
        ->assertSeeIn('.push-device', 'Personal phone')
        ->assertSeeIn('.push-device', 'This browser')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.push-device summary')
        ->fill('.push-device input[name="name"]', 'Home phone')
        ->assertChecked('.push-device input[value="private_messages"]')
        ->click('.push-device input[value="private_messages"]')
        ->click('Save device')
        ->assertSeeIn('.push-device', 'Home phone')
        ->click('.push-device button.danger')
        ->assertVisible('dialog.account-dialog[open]')
        ->click('dialog.account-dialog footer button.primary')
        ->assertSee('Device removed.')
        ->assertNoJavaScriptErrors();
    expect(PushDevice::count())->toBe(0);
});
