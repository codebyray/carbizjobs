<?php

use App\Enums\NoticeTopic;
use App\Jobs\DeliverPush;
use App\Models\PushDevice;
use App\Models\User;
use App\Services\AccountSecurity;
use App\Services\NoticeCenter;
use Database\Seeders\RolesAndPermissionsSeeder;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\Psr7\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Minishlink\WebPush\VAPID;
use Minishlink\WebPush\WebPush;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Queue::fake();
    config(['services.push' => VAPID::createVapidKeys() + ['subject' => 'https://board.example']]);
    $this->member = User::factory()->create()->assignRole('candidate');
    $this->store = route('notifications.devices.store');
    $this->payload = [
        'name' => 'Phone', 'topics' => ['matches'],
        'subscription' => [
            'endpoint' => 'https://fcm.googleapis.com/fcm/send/private-token',
            'keys' => ['p256dh' => VAPID::createVapidKeys()['publicKey'], 'auth' => str_repeat('A', 22)],
        ],
    ];
    $this->send = fn () => NoticeCenter::send($this->member, NoticeTopic::Matches,
        'Private search', 'Sensitive information', 'jobs.index', event: 'event-1');
    $this->register = function () {
        $this->actingAs($this->member)->postJson($this->store, $this->payload)->assertOk();

        return PushDevice::sole();
    };
});

test('push is opt in and restricted to verified portal members with inbox access', function () {
    $this->postJson($this->store, $this->payload)->assertUnauthorized();
    foreach (['admin', 'candidate'] as $role) {
        $user = User::factory()->create()->assignRole($role);
        if ($role === 'candidate') {
            $user->forceFill(['email_verified_at' => null])->save();
        }
        $this->actingAs($user)->postJson($this->store, $this->payload)->assertForbidden();
    }
    $this->actingAs($this->member)->get(route('notifications.preferences'))->assertOk()
        ->assertSee('Push notifications')->assertDontSee(config('services.push.privateKey'));
    ($this->send)();
    Queue::assertNothingPushed();
    $this->member->forceFill(['notification_preferences' => ['matches' => ['inbox' => false]]])->save();
    $this->postJson($this->store, $this->payload)->assertJsonValidationErrors('topics.0');
    config(['services.push.privateKey' => null]);
    $this->postJson($this->store, $this->payload)->assertStatus(503);
    expect(PushDevice::count())->toBe(0);
});

test('only supported secure provider URLs and subscription keys are accepted', function () {
    $this->actingAs($this->member);
    foreach (['https://example.com/other', 'https://fcm.googleapis.com.example.com/path',
        'https://fcm.googleapis.com@localhost/path', 'https://fcm.googleapis.com:123/test', 'http://web.push.apple.com/path'] as $endpoint) {
        $payload = $this->payload;
        $payload['subscription']['endpoint'] = $endpoint;
        $this->postJson($this->store, $payload)->assertJsonValidationErrors('subscription.endpoint');
    }
    $this->payload['subscription']['keys']['auth'] = 'short';
    $this->postJson($this->store, $this->payload)->assertJsonValidationErrors('subscription.keys.auth');
    expect(PushDevice::count())->toBe(0);
});

test('device registrations are encrypted, idempotent and private to the owner', function () {
    $device = ($this->register)();
    $this->postJson($this->store, $this->payload)->assertExactJson(['id' => $device->id]);
    expect(PushDevice::count())->toBe(1)
        ->and(DB::table('push_devices')->value('subscription'))->not->toContain('private-token')
        ->and($device->toJson())->not->toContain('private-token')
        ->and($device->subscription)->toBe($this->payload['subscription']);
    $this->get(route('notifications.preferences'))->assertOk()->assertSee('Phone')->assertDontSee('private-token');
    $this->patch(route('notifications.devices.update', $device), ['name' => 'Tablet', 'topics' => ['private_messages']])
        ->assertSessionHasNoErrors();
    expect($device->refresh()->name)->toBe('Tablet')->and($device->topics)->toBe(['private_messages']);
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $this->postJson($this->store, $this->payload)->assertConflict();
    $this->patchJson(route('notifications.devices.update', $device))->assertNotFound();
    $this->deleteJson(route('notifications.devices.destroy', $device))->assertNotFound();
    $this->postJson(route('notifications.devices.test', $device))->assertNotFound();
    $this->get(route('notifications.preferences'))->assertDontSee('Tablet');
    expect($device->refresh()->user_id)->toBe($this->member->id);
});

test('employers can send a test and revoke even if delivery is disabled', function () {
    $this->member = User::factory()->create()->assignRole('employer');
    $this->actingAs($this->member)->postJson($this->store, $this->payload)->assertJsonValidationErrors('topics.0');
    $this->payload['topics'] = ['applicant_activity', 'listings'];
    $device = ($this->register)();
    $this->post(route('notifications.devices.test', $device))->assertRedirect();
    Queue::assertPushed(DeliverPush::class, fn ($job) => $job->deviceId === $device->id && $job->noticeId === null);
    config(['services.push.publicKey' => null]);
    $this->delete(route('notifications.devices.destroy', $device))->assertRedirect();
    expect(PushDevice::count())->toBe(0);
});

test('delivery selects devices by topic, deduplicates and sends only an encrypted generic signal', function () {
    $device = ($this->register)();
    $this->payload['topics'] = ['private_messages'];
    $this->payload['subscription']['endpoint'] = 'https://web.push.apple.com/Qabc';
    $this->postJson($this->store, $this->payload)->assertOk();
    expect(($this->send)())->toBeTrue()->and(($this->send)())->toBeFalse();
    $notice = $this->member->inbox()->sole();
    Queue::assertPushed(DeliverPush::class, 1);
    Queue::assertPushed(DeliverPush::class, fn ($job) => $job->deviceId === $device->id && $job->noticeId === $notice->id);
    $handler = new MockHandler([new Response(201), new Response(410)]);
    app()->instance(WebPush::class, new WebPush(['VAPID' => config('services.push')], client: new Client(['handler' => $handler])));
    (new DeliverPush($device->id, $notice->id))->handle();
    expect($device->refresh()->last_sent_at)->not->toBeNull()
        ->and($handler->getLastRequest()->getHeaderLine('Content-Encoding'))->toBe('aes128gcm')
        ->and((string) $handler->getLastRequest()->getBody())->not->toContain('Private search', 'Sensitive information');
    (new DeliverPush($device->id))->handle();
    expect(PushDevice::find($device->id))->toBeNull()->and(PushDevice::count())->toBe(1);
});

test('queued delivery rechecks consent, ownership, relevance and access before sending', function (string $change) {
    $device = ($this->register)();
    ($this->send)();
    $notice = $this->member->inbox()->sole();
    match ($change) {
        'read' => $notice->markAsRead(),
        'alert removed' => $notice->update(['data' => $notice->data + ['context' => ['alert_id' => 12345]]]),
        'removed' => $device->delete(),
        'muted' => $device->forceFill(['topics' => ['private_messages']])->save(),
        'old' => $this->travel(16)->minutes(),
        'role' => $this->member->removeRole('candidate'),
        'inbox' => $this->member->forceFill(['notification_preferences' => ['matches' => ['inbox' => false]]])->save(),
        'version' => $this->member->increment('moderation_version'),
        'other' => $device->forceFill(['user_id' => User::factory()->create()->assignRole('candidate')->id])->save(),
    };
    $this->mock(WebPush::class)->shouldNotReceive('sendOneNotification');
    (new DeliverPush($device->id, $notice->id))->handle();
})->with(['read', 'alert removed', 'removed', 'muted', 'old', 'role', 'inbox', 'version', 'other']);

test('signing into another account on the same browser detaches the previous registration', function () {
    $device = ($this->register)();
    $other = User::factory()->create()->assignRole('candidate');
    $this->app['auth']->forgetGuards();
    $this->withCookie(PushDevice::COOKIE, $device->id)
        ->post(route('login.store'), ['email' => $other->email, 'password' => 'password'])
        ->assertSessionHas('security_session')->assertCookieExpired(PushDevice::COOKIE);
    expect(PushDevice::count())->toBe(0);
});

test('a rolled back portal event never schedules a push', function () {
    ($this->register)();
    DB::beginTransaction();
    try {
        ($this->send)();
        Queue::assertNothingPushed();
    } finally {
        DB::rollBack();
    }
    Queue::assertNothingPushed();
});

test('temporary push errors retain the device and never expose provider details', function () {
    $device = ($this->register)();
    $handler = new MockHandler([new Response(503, [], 'Secret provider error')]);
    app()->instance(WebPush::class, new WebPush(['VAPID' => config('services.push')], client: new Client(['handler' => $handler])));
    expect(fn () => (new DeliverPush($device->id))->handle())
        ->toThrow(RuntimeException::class, 'Push service rejected delivery (503).');
    expect($device->refresh()->last_sent_at)->toBeNull();
});

test('an explicit sign out disconnects the device attached to that sign in', function () {
    $this->actingAs($this->member)->withSession(['security_session' => 42]);
    ($this->register)();
    AccountSecurity::end($this->member);
    expect(PushDevice::count())->toBe(0);
});
