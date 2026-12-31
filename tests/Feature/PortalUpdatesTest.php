<?php

use App\Enums\NoticeTopic;
use App\Events\PortalChanged;
use App\Models\User;
use App\Services\NoticeCenter;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Queue::fake();
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => [
            'driver' => 'reverb', 'app_id' => 'test', 'key' => 'portal-test', 'secret' => 'private-credentials',
            'options' => ['host' => 'localhost', 'port' => 8087, 'scheme' => 'https'],
        ],
    ]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->channel = PortalChanged::channel($this->candidate);
    $this->state = route('live.state', $this->channel);
    $this->authUrl = route('live.authorize');
    $this->authData = ['socket_id' => '123.456', 'channel_name' => 'private-'.$this->channel];
    $this->send = fn () => NoticeCenter::send($this->candidate, NoticeTopic::Matches,
        'Search results', 'Confidential update', 'jobs.index', event: 'unique-search');
});

test('socket authorization is scoped to the current verified member and account version', function () {
    $this->postJson($this->authUrl, $this->authData)->assertUnauthorized();
    $this->getJson($this->state)->assertUnauthorized();
    foreach ([$this->candidate, $this->owner] as $member) {
        $this->actingAs($member)->postJson($this->authUrl, [
            'socket_id' => '123.456', 'channel_name' => 'private-'.PortalChanged::channel($member),
        ])->assertOk()->assertJsonStructure(['auth'])->assertDontSee('private-credentials');
    }
    foreach ([$this->owner, User::factory()->unverified()->create()->assignRole('candidate'),
        User::factory()->create()->assignRole(['admin', 'employer'])] as $other) {
        $this->actingAs($other)->postJson($this->authUrl, $this->authData)->assertForbidden();
        $this->getJson($this->state)->assertForbidden();
    }
    $this->actingAs($this->candidate);
    foreach ([$this->channel, 'presence-'.$this->channel, 'private-arbitrary'] as $channel) {
        $this->postJson($this->authUrl, ['channel_name' => $channel] + $this->authData)->assertForbidden();
    }
    $this->postJson($this->authUrl, ['socket_id' => 'invalid'] + $this->authData)->assertUnprocessable();
    $this->candidate->increment('moderation_version');
    $this->postJson($this->authUrl, $this->authData)->assertForbidden();
    $this->getJson($this->state)->assertForbidden();
});

test('a committed inbox update emits just one empty private signal without any notice data', function () {
    DB::beginTransaction();
    try {
        ($this->send)();
        Queue::assertNothingPushed();
    } finally {
        DB::rollBack();
    }
    Queue::assertNothingPushed();
    expect(($this->send)())->toBeTrue()->and(($this->send)())->toBeFalse();
    Queue::assertPushed(BroadcastEvent::class, 1);
    Queue::assertPushed(BroadcastEvent::class, function ($job) {
        expect($job->event->broadcastOn()->name)->toBe('private-'.$this->channel)
            ->and($job->event->broadcastWith())->toBe([])
            ->and($job->event->broadcastAs())->toBe('portal.changed')
            ->and(serialize($job))->not->toContain('Confidential update', 'Search results', $this->candidate->email);

        return true;
    });
});

test('live state honors inbox filters, marks and roles while keeping private views uncached', function () {
    ($this->send)();
    $this->actingAs($this->candidate)->get(route('dashboard'))->assertOk()
        ->assertSee('data-live-portal')->assertSee('portal-test')->assertDontSee('private-credentials');
    $url = $this->state.'?screen=notifications&unread=1';
    $this->getJson($url)->assertHeader('Cache-Control', 'no-store, private')->assertJsonPath('unread', 1)
        ->assertJsonPath('threads', 0)->assertSee('Search results');
    $this->post(route('notifications.read-all'))->assertRedirect();
    $response = $this->getJson($url)->assertJsonPath('unread', 0);
    expect($response->json('list'))->not->toContain('Confidential update')
        ->and($response->json('recent'))->toContain('Search results');
    $this->getJson($this->state.'?screen=unknown')->assertUnprocessable();
    $this->candidate->removeRole('candidate');
    $this->getJson($url)->assertForbidden();
});

test('muted candidate requests still refresh the action center without a notification', function () {
    $this->candidate->forceFill(['notification_preferences' => [
        'application_updates' => ['inbox' => false, 'mail' => false],
    ]])->save();
    NoticeCenter::send($this->candidate, NoticeTopic::ApplicationUpdates, 'Request', 'Private text', 'candidate.submissions.index');
    $this->assertDatabaseCount('notifications', 0);
    Queue::assertPushed(BroadcastEvent::class, fn ($job) => $job->event->broadcastOn()->name === 'private-'.$this->channel
        && $job->event->broadcastWith() === [] && ! str_contains(serialize($job), 'Private text'));
});

test('without reverb portal state still works and no broadcasts are scheduled', function () {
    config(['broadcasting.default' => 'null']);
    ($this->send)();
    $this->actingAs($this->candidate)->get(route('notifications.index'))->assertOk()
        ->assertSee('data-live-portal')->assertDontSee('portal-test');
    $this->postJson($this->authUrl, $this->authData)->assertForbidden();
    $this->getJson($this->state)->assertJsonPath('unread', 1);
    Queue::assertNothingPushed();
});
