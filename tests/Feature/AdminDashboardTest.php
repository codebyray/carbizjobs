<?php

use App\Models\CertificationReview;
use App\Models\SupportTicket;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->freezeSecond();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->request = fn ($subject, $fields = []) => SupportTicket::forceCreate($fields + [
        'reference' => (string) Str::uuid(), 'subject' => $subject, 'category' => 'account',
        'last_activity_at' => now(), 'verified_at' => now(),
    ]);
});

test('the newest five verified tickets link to staff views while counters cover the entire queue', function () {
    ($this->request)('Older active request', ['verified_at' => now()->subDay(), 'response_due_at' => now()->subHour()]);
    ($this->request)('Waiting on member', ['status' => 'waiting']);
    ($this->request)('Closed case', ['status' => 'closed']);
    ($this->request)('Resolved case', ['status' => 'resolved']);
    ($this->request)('New support ticket');
    $latest = ($this->request)('Recent & urgent', [
        'assigned_to' => $this->admin->id, 'status' => 'in_progress',
        'priority' => 'urgent', 'response_due_at' => now()->subMinute(),
    ]);
    ($this->request)('Unconfirmed guest', ['verified_at' => null, 'response_due_at' => now()->subDay()]);

    $counts = ['active' => 3, 'unassigned' => 2, 'mine' => 1, 'overdue' => 2];
    $response = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
        ->assertViewHas('supportCounts', $counts)->assertViewHas('tickets', fn ($tickets) => $tickets->count() === 5)
        ->assertSeeInOrder(['Recent & urgent', 'New support ticket', 'Resolved case', 'Closed case', 'Waiting on member'])
        ->assertSee($latest->number())->assertSee('Overdue · Urgent priority')->assertSee(route('admin.support.show', $latest))
        ->assertDontSee('Older active request')->assertDontSee('Unconfirmed guest');

    foreach ($counts as $queue => $count) {
        $url = route('admin.support.index', ['queue' => $queue]);
        $response->assertSee($url);
        $this->get($url)->assertOk()->assertViewHas('counts', $counts)
            ->assertViewHas('tickets', fn ($tickets) => $tickets->total() === $count);
    }
});

test('staff only get the dashboard data and links for their permissions', function () {
    $ticket = ($this->request)('Confidential ticket subject');
    $staff = User::factory()->create()->givePermissionTo('admin.access');
    $this->actingAs($staff)->get(route('admin.dashboard'))->assertOk()
        ->assertViewMissing('supportCounts')->assertViewMissing('tickets')->assertDontSee($ticket->subject)
        ->assertDontSee(route('admin.support.show', $ticket))->assertDontSee('Review queues');
    $staff->givePermissionTo('support.manage');
    $this->get(route('admin.dashboard'))->assertOk()->assertSee($ticket->subject)
        ->assertViewMissing('growth')->assertViewMissing('companies')->assertViewMissing('recentJobs')
        ->assertDontSee('Review queues')->assertDontSee('Find a user')->assertDontSee('Last 7 days');
});

test('dashboard highlights actionable reviews first and compares real signups with the prior week', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    User::factory()->create(['created_at' => now()->subDays(7)])->assignRole('employer');
    User::factory()->create(['email' => 'sample@carbizjobs.invalid'])->assignRole('candidate');
    $item = $candidate->certifications()->forceCreate(['kind' => 'ase', 'name' => 'A5', 'path' => 'private/credential']);
    $item->reviews()->forceCreate([
        'consented_at' => now(), 'consent_version' => CertificationReview::CONSENT_VERSION,
        'submitted_revision' => 1, 'evidence_digest' => str_repeat('a', 64),
    ]);

    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()
        ->assertSee('No support requests yet')->assertSee(route('admin.analytics', ['days' => 7]))
        ->assertViewHas('queues', fn ($queues) => $queues->first()[2] === 1 && $queues->first()[3] === route('admin.certification-reviews.index'))
        ->assertViewHas('growth', fn ($growth) => $growth['candidates']['total'] === 1 && $growth['employers']['previous'] === 1 && $growth['employers']['total'] === 0)
        ->assertDontSee('private/credential');
});
