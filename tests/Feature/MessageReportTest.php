<?php

use App\Jobs\DeliverNotice;
use App\Models\AdminAuditEvent;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\MessageReport;
use App\Models\PrivateMessage;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->freezeSecond();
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
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->queue = route('admin.message-reports.index');
    $this->history = route('messages.reports.index');
    $this->entry = PrivateMessage::forceCreate(['contact_request_id' => $this->thread->id, 'sender_id' => $this->owner->id,
        'recipient_id' => $this->candidate->id, 'client_id' => Str::uuid(), 'body' => 'Send a processing fee <script>today</script>']);
    $this->urlReport = route('messages.reports.store', [$this->thread, $this->entry]);
    $this->payload = ['reason' => 'scam', 'details' => 'This seems suspicious'];
    $this->submit = function () {
        $this->actingAs($this->candidate)->postJson($this->urlReport, $this->payload)->assertCreated();
        $case = MessageReport::sole();
        $this->inspect = route('admin.message-reports.inspect', $case);
        $this->decide = route('admin.message-reports.resolve', $case);

        return $case;
    };
    $this->review = fn ($decision) => $this->actingAs($this->admin)->patch($this->decide, ['action' => $decision, 'note' => 'Internal reviewer decision']);
});

test('rating pressure can be reported directly from the conversation without a rating', function () {
    $this->entry->forceFill(['body' => 'Change your rating or we will blacklist you.'])->save();
    $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertSee('Hiring feedback is voluntary');
    $this->post($this->urlReport, ['reason' => 'retaliation'] + $this->payload)->assertSessionHasNoErrors();
    expect(MessageReport::sole()->reason)->toBe('retaliation');
    $this->assertDatabaseCount('hiring_feedback_receipts', 0);
});

test('candidate warnings appear on initial and live messages without copying unrelated private data to staff', function () {
    $this->entry->forceFill(['body' => 'Please send a gift card and your bank account number.'])->save();
    $this->actingAs($this->owner)->get($this->url)->assertDontSee('Before you respond');
    $this->actingAs($this->candidate)->get($this->url)->assertSee('Do not pay to apply')->assertSee('Do not share identity documents')
        ->assertSee('Safety tips')->assertSee('Company or recruiter impersonation');
    $this->getJson($this->url.'?after=0')->assertSee('Before you respond')->assertSee('Do not pay to apply');
    expect(MessageReport::count())->toBe(0);
    $this->postJson($this->urlReport, ['reason' => 'sensitive'])->assertCreated();
    expect(MessageReport::sole()->evidence)->toBe($this->entry->body);
});

test('only a paused sender can appeal their own restriction without changing it', function () {
    $data = ['category' => 'messaging_appeal', 'priority' => 'low', 'subject' => 'Restriction review', 'body' => 'Please review this case.'];
    $this->actingAs($this->owner)->post(route('support.store'), $data)->assertForbidden();
    $case = ($this->submit)();
    ($this->review)('pause')->assertSessionHas('notice');
    $this->actingAs($this->owner)->get($this->inbox)->assertSee('Appeal messaging restriction');
    $this->post(route('support.store'), ['related_user_id' => $this->candidate->id] + $data)->assertSessionHas('notice');
    $ticket = SupportTicket::sole();
    expect($ticket->related_user_id)->toBe($this->owner->id)->and($ticket->priority)->toBe('high');
    $this->actingAs($this->admin)->get(route('admin.support.show', $ticket))->assertSee('Review messaging restrictions');
    $this->patch(route('admin.support.link', [$ticket, 'user']), ['revision' => 1, 'record' => $this->candidate->id])->assertForbidden();
    expect($case->refresh()->pausedNow())->toBeTrue();
});

test('only recipients may report a specific received message once and tracked reports do not expose private data', function () {
    $this->postJson($this->urlReport, $this->payload)->assertUnauthorized();
    $this->actingAs($this->owner)->get($this->url)->assertDontSee($this->urlReport);
    $this->postJson($this->urlReport, $this->payload)->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->postJson($this->urlReport, $this->payload)->assertNotFound();
    $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertSee($this->urlReport);
    $this->getJson($this->url.'?after=0')->assertJsonPath('last', $this->entry->id);
    $this->postJson($this->urlReport, ['reason' => 'other'])->assertJsonValidationErrors('details');
    $this->postJson($this->urlReport, ['reason' => 'invented'])->assertJsonValidationErrors('reason');
    $this->postJson($this->urlReport, ['details' => str_repeat('a', 1001)] + $this->payload)->assertJsonValidationErrors('details');
    $this->payload += ['sender_id' => $this->admin->id, 'evidence' => 'fake text', 'reviewed_at' => now()];
    $case = ($this->submit)();
    expect($case->sender_id)->toBe($this->owner->id)->and($case->evidence)->toBe($this->entry->body)
        ->and($case->reviewed_at)->toBeNull()->and($case->toArray())->not->toHaveKey('evidence');
    $this->postJson($this->urlReport, ['reason' => 'spam'])->assertOk();
    $this->assertDatabaseCount('message_reports', 1);
    expect($case->refresh()->reason)->toBe('scam');
    $this->get($this->url)->assertSee('Reported')->assertDontSee($this->urlReport);
    $this->get($this->history)->assertOk()->assertSee('Awaiting review')->assertDontSee('processing fee');
    $this->actingAs($this->owner)->get($this->history)->assertDontSee('Awaiting review');
    $this->get($this->url)->assertDontSee('Reported');
    expect($this->owner->inbox()->count())->toBe(0);
    $raw = DB::table('message_reports')->sole();
    expect($raw->evidence)->not->toContain('processing fee')->and($raw->details)->not->toContain('suspicious');
});

test('an employer can report a reply but both message and conversation must match an active connection', function () {
    $reply = PrivateMessage::forceCreate(['contact_request_id' => $this->thread->id, 'sender_id' => $this->candidate->id, 'recipient_id' => $this->owner->id, 'body' => 'Spam reply', 'client_id' => Str::uuid()]);
    $link = route('messages.reports.store', [$this->thread, $reply]);
    $this->actingAs($this->owner)->get($this->url)->assertSee($link);
    $this->postJson(route('messages.reports.store', [$this->thread->id + 1, $reply]), $this->payload)->assertNotFound();
    $this->postJson($link, $this->payload)->assertCreated();
    $this->thread->forceFill(['status' => 'closed'])->save();
    $this->actingAs($this->candidate)->postJson($this->urlReport, $this->payload)->assertNotFound();
    expect(MessageReport::sole()->sender_id)->toBe($this->candidate->id);
});

test('staff have no general conversation access and only authorized inspection returns the selected evidence', function () {
    $case = ($this->submit)();
    $other = $this->entry->replicate();
    $other->client_id = Str::uuid();
    $other->body = 'Unrelated personal information';
    $other->save();
    $notice = $this->admin->inbox()->sole();
    expect(json_encode($notice->data))->not->toContain('suspicious', 'processing fee');
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'reports.view', 'support.manage', 'users.moderate']);
    $this->actingAs($staff)->get($this->queue)->assertForbidden();
    $this->post($this->inspect)->assertForbidden();
    $this->patch($this->decide, ['action' => 'dismiss', 'note' => 'Review skipped'])->assertForbidden();
    $this->actingAs($this->admin)->get($this->url)->assertForbidden();
    $this->get($this->queue)->assertOk()->assertSee($this->inspect)->assertDontSee('processing fee')->assertDontSee('suspicious')
        ->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($this->queue.'?reason=privacy')->assertDontSee($this->inspect);
    $this->post($this->inspect)->assertOk()->assertSee('processing fee &lt;script&gt;', false)
        ->assertSee('suspicious')->assertDontSee($this->thread->introduction)->assertDontSee('Unrelated personal information')
        ->assertDontSee($this->candidate->email)->assertDontSee($this->candidate->name);
    $event = AdminAuditEvent::where('action', 'message-inspected')->sole();
    expect($event->subject_id)->toBe($case->id)->and($event->actor_id)->toBe($this->admin->id);
    $this->get(route('admin.audit.index', ['area' => 'Messaging']))->assertOk()->assertSee('Reported message viewed')->assertDontSee('processing fee');
});

test('staff conflicts exclude both sides from notifications, review actions and the queue', function () {
    $this->owner->assignRole('admin');
    $this->candidate->assignRole('admin');
    ($this->submit)();
    foreach ([$this->owner, $this->candidate] as $actor) {
        expect($actor->notifications()->count())->toBe(0);
        $this->actingAs($actor)->get($this->queue)->assertOk()->assertDontSee($this->inspect);
        $this->post($this->inspect)->assertNotFound();
        $this->patch($this->decide, ['action' => 'confirm', 'note' => 'Conflicted decision'])->assertNotFound();
    }
});

test('dismissal leaves the conversation open and sends a generic outcome without disclosing review notes', function () {
    $case = ($this->submit)();
    $pending = $this->admin->inbox()->sole();
    $this->actingAs($this->admin)->patch($this->decide, ['action' => 'confirm'])->assertSessionHasErrors('note');
    ($this->review)('dismiss')->assertSessionHas('notice');
    ($this->review)('pause')->assertSessionHasErrors('action');
    expect($case->refresh()->resolution)->toBe('dismissed')->and($this->thread->refresh()->status)->toBe('accepted');
    (new DeliverNotice($pending->id))->handle();
    expect($pending->refresh()->mail_status)->toBe('skipped');
    $this->get($this->queue.'?status=dismissed')->assertSee($this->inspect);
    $this->post($this->inspect)->assertSee('Internal reviewer decision');
    expect(DB::table('message_reports')->value('review_note'))->not->toContain('Internal reviewer decision');
    $this->actingAs($this->candidate)->get($this->history)->assertSee('could not confirm')->assertDontSee('Internal reviewer decision');
    expect(json_encode($this->candidate->inbox()->sole()->data))->not->toContain('Internal reviewer', 'suspicious', 'processing fee');
    expect($this->owner->notifications()->count())->toBe(0);
});

test('delegated reviewers can confirm and close but cannot impose an account sending pause', function () {
    ($this->submit)();
    $reviewer = User::factory()->create()->givePermissionTo(['admin.access', 'messages.moderate']);
    $this->actingAs($reviewer)->post($this->inspect)->assertOk()->assertDontSee('Confirm &amp; pause', false)->assertDontSee($this->owner->name);
    $this->patch($this->decide, ['action' => 'pause', 'note' => 'Pause attempted'])->assertForbidden();
    $this->patch($this->decide, ['action' => 'confirm', 'note' => 'Scam confirmed'])->assertSessionHas('notice');
    expect($this->thread->refresh()->status)->toBe('closed')->and($this->owner->messagingPauseUntil())->toBeNull();
    $this->actingAs($this->owner)->get($this->url)->assertNotFound();
    $this->actingAs($this->candidate)->get($this->history)->assertSee('confirmed a violation');
});

test('a pause stops replies and new employer introductions across companies and can be lifted early or expire', function ($restore) {
    $case = ($this->submit)();
    $another = User::factory()->create()->assignRole('candidate');
    $other = $this->profile->replicate();
    $other->user_id = $another->id;
    $other->handle = 'second-contact';
    $other->save();
    $second = $this->thread->replicate();
    $second->candidate_profile_id = $other->id;
    $second->save();
    $third = $other->replicate();
    $third->user_id = User::factory()->create()->assignRole('candidate')->id;
    $third->handle = 'third-contact';
    $third->save();
    $company = Employer::factory()->active()->for($this->owner)->create();
    $payload = ['employer_id' => $company->id, 'introduction' => 'Would you consider joining us?'];
    $target = route('candidates.contact', $third->handle);
    ($this->review)('pause')->assertSessionHas('notice');
    expect($case->refresh()->pausedNow())->toBeTrue()->and($this->thread->refresh()->status)->toBe('closed');
    $this->get($this->queue.'?status=paused')->assertSee($this->inspect);
    $this->actingAs($this->owner)->get($this->inbox)->assertOk()->assertSee('Sending paused until');
    $url = route('messages.show', $second);
    $this->get($url)->assertOk()->assertDontSee('id="pm-body"', false);
    $this->postJson($url, ['body' => 'Retry message', 'client_id' => Str::uuid()])->assertJsonValidationErrors('body');
    $this->postJson($target, $payload)->assertJsonValidationErrors('candidate');
    $this->postJson(route('employer.contacts.store', $third->handle), $payload)->assertJsonValidationErrors('candidate');
    $alert = $this->owner->inbox()->sole();
    if ($restore) {
        ($this->review)('restore')->assertSessionHas('notice');
        ($this->review)('restore')->assertSessionHasErrors('action');
        $this->assertDatabaseHas('admin_audit_events', ['action' => 'message-restored', 'subject_id' => $case->id]);
    } else {
        $this->travel(8)->days();
    }
    (new DeliverNotice($alert->id))->handle();
    expect($alert->refresh()->mail_status)->toBe('skipped')->and($this->owner->messagingPauseUntil())->toBeNull();
    $this->actingAs($this->owner)->postJson($url, ['body' => 'Retry message', 'client_id' => Str::uuid()])->assertCreated();
    $this->postJson($target, $payload)->assertCreated();
    $this->get($this->url)->assertNotFound();
})->with([true, false]);

test('review survives blocking and encrypted evidence survives deletion of the original message', function () {
    $case = ($this->submit)();
    $this->patch(route('candidate.contacts.respond', $this->thread->id), ['action' => 'block'])->assertSessionHas('notice');
    ($this->review)('confirm')->assertSessionHas('notice');
    expect($this->thread->refresh()->status)->toBe('blocked');
    $this->entry->delete();
    expect($case->refresh()->private_message_id)->toBeNull();
    $this->post($this->inspect)->assertOk()->assertSee('processing fee');
});

test('a report cannot target another thread even when the same recipient can access both', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $thread = $this->thread->replicate();
    $thread->sender_id = $owner->id;
    $thread->employer_id = Employer::factory()->active()->for($owner)->create()->id;
    $thread->save();
    $this->actingAs($this->candidate)->get(route('messages.show', $thread))->assertOk();
    $this->postJson(route('messages.reports.store', [$thread, $this->entry]), $this->payload)->assertNotFound();
    $this->assertDatabaseCount('message_reports', 0);
});

test('report throttling is per recipient and duplicate retries do not send extra alerts', function () {
    ($this->submit)();
    for ($i = 1; $i < 6; $i++) {
        $this->postJson($this->urlReport, $this->payload)->assertOk();
    }
    $this->postJson($this->urlReport, $this->payload)->assertTooManyRequests();
    expect($this->admin->inbox()->count())->toBe(1);
    $this->assertDatabaseCount('message_reports', 1);
});

test('delegated staff cannot restrict administrators or restore a pause without account authority', function () {
    $this->owner->assignRole('admin');
    ($this->submit)();
    $delegate = User::factory()->create()->givePermissionTo(['admin.access', 'messages.moderate', 'users.view', 'users.moderate']);
    $this->actingAs($delegate)->patch($this->decide, ['action' => 'pause', 'note' => 'Not authorized'])->assertForbidden();
    ($this->review)('pause')->assertSessionHas('notice');
    $this->actingAs($delegate)->patch($this->decide, ['action' => 'restore', 'note' => 'Not authorized'])->assertForbidden();
    expect($this->owner->messagingPauseUntil())->not->toBeNull();
});
