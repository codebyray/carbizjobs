<?php

use App\Enums\NoticeTopic;
use App\Events\PortalChanged;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Services\NoticeCenter;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;

test('private socket signals refresh unread counts, conversations and replies without replacing the draft', function () {
    // Exercise the real websocket protocol on loopback with disposable credentials.
    $socket = stream_socket_server('tcp://127.0.0.1:0');
    $port = (int) explode(':', stream_socket_get_name($socket, false))[1];
    fclose($socket);
    $secret = Str::random(32);
    $server = new Process([PHP_BINARY, 'artisan', 'reverb:start', '--host=127.0.0.1', '--port='.$port], base_path(), [
        'APP_ENV' => 'testing', 'APP_URL' => 'http://127.0.0.1', 'PORTAL_DOMAIN' => '(null)',
        'REVERB_HOST' => '127.0.0.1', 'REVERB_APP_ID' => 'test', 'REVERB_APP_KEY' => 'test',
        'REVERB_APP_SECRET' => $secret, 'REVERB_SCHEME' => 'http', 'REVERB_SCALING_ENABLED' => 'false',
        'CACHE_STORE' => 'array', 'DB_CONNECTION' => 'sqlite', 'DB_DATABASE' => ':memory:',
    ]);
    config([
        'broadcasting.default' => 'reverb',
        'broadcasting.connections.reverb' => [
            'driver' => 'reverb', 'app_id' => 'test', 'key' => 'test', 'secret' => $secret,
            'options' => ['host' => '127.0.0.1', 'port' => $port, 'scheme' => 'http', 'useTLS' => false],
        ],
    ]);

    $owner = User::factory()->create()->assignRole('employer');
    $candidate = User::factory()->create()->assignRole('candidate');
    $profile = CandidateProfile::forceCreate([
        'user_id' => $candidate->id, 'display_name' => 'Alex Rivera', 'handle' => 'alex-rivera',
        'visibility' => 'employers', 'accepts_contact' => true,
    ]);
    $thread = ContactRequest::forceCreate([
        'candidate_profile_id' => $profile->id, 'employer_id' => Employer::factory()->active()->for($owner)->create()->id,
        'sender_id' => $owner->id, 'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Meet our service team.',
    ]);
    $send = function ($text) use ($owner, $candidate, $thread) {
        $this->actingAs($owner)->postJson(route('messages.store', $thread), [
            'body' => $text, 'client_id' => (string) Str::uuid(),
        ])->assertCreated();
        $this->actingAs($candidate);
    };

    $server->start();
    try {
        $server->waitUntil(fn ($type, $output) => str_contains($output, 'Starting'));
        $this->actingAs($candidate);
        $page = visit('/messages')->on()->mobile()->assertSeeIn('[data-live-status]', 'Live');
        $send('We have an opening on Friday.');
        $page->assertSeeIn('.pm-preview', 'We have an opening on Friday.')
            ->assertSeeIn('.portal-dock [data-unread-threads]', '1')
            ->assertSeeIn('[data-live-count]', '1')
            ->click('[data-test="notification-bell"]')
            ->assertSeeIn('[data-live-recent]', 'New private message')
            ->click('[data-live-recent] button')
            ->assertSeeIn('[data-live-status]', 'Live')
            ->assertScript('document.querySelectorAll("[data-unread-threads]").length === 0')
            ->fill('#pm-body', 'My unsent reply');
        $send('Does noon work?');
        $page->assertSeeIn('.pm-history', 'Does noon work?')
            ->assertValue('#pm-body', 'My unsent reply')
            ->click('.pm-compose button')
            ->assertSeeIn('.pm-history', 'My unsent reply')
            ->assertScript('document.querySelectorAll("[data-message]").length === 3')
            ->assertNoJavaScriptErrors();

        $server->stop(2);
        // A reply committed while the socket was down must be fetched on subscription.
        PrivateMessage::forceCreate([
            'sender_id' => $owner->id, 'recipient_id' => $candidate->id,
            'contact_request_id' => $thread->id, 'client_id' => Str::uuid(), 'body' => 'Reply during downtime',
        ]);
        $server->start();
        $server->waitUntil(fn ($type, $output) => str_contains($output, 'Starting'));
        $page->assertSeeIn('.pm-history', 'Reply during downtime')->assertSeeIn('[data-live-status]', 'Live');

        $thread->forceFill(['status' => 'closed'])->save();
        PortalChanged::notify($candidate);
        $page->assertSee('This conversation is no longer available.')->assertDontSee('Does noon work?');
    } finally {
        $server->stop(2);
    }
});

test('polling mode refreshes the filtered notification list on return without a page reload', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate);
    $page = visit('/notifications?unread=1')->assertSeeIn('[data-live-status]', 'Auto-refresh')
        ->assertVisible('[data-test="notification-bell"] svg[fill="none"]')
        ->assertVisible('[data-test="announcement-button"] svg[fill="none"]');
    NoticeCenter::send($candidate, NoticeTopic::Matches, 'Matching openings',
        'Open the board to see these jobs.', 'jobs.index');
    $page->script('window.dispatchEvent(new Event("online"))');
    $page->assertSeeIn('[data-live-list]', 'Matching openings')->assertSeeIn('[data-live-count]', '1');
    $page->assertVisible('[data-test="notification-bell"] svg[fill="currentColor"]')
        ->assertVisible('[data-test="announcement-button"] svg[fill="none"]');
    $candidate->inbox()->sole()->markAsRead();
    $page->script('document.dispatchEvent(new Event("visibilitychange"))');
    $page->assertDontSeeIn('[data-live-list]', 'Matching openings')
        ->assertScript('document.querySelector("[data-live-count]").hidden')
        ->assertVisible('[data-test="notification-bell"] svg[fill="none"]')
        ->assertNoJavaScriptErrors();
});
