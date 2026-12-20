<?php

use App\Enums\SupportAction;
use App\Jobs\DeliverNotice;
use App\Models\AdminAuditEvent;
use App\Models\SupportAutomationSetting;
use App\Models\User;
use App\Notifications\GuestTicketLink;
use App\Services\TicketDesk;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo('2026-12-20 12:00:00 UTC');
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->agent = User::factory()->create()->givePermissionTo(['admin.access', 'support.manage']);
    $this->member = User::factory()->create()->assignRole('candidate');
    $this->desk = app(TicketDesk::class);
    $this->data = ['category' => 'account', 'priority' => 'normal', 'subject' => 'Private matter', 'body' => 'Private message'];
    $this->ticket = $this->desk->create($this->member, $this->data);
    $this->rules = SupportAutomationSetting::current();
    $this->runRules = fn () => $this->artisan('support:automate')->assertSuccessful()->run();
    $this->reply = fn () => $this->desk->reply($this->ticket, $this->admin, ['body' => 'Can you clarify?'], true, false);
});

test('administrators preview and update rules with access checks, revision checks and audit history', function () {
    $url = route('admin.support.automation');
    $data = $this->rules->only(SupportAutomationSetting::FIELDS) + ['revision' => 1];
    $this->actingAs($this->agent)->get($url)->assertForbidden();
    $this->put($url, $data)->assertForbidden();
    $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Due now')->assertSee('data-confirm', false);
    $this->put($url, ['auto_close' => 1, 'close_days' => 3] + $data)->assertSessionHasErrors('close_days');
    $this->put($url, ['auto_close' => 1] + $data)->assertSessionHas('notice');
    $this->put($url, $data)->assertSessionHasErrors('revision');
    $this->get(route('admin.audit.show', AdminAuditEvent::sole()))->assertOk()->assertSee($url);
    expect($this->rules->refresh()->auto_close)->toBeTrue();
});

test('reminders run once per waiting period, ignore private notes and cancel stale mail', function () {
    ($this->reply)();
    $this->travel(2)->days();
    $this->desk->reply($this->ticket, $this->admin, ['body' => 'Note'], true, true);
    ($this->runRules)();
    expect($this->ticket->refresh()->reminded_at)->toBeNull();
    $this->travel(1)->day();
    $this->artisan('support:automate --dry-run')->expectsOutputToContain('1 reminders')->assertSuccessful();
    expect($this->ticket->refresh()->reminded_at)->toBeNull();
    ($this->runRules)();
    ($this->runRules)();
    $notice = $this->member->inbox()->get()->where('data.context.support_action', 'ticket-reminder')->sole();
    expect($this->ticket->refresh()->reminded_at)->not->toBeNull()->and($notice->data['message'])->not->toContain('Private');
    $this->desk->reply($this->ticket, $this->member, ['body' => 'More details'], false, false);
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    ($this->reply)();
    $this->travel(18)->days();
    ($this->runRules)();
    expect($this->ticket->refresh()->status)->toBe('waiting');
    $this->assertDatabaseCount('support_tickets', 1);
    expect(AdminAuditEvent::whereAction('ticket-reminder')->count())->toBe(2);
});

test('overdue notices follow the eligible assignee and fall back to the team without duplicates', function () {
    $this->desk->manage($this->ticket, $this->admin, $this->data + ['assigned_to' => $this->agent->id, 'status' => 'in_progress', 'revision' => 1]);
    $this->travel(24)->hours();
    ($this->runRules)();
    ($this->runRules)();
    $alerts = fn ($user) => $user->inbox()->get()->where('data.context.support_action', 'ticket-overdue');
    expect($alerts($this->agent))->toHaveCount(1)->and($alerts($this->admin))->toHaveCount(0);
    $this->assertDatabaseHas('admin_audit_events', ['action' => 'ticket-overdue', 'actor_id' => null]);
    ($this->reply)();
    $notice = $alerts($this->agent)->sole();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->desk->reply($this->ticket, $this->member, ['body' => 'Checking'], false, false);
    $this->agent->revokePermissionTo('support.manage');
    $this->travel(25)->hours();
    ($this->runRules)();
    expect($alerts($this->admin))->toHaveCount(1);
});

test('closures allow a late reminder a full day and never close a staff-owned turn', function () {
    $this->rules->forceFill(['auto_close' => true])->save();
    ($this->reply)();
    $active = $this->desk->create($this->member, $this->data);
    $this->travel(20)->days();
    ($this->runRules)();
    expect($this->ticket->refresh()->status)->toBe('waiting');
    $this->travel(1)->day();
    ($this->runRules)();
    ($this->runRules)();
    expect($this->ticket->refresh()->status)->toBe('closed')->and($this->ticket->revision)->toBe(3)
        ->and($active->refresh()->status)->toBe('open');
    $event = AdminAuditEvent::whereAction('ticket-auto-closed')->sole();
    $this->actingAs($this->admin)->get(route('admin.audit.show', $event))->assertOk()->assertSee('System');
    $this->get(route('admin.audit.index', ['actor' => 'system']))->assertSee('Ticket closed after inactivity');
    $this->actingAs($this->member)->get(route('support.show', $this->ticket))->assertSee('closed automatically');
});

test('guests only receive private links after confirmation and stale reminders are suppressed', function () {
    $guest = $this->desk->create(null, $this->data + ['name' => 'Visitor', 'email' => 'guest@example.invalid']);
    Notification::fake();
    $this->travel(5)->days();
    ($this->runRules)();
    Notification::assertNothingSent();
    $this->desk->confirmGuest($guest, 1);
    $this->desk->reply($guest, $this->admin, $this->data, true, false);
    Notification::fake();
    $this->travel(3)->days();
    ($this->runRules)();
    $notice = null;
    Notification::assertSentOnDemand(GuestTicketLink::class, function ($link, $channels, $recipient) use (&$notice) {
        $notice = $link;
        expect((string) $link->toMail($recipient)->render())->toContain('waiting for your reply')->not->toContain('Private message');

        return $link->action === SupportAction::Reminder && $link->shouldSend($recipient, 'mail');
    });
    $this->desk->reply($guest, null, $this->data, false, false);
    expect($notice->shouldSend($guest, 'mail'))->toBeFalse();
});
