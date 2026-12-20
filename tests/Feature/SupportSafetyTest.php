<?php

use App\Enums\UserStatus;
use App\Models\Employer;
use App\Models\JobReport;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\TicketDesk;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Notification::fake();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->data = ['subject' => 'Review requested', 'priority' => 'normal', 'body' => 'Please review this.'];
});

test('a verified guest can appeal without restoring a suspended account', function () {
    $this->owner->forceFill(['status' => UserStatus::Suspended])->save();
    $this->get(route('safety'))->assertOk()->assertSee('Appeal a suspension');
    $this->post(route('guest.support.store'), $this->data + [
        'category' => 'appeal', 'email' => $this->owner->email, 'name' => 'Sam',
    ])->assertSessionHas('notice');
    $ticket = SupportTicket::sole();
    expect($ticket->related_user_id)->toBeNull();
    app(TicketDesk::class)->confirmGuest($ticket, 1);
    expect($ticket->refresh()->related_user_id)->toBe($this->owner->id)->and($ticket->user_id)->toBeNull();
    $this->actingAs($this->admin)->get(route('admin.support.index', ['queue' => 'safety']))->assertSee($ticket->number());
    $reply = route('admin.support.reply', $ticket);
    $decision = ['mode' => 'reply', 'body' => 'Reviewed the evidence', 'decision' => 'accepted', 'revision' => 1];
    $agent = User::factory()->create()->givePermissionTo(['admin.access', 'support.manage']);
    $this->actingAs($agent)->post($reply, $decision)->assertSessionHasErrors('decision');
    $this->actingAs($this->admin)->post($reply, $decision)->assertSessionHas('notice');
    $this->get(route('admin.support.show', $ticket))->assertSee('Resolution history')->assertSee('Appeal or dispute accepted');
    expect($ticket->refresh()->status)->toBe('resolved')->and($this->owner->refresh()->status)->toBe(UserStatus::Suspended);
});

test('verification disputes require an owned company with a decision and cannot bypass resolution', function () {
    $company = Employer::factory()->for($this->owner)->create(['status' => 'rejected']);
    $data = $this->data + ['company_id' => $company->id, 'category' => 'dispute'];
    $this->actingAs(User::factory()->create()->assignRole('employer'))->post(route('support.store'), $data)->assertNotFound();
    $this->actingAs($this->owner)->get(route('support.create'))->assertSee($company->name);
    $this->post(route('support.store'), $data)->assertSessionHas('notice');
    $ticket = SupportTicket::sole();
    expect($ticket->related_company_id)->toBe($company->id);
    $this->actingAs($this->admin)->patch(route('admin.support.manage', $ticket), [
        'status' => 'closed', 'assigned_to' => null, 'revision' => 1,
    ] + $data)->assertSessionHasErrors('status');
});

test('fraud cases can be cross referenced with job reports without disclosing internal details', function () {
    $ticket = app(TicketDesk::class)->create($this->owner, ['category' => 'fraud'] + $this->data);
    $report = JobReport::create(['report_key' => str_repeat('a', 64), 'reason' => 'scam', 'details' => 'Sensitive evidence']);
    $this->actingAs($this->admin)->patch(route('admin.support.link', [$ticket, 'report']), ['record' => $report->id, 'revision' => 1])->assertSessionHas('notice');
    $url = route('admin.reports.index', ['report' => $report->id]);
    $this->get($url)->assertSee($ticket->number());
    $this->get(route('admin.support.show', $ticket))->assertSee($url);
    $this->actingAs($this->owner)->get(route('support.show', $ticket))->assertDontSee($url)->assertDontSee('Sensitive evidence');
});
