<?php

use App\Enums\NoticeTopic;
use App\Jobs\DeliverNotice;
use App\Models\AdminAuditEvent;
use App\Models\SupportTicket;
use App\Models\User;
use App\Notifications\GuestTicketLink;
use App\Notifications\PortalNotice;
use App\Services\TicketDesk;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    Storage::fake('local');
    $this->staff = User::factory()->create()->assignRole('admin');
    $this->member = User::factory()->create()->assignRole('candidate');
    $this->other = User::factory()->create()->assignRole('employer');
    $this->data = ['subject' => 'Missing alert', 'category' => 'search', 'priority' => 'normal', 'body' => 'A private question about my alert'];
    $this->guestData = $this->data + ['name' => 'Visitor One', 'email' => 'visitor@example.invalid'];
    $this->ticket = fn () => app(TicketDesk::class)->create($this->member, $this->data);
    $this->settings = ['assigned_to' => $this->staff->id, 'priority' => 'high', 'category' => 'search', 'status' => 'in_progress', 'revision' => 1];
    $this->guestLink = function () {
        $url = null;
        Notification::assertSentOnDemand(GuestTicketLink::class, function ($notification, $channels, $recipient) use (&$url) {
            $mail = $notification->toMail($recipient);
            $url = $mail->actionUrl;
            expect((string) $mail->render())->toContain('SUP-')->not->toContain($this->data['body']);

            return $recipient->routes['mail'] === $this->guestData['email'];
        });

        return $url;
    };
});

test('members can submit, view and follow their requests and the team receives actionable notices', function () {
    $this->get(route('support.index'))->assertRedirect(route('login'));
    $this->actingAs($this->member)->get(route('help.index'))->assertSee(route('support.create'));
    $this->get(route('support.index'))->assertOk()->assertSee('No support requests yet');
    $this->get(route('support.create'))->assertOk()->assertSee('Attach files')
        ->assertSee('What to include')->assertSee('Priority guide')->assertDontSee('value="urgent"', false);
    $this->post(route('support.store'), $this->data + ['user_id' => $this->other->id, 'assigned_to' => $this->staff->id])
        ->assertSessionHas('notice');
    $ticket = SupportTicket::sole();
    expect($ticket->user_id)->toBe($this->member->id)->and($ticket->assigned_to)->toBeNull()
        ->and($ticket->response_due_at->equalTo($ticket->created_at->addDay()))->toBeTrue();
    $this->get(route('support.show', $ticket))->assertOk()->assertSee('portal-toast')->assertSee($this->data['body'])
        ->assertDontSee('Internal note')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get(route('support.index', ['q' => $ticket->number()]))->assertOk()->assertSee($ticket->subject);
    $this->get(route('support.index', ['status' => 'resolved']))->assertDontSee($ticket->subject);
    $this->assertDatabaseMissing('support_messages', ['body' => $this->data['body']]);
    $notice = $this->staff->inbox()->sole();
    expect($notice->topic)->toBe(NoticeTopic::SupportQueue->value)->and($notice->mail_status)->toBe('pending');
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->staff, PortalNotice::class, fn ($mail) => $mail->toMail($this->staff)->actionUrl === route('admin.support.show', $ticket));
    $this->actingAs($this->staff)->get(route('admin.support.index'))->assertOk()->assertSee($ticket->subject);
    $this->get(route('admin.support.show', $ticket))->assertOk()->assertSee('Internal note')->assertSee('Save details')->assertSee('data-confirm', false);
    $this->actingAs($this->other)->get(route('support.index'))->assertDontSee($ticket->subject);
    $this->get(route('support.show', $ticket))->assertNotFound();
    $this->post(route('support.reply', $ticket), ['body' => 'Cross-account'])->assertNotFound();
    $this->post(route('support.store'), $this->data)->assertSessionHas('notice');
    expect(SupportTicket::where('user_id', $this->other->id)->count())->toBe(1);
});

test('staff notes and their files stay private and cannot be forged by requesters', function () {
    $ticket = ($this->ticket)();
    $this->actingAs($this->member)->post(route('support.reply', $ticket), ['mode' => 'note', 'body' => 'Forged'])->assertSessionHasErrors('mode');
    $this->actingAs($this->staff)->post(route('admin.support.reply', $ticket), [
        'mode' => 'note', 'body' => 'Staff eyes only', 'attachments' => [UploadedFile::fake()->image('private.png')],
    ])->assertSessionHas('notice');
    $entry = $ticket->messages()->where('internal', true)->sole();
    $args = [$ticket, $entry->id, 0];
    Storage::disk('local')->assertExists($entry->attachments[0]['path']);
    $this->get(route('admin.support.show', $ticket))->assertOk()->assertSee('Staff eyes only')->assertSee('private.png');
    $this->get(route('admin.support.file', $args))->assertDownload('private.png');
    $this->get(route('admin.support.file', $args).'?preview=1')->assertOk()->assertHeader('Content-Type', 'image/png');
    $event = AdminAuditEvent::sole();
    $this->get(route('admin.audit.show', $event))->assertOk()->assertSee(route('admin.support.show', $ticket))->assertDontSee('Staff eyes only');
    expect($this->member->inbox()->count())->toBe(1)->and($ticket->fresh()->status)->toBe('open')
        ->and($ticket->fresh()->first_response_at)->toBeNull()->and($ticket->fresh()->response_due_at->equalTo($ticket->response_due_at))->toBeTrue();
    $this->actingAs($this->member)->get(route('support.show', $ticket))->assertDontSee('Staff eyes only')->assertDontSee('private.png');
    $this->get(route('support.file', $args))->assertNotFound();
    $this->get(route('admin.support.file', $args))->assertForbidden();
    $this->get(route('guest.support.file', $args))->assertNotFound();
    Notification::assertNothingSent();
});

test('guest access needs confirmation, the link is one time and signed, and grants expire', function () {
    $this->get(route('help.index'))->assertSee(route('guest.support.create'));
    $this->get(route('guest.support.create'))->assertOk()->assertSee('Email confirmation link')
        ->assertSee('What to include')->assertSee('Priority guide')->assertSee('Browse help articles');
    $this->post(route('guest.support.store'), $this->guestData + ['attachments' => [UploadedFile::fake()->image('guest.png')]])->assertSessionHas('notice');
    $ticket = SupportTicket::sole();
    $show = route('guest.support.show', $ticket);
    $file = route('guest.support.file', [$ticket, $ticket->messages()->sole()->id, 0]);
    $this->get($show)->assertSee('Check your email')->assertDontSee($ticket->subject);
    $this->get($file)->assertNotFound();
    $this->post(route('guest.support.reply', $ticket), ['body' => 'Unverified'])->assertNotFound();
    expect($this->staff->inbox()->count())->toBe(0)->and($ticket->verified_at)->toBeNull();
    $url = ($this->guestLink)();
    $this->get($url)->assertOk()->assertSee('Confirm and send')->assertDontSee($ticket->subject);
    $this->post($url.'&extra=bad')->assertForbidden();
    $this->post($url)->assertRedirect($show);
    $this->get($show)->assertOk()->assertSee($this->data['body'])->assertSee('id="ticket-preview"', false)
        ->assertSee('data-preview="'.$file.'?preview=1"', false);
    $this->get($file)->assertDownload('guest.png')->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Referrer-Policy', 'no-referrer')->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->post(route('guest.support.reply', $ticket), ['body' => 'More context'])->assertSessionHas('notice');
    expect($this->staff->inbox()->count())->toBe(2);
    $this->travel(121)->minutes();
    $this->get($show)->assertDontSee($ticket->subject);
    $this->get($file)->assertNotFound();
    $this->post($url)->assertForbidden();
    $this->travelBack();
    $this->flushSession();
    $this->post($url, ['version' => 2])->assertRedirect($show);
    $this->get($show)->assertDontSee($ticket->subject);
    Notification::fake();
    $this->post(route('guest.support.resend', $ticket), ['email' => 'wrong@example.org'])->assertRedirect($show);
    Notification::assertNothingSent();
    $this->post(route('guest.support.resend', $ticket), ['email' => $this->guestData['email']])->assertRedirect($show);
    $this->post(($this->guestLink)())->assertRedirect($show);
    $this->get($show)->assertSee($ticket->subject);
});

test('unconfirmed guest submissions and files expire without entering the queue', function () {
    $this->post(route('guest.support.store'), $this->guestData + ['attachments' => [UploadedFile::fake()->image('old.png')]]);
    $ticket = SupportTicket::sole();
    $path = $ticket->messages()->sole()->attachments[0]['path'];
    $this->actingAs($this->staff)->get(route('admin.support.index'))->assertDontSee($ticket->subject);
    $this->get(route('admin.support.show', $ticket))->assertNotFound();
    $this->travel(25)->hours();
    SupportTicket::purgeUnverified();
    Storage::disk('local')->assertMissing($path);
    $this->assertDatabaseCount('support_messages', 0);
    $this->assertDatabaseCount('support_tickets', 0);
});

test('replies and staff changes update deadlines, routing and status without exposing private messages in notifications', function () {
    $ticket = ($this->ticket)();
    $admin = route('admin.support.manage', $ticket);
    $this->travel(13)->hours();
    $this->actingAs($this->staff)->patch($admin, ['assigned_to' => $this->other->id] + $this->settings)->assertSessionHasErrors('assigned_to');
    $this->patch($admin, $this->settings)->assertSessionHas('notice');
    $this->patch($admin, $this->settings)->assertSessionHasErrors('revision');
    $this->get(route('admin.support.index', ['queue' => 'mine']))->assertSee($ticket->subject);
    $this->get(route('admin.support.index', ['queue' => 'unassigned']))->assertDontSee($ticket->subject);
    $this->get(route('admin.support.index', ['queue' => 'overdue']))->assertSee($ticket->subject);
    $this->post(route('admin.support.reply', $ticket), ['mode' => 'reply', 'body' => 'Please confirm your settings'])->assertSessionHas('notice');
    expect($ticket->refresh()->status)->toBe('waiting')->and($ticket->first_response_at)->not->toBeNull()
        ->and($ticket->response_due_at)->toBeNull()->and($this->member->inbox()->count())->toBe(3);
    $this->assertStringNotContainsString('Please confirm your settings', json_encode($this->member->inbox()->get()));
    $this->patch($admin, ['revision' => $ticket->revision, 'status' => 'resolved'] + $this->settings)->assertSessionHas('notice');
    $this->actingAs($this->member)->post(route('support.reply', $ticket), ['body' => 'Still happening'])->assertSessionHas('notice');
    expect($ticket->refresh()->status)->toBe('open')->and($ticket->resolved_at)->toBeNull()
        ->and($ticket->response_due_at->equalTo(now()->addHours(12)->startOfSecond()))->toBeTrue();
    $this->actingAs($this->staff)->patch($admin, ['revision' => $ticket->revision, 'status' => 'closed'] + $this->settings)->assertSessionHas('notice');
    $this->actingAs($this->member)->post(route('support.reply', $ticket), ['body' => 'Closed'])->assertSessionHasErrors('body');
    $this->get(route('support.show', $ticket))->assertSee('Request closed')->assertDontSee('Send reply');
});

test('attachments are restricted by type, count, size, ticket and requester', function () {
    $this->actingAs($this->member);
    foreach ([[UploadedFile::fake()->create('a.exe', 1, 'application/octet-stream')], [UploadedFile::fake()->create('large.pdf', 20481, 'application/pdf')], array_fill(0, 6, UploadedFile::fake()->image('a.png'))] as $files) {
        $this->post(route('support.store'), ['attachments' => $files] + $this->data)->assertSessionHasErrors();
    }
    $this->assertDatabaseCount('support_tickets', 0);
    $this->post(route('support.store'), ['attachments' => [UploadedFile::fake()->image('proof.jpg')]] + $this->data)->assertSessionHas('notice');
    $ticket = SupportTicket::sole();
    $entry = $ticket->messages()->sole();
    $url = route('support.file', [$ticket, $entry->id, 0]);
    $this->get($url)->assertDownload('proof.jpg');
    $this->get(route('support.file', [($this->ticket)(), $entry->id, 0]))->assertNotFound();
    $this->actingAs($this->other)->get($url)->assertNotFound();
});

test('only verified support staff can work the queue and revoked access stops pending mail', function () {
    $ticket = ($this->ticket)();
    $viewer = User::factory()->create()->givePermissionTo(['admin.access', 'help.manage']);
    $this->actingAs($viewer)->get(route('admin.support.index'))->assertForbidden();
    $this->post(route('admin.support.reply', $ticket), ['body' => 'bad', 'mode' => 'note'])->assertForbidden();
    $this->patch(route('admin.support.manage', $ticket), $this->settings)->assertForbidden();
    $viewer->givePermissionTo('support.manage');
    $this->actingAs($viewer->fresh())->get(route('admin.support.index'))->assertOk()->assertSee($ticket->subject);
    $notice = $this->staff->inbox()->sole();
    $this->staff->removeRole('admin');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped');
    Notification::assertNothingSent();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get(route('admin.support.index'))->assertRedirect(route('verification.notice'));
});

test('guest updates link to the public conversation and keep staff notes and attachments private', function () {
    $this->post(route('guest.support.store'), $this->guestData);
    $ticket = SupportTicket::sole();
    $page = $this->get(($this->guestLink)())->assertOk();
    preg_match('/<form method="POST" action="([^"]+)"/', $page->getContent(), $form);
    $this->post(html_entity_decode($form[1]))->assertRedirect(route('guest.support.show', $ticket));
    Notification::fake();
    $reply = route('admin.support.reply', $ticket);
    $this->actingAs($this->staff)->post($reply, [
        'mode' => 'note', 'body' => 'Internal discussion', 'attachments' => [UploadedFile::fake()->image('staff.png')],
    ])->assertSessionHas('notice');
    Notification::assertNothingSent();
    $note = $ticket->messages()->where('internal', true)->sole();
    $this->post($reply, [
        'mode' => 'reply', 'body' => 'Here is your answer', 'attachments' => [UploadedFile::fake()->image('answer.png')],
    ])->assertSessionHas('notice');
    $this->flushSession();
    $this->get(route('guest.support.show', $ticket))->assertDontSee('Here is your answer');
    $this->post(($this->guestLink)())->assertRedirect(route('guest.support.show', $ticket));
    $this->get(route('guest.support.show', $ticket))->assertSee('Here is your answer')->assertSee('answer.png')
        ->assertDontSee('Internal discussion')->assertDontSee('staff.png');
    $this->get(route('guest.support.file', [$ticket, $note->id, 0]).'?preview=1')->assertNotFound();
    $this->get(route('support.show', $ticket))->assertNotFound();
});

test('an account ticket stays staff-only after deletion even if another user registers the same email', function () {
    $this->actingAs($this->member)->post(route('support.store'), $this->data + [
        'attachments' => [UploadedFile::fake()->image('private.png')],
    ])->assertSessionHas('notice');
    $ticket = SupportTicket::sole();
    $params = [$ticket, $ticket->messages()->sole()->id, 0];
    auth()->logout();
    $this->member->delete();

    expect($ticket->refresh()->user_id)->toBeNull()->and($ticket->guest())->toBeFalse();
    $this->get(route('guest.support.file', $params))->assertNotFound();
    $replacement = User::factory()->create(['email' => $this->member->email])->assignRole('candidate');
    $this->actingAs($replacement)->get(route('support.file', $params))->assertNotFound();
    $this->actingAs($this->staff)->get(route('admin.support.file', $params))->assertDownload('private.png');
});
