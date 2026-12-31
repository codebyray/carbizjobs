<?php

use App\Events\PortalChanged;
use App\Jobs\DeliverNotice;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Notifications\PortalNotice;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Broadcasting\BroadcastEvent;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'sam-hill', 'display_name' => 'Sam Hill', 'headline' => 'Technician',
        'intro' => 'I work on cars.', 'visibility' => 'employers', 'accepts_contact' => true,
    ]);
    $this->thread = ContactRequest::forceCreate([
        'candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id, 'sender_id' => $this->owner->id,
        'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Looking for a mechanic in our new service center.',
    ]);
    $this->inbox = route('messages.index');
    $this->url = route('messages.show', $this->thread);
    $this->read = route('messages.read', $this->thread);
    $this->payload = ['body' => 'Can we meet on Thursday?', 'client_id' => (string) Str::uuid()];
    $this->send = fn ($from, $text) => $this->actingAs($from)->postJson($this->url, ['body' => $text, 'client_id' => (string) Str::uuid()])->assertCreated();
});

test('live updates cover every reply and honor current access independently of grouped alerts', function () {
    config([
        'broadcasting.default' => 'reverb', 'broadcasting.connections.reverb.key' => 'test',
        'broadcasting.connections.reverb.secret' => 'private', 'broadcasting.connections.reverb.app_id' => 'test',
        'broadcasting.connections.reverb.options.host' => 'localhost',
    ]);
    Queue::fake();
    $this->candidate->forceFill(['notification_preferences' => ['private_messages' => ['inbox' => false, 'mail' => false]]])->save();
    ($this->send)($this->owner, 'First response');
    ($this->send)($this->owner, 'Second response');
    Queue::assertPushed(BroadcastEvent::class, 4);
    $url = route('live.state', PortalChanged::channel($this->candidate)).'?screen=messages&folder=unread';
    $this->actingAs($this->candidate)->getJson($url)->assertOk()->assertJsonPath('unread', 0)
        ->assertJsonPath('threads', 1)->assertSee('Second response');
    $this->getJson($this->url.'?after=0', ['X-Portal-Channel' => PortalChanged::channel($this->owner)])->assertForbidden();
    $this->thread->forceFill(['status' => 'blocked'])->save();
    $this->getJson($url)->assertJsonPath('threads', 0)->assertDontSee('Second response');
    $this->getJson($this->url.'?after=0')->assertNotFound();
});

test('only accepted participants can open an introduction and exchange encrypted messages', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->get(route('employer.contacts.index'))->assertSee($this->url);
    $this->get($this->inbox)->assertOk()->assertSee('Sam Hill')->assertSee('Send the first message');
    $this->get($this->url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertSee($this->thread->introduction)->assertDontSee($this->candidate->email)->assertHeader('Referrer-Policy', 'no-referrer');
    $this->postJson($this->url, $this->payload + ['recipient_id' => $this->owner->id, 'sender_id' => $this->candidate->id])->assertCreated();
    $message = PrivateMessage::sole();
    expect($message->recipient_id)->toBe($this->candidate->id)
        ->and($message->sender_id)->toBe($this->owner->id)
        ->and(DB::table('private_messages')->value('body'))->not->toContain('Thursday')
        ->and($message->toArray())->not->toHaveKey('body');
    $this->actingAs($this->candidate)->get(route('candidate.contacts.index'))->assertSee($this->url);
    $this->get($this->inbox.'?folder=unread')->assertOk()->assertSee('Summit Motors')->assertSee('Thursday');
    $this->get($this->url)->assertOk()->assertSee('Thursday')->assertSee('Block employer')->assertDontSee($this->owner->email);
    ($this->send)($this->candidate, 'I can meet at <script>noon</script>.');
    $this->actingAs($this->owner)->getJson($this->url.'?after='.$message->id)->assertOk()
        ->assertJsonPath('last', PrivateMessage::max('id'))->assertDontSee('Thursday');
    $this->get($this->url)->assertSee('&lt;script&gt;noon', false)->assertDontSee('<script>noon', false)->assertDontSee('Block employer');
    $this->get($this->inbox)->assertSee('noon');
});

test('no other employer candidate or administrator can see, send, acknowledge or change a conversation', function () {
    ($this->send)($this->owner, 'Confidential interview');
    foreach (['candidate', 'employer', 'admin'] as $role) {
        $stranger = User::factory()->create()->assignRole($role);
        $status = $role === 'admin' ? 403 : 404;
        $this->actingAs($stranger)->get($this->inbox)->assertDontSee('Confidential interview');
        $this->get($this->url)->assertStatus($status);
        $this->getJson($this->url.'?after=0')->assertStatus($status);
        $this->postJson($this->url, $this->payload)->assertStatus($status);
        $this->postJson($this->read, ['through' => PrivateMessage::sole()->id])->assertStatus($status);
        $this->patchJson($this->url, ['action' => 'end'])->assertStatus($status);
    }
    expect(PrivateMessage::sole()->read_at)->toBeNull();
    expect($this->thread->refresh()->status)->toBe('accepted');
});

test('non accepted contacts never open a thread', function ($status) {
    $this->thread->forceFill(['status' => $status])->save();
    foreach ([$this->owner, $this->candidate] as $viewer) {
        $this->actingAs($viewer)->get($this->url)->assertNotFound();
        $this->get($this->inbox)->assertDontSee($this->url);
        $this->postJson($this->url, $this->payload)->assertNotFound();
    }
})->with(['pending', 'blocked', 'closed', 'declined']);

test('message alerts group unread replies, withhold content and skip queued delivery after reading', function () {
    ($this->send)($this->candidate, 'A private reply');
    $first = PrivateMessage::sole();
    ($this->send)($this->candidate, 'Second reply');
    $last = PrivateMessage::max('id');
    $alert = $this->owner->inbox()->sole();
    expect(json_encode($alert->data))->not->toContain('private reply')
        ->and(route($alert->data['route'], $alert->data['parameters']))->toBe($this->url);
    $this->actingAs($this->owner)->postJson($this->read, ['through' => $first->id])->assertOk();
    expect(PrivateMessage::unreadBy($this->owner)->count())->toBe(1);
    $this->postJson($this->read, ['through' => $last])->assertOk();
    $this->get($this->inbox.'?folder=unread')->assertDontSee('Second reply');
    (new DeliverNotice($alert->id))->handle();
    expect($alert->refresh()->mail_status)->toBe('skipped')->and($alert->read_at)->not->toBeNull();
    ($this->send)($this->candidate, 'Another question');
    $notice = $this->owner->inbox()->whereNull('read_at')->sole();
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->owner, PortalNotice::class);
    $this->candidate->forceFill(['notification_preferences' => ['private_messages' => ['inbox' => false, 'mail' => false]]])->save();
    ($this->send)($this->owner, 'Thanks');
    expect($this->candidate->notifications()->count())->toBe(0);
});

test('archiving is personal and new replies restore a conversation', function () {
    $this->actingAs($this->candidate)->patch($this->url, ['action' => 'archive'])->assertSessionHas('notice');
    $this->get($this->inbox)->assertDontSee('Summit Motors');
    $this->get($this->inbox.'?folder=archived')->assertSee('Summit Motors');
    $this->get($this->url)->assertSee('Move to inbox');
    $this->patch($this->url, ['action' => 'restore'])->assertSessionHas('notice');
    $this->get($this->inbox)->assertSee('Summit Motors');
    $this->patch($this->url, ['action' => 'archive']);
    $this->actingAs($this->owner)->get($this->inbox)->assertSee('Sam Hill');
    ($this->send)($this->owner, 'Can we arrange an interview?');
    $this->actingAs($this->candidate)->get($this->inbox)->assertSee('arrange an interview');
    $this->patch($this->url, ['action' => 'end'])->assertSessionHas('notice');
    $this->get($this->url)->assertNotFound();
    $this->actingAs($this->owner)->postJson($this->url, $this->payload)->assertNotFound();
    expect($this->thread->refresh()->status)->toBe('closed');
});

test('blocking immediately revokes both sides and silences outstanding mail even after unblocking', function () {
    ($this->send)($this->candidate, 'Interview times');
    $alert = $this->owner->inbox()->sole();
    $this->patch(route('candidate.contacts.respond', $this->thread->id), ['action' => 'block'])->assertSessionHas('notice');
    $this->getJson($this->url.'?after=0')->assertNotFound();
    $this->actingAs($this->owner)->postJson($this->url, $this->payload)->assertNotFound();
    $this->get($this->inbox)->assertDontSee('Interview times');
    (new DeliverNotice($alert->id))->handle();
    expect($alert->refresh()->mail_status)->toBe('skipped');
    $this->actingAs($this->candidate)->patch(route('candidate.contacts.respond', $this->thread->id), ['action' => 'unblock'])->assertSessionHas('notice');
    $this->get($this->url)->assertNotFound();
});

test('private profiles, lost approval, changed owners and disabled accounts pause messaging', function () {
    $this->profile->forceFill(['accepts_contact' => false])->save();
    ($this->send)($this->owner, 'Existing connection');
    foreach ([
        [$this->profile, 'visibility', 'private'],
        [$this->company, 'status', 'suspended'],
        [$this->company, 'user_id', User::factory()->create()->id],
        [$this->candidate, 'status', 'suspended'],
        [$this->owner, 'email_verified_at', null],
    ] as [$model,$column,$value]) {
        $old = $model->$column;
        $model->forceFill([$column => $value])->save();
        $viewer = $model === $this->owner ? $this->candidate : $this->owner;
        $this->actingAs($viewer)->get($this->inbox)->assertDontSee('Existing connection');
        $this->get($this->url)->assertNotFound();
        $this->postJson($this->url, $this->payload)->assertNotFound();
        $model->forceFill([$column => $old])->save();
    }
    $this->owner->removeRole('employer');
    $this->actingAs($this->candidate)->get($this->url)->assertNotFound();
});

test('message formatting, retries and send throttling are enforced', function () {
    $this->actingAs($this->owner);
    foreach (['   ', str_repeat('a', 3001), "\u{200B}"] as $bad) {
        $this->postJson($this->url, ['body' => $bad] + $this->payload)->assertJsonValidationErrors('body');
    }
    $this->postJson($this->url, $this->payload)->assertCreated();
    $this->postJson($this->url, $this->payload)->assertCreated();
    $this->postJson($this->url, ['body' => 'Different text'] + $this->payload)->assertJsonValidationErrors('body');
    for ($i = 6; $i < config('recruiting.messages_per_minute'); $i++) {
        $this->postJson($this->url, $this->payload)->assertCreated();
    }
    $this->postJson($this->url, $this->payload)->assertTooManyRequests();
    $this->assertDatabaseCount('private_messages', 1);
});

test('pagination, incremental updates and read acknowledgements stay in the selected conversation', function () {
    foreach (range(1, 32) as $i) {
        PrivateMessage::forceCreate(['sender_id' => $this->owner->id, 'recipient_id' => $this->candidate->id,
            'contact_request_id' => $this->thread->id, 'client_id' => Str::uuid(), 'body' => "Reply number [$i]"]);
    }
    $other = $this->thread->replicate();
    $other->sender_id = User::factory()->create()->assignRole('employer')->id;
    $other->employer_id = Employer::factory()->active()->create(['user_id' => $other->sender_id])->id;
    $other->save();
    $elsewhere = PrivateMessage::forceCreate(['sender_id' => $other->sender_id, 'recipient_id' => $this->candidate->id,
        'contact_request_id' => $other->id, 'client_id' => Str::uuid(), 'body' => 'Separate thread']);
    $batch = $this->actingAs($this->candidate)->getJson($this->url.'?after=0')->assertOk()
        ->assertJsonPath('more', true)->assertDontSee('Separate thread');
    $this->getJson($this->url.'?after='.$batch->json('last'))->assertJsonPath('more', false)->assertSee('Reply number [32]');
    $page = $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertDontSee('Reply number [1]')
        ->assertSeeInOrder(['Reply number [3]', 'Reply number [32]'])->assertDontSee('Separate thread')->viewData('page');
    $this->get($page->nextPageUrl())->assertOk()->assertSeeInOrder(['Reply number [1]', 'Reply number [2]'])->assertDontSee('Reply number [3]');
    $this->getJson($this->url.'?after='.$this->thread->messages()->max('id'))->assertJsonPath('html', '');
    $this->postJson($this->read, ['through' => $elsewhere->id])->assertNotFound();
    $this->postJson($this->read, ['through' => $this->thread->messages()->max('id')])->assertOk();
    expect(PrivateMessage::unreadBy($this->candidate)->sole()->id)->toBe($elsewhere->id);
    $this->get($this->inbox.'?folder=unread')->assertSee('Separate thread')->assertDontSee('Reply number');
});

test('deleting a participant retires the conversation for the other participant', function () {
    ($this->send)($this->owner, 'A private reply');
    $this->candidate->delete();

    $this->assertDatabaseMissing('private_messages', ['contact_request_id' => $this->thread->id]);
    $this->actingAs($this->owner)->get($this->url)->assertNotFound();
    $this->get($this->inbox)->assertOk()->assertDontSee('A private reply');
});
