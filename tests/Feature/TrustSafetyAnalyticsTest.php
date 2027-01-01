<?php

use App\Models\AdminAuditEvent;
use App\Models\CandidateProfile;
use App\Models\ContentDispute;
use App\Models\JobReport;
use App\Models\MessageReport;
use App\Models\ProfileReport;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2027-03-15 12:00 UTC');
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'private-person',
        'display_name' => 'Confidential Candidate', 'headline' => 'Mechanic', 'visibility' => 'public']);
    $this->report = fn (array $data = []) => ProfileReport::forceCreate($data + [
        'candidate_profile_id' => $this->profile->id, 'report_key' => Str::random(64),
        'revision' => 1, 'part' => 'profile', 'label' => 'Confidential profile', 'reason' => 'privacy', 'details' => 'Secret accusation',
    ]);
    $this->message = fn (array $data = []) => MessageReport::forceCreate($data + [
        'sender_id' => $this->candidate->id, 'sent_at' => now()->subDay(), 'reason' => 'spam', 'evidence' => 'Secret conversation',
        'created_at' => now()->subHours(4), 'resolution' => 'confirmed', 'reviewed_at' => now(),
    ]);
    $this->case = fn (array $data = []) => ContentDispute::forceCreate($data + [
        'requester_id' => $this->candidate->id, 'candidate_profile_id' => $this->profile->id,
        'kind' => 'appeal', 'target' => Str::random(), 'label' => 'Confidential hold',
        'history' => [['message' => 'Secret statement']], 'created_at' => now()->subHours(2),
    ]);
    $this->url = route('admin.analytics.trust-safety', ['days' => 7]);
});

test('analytics are aggregate only and never confer case access', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.analytics.trust-safety'))->assertOk()->assertViewHas('days', 30)
        ->assertSee('No profile or portfolio reports')->assertViewHas('current', fn ($p) => $p['appealRate'] === null && $p['reports']['seconds'] === null);
    $this->get(route('admin.analytics.trust-safety', ['days' => 90]))->assertViewHas('dates', fn ($d) => count($d) === 180);
    $this->getJson(route('admin.analytics.trust-safety', ['days' => 31]))->assertJsonValidationErrors('days');
    $this->get(route('admin.analytics', ['days' => 7]))->assertSee($this->url);
    ($this->report)();
    ($this->message)();
    ($this->case)();
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo(['users.moderate', 'messages.moderate', 'jobs.moderate']);
    $this->actingAs($this->admin->fresh())->get($this->url)->assertOk()
        ->assertDontSee(route('admin.disputes.index'))->assertDontSee(route('admin.profile-reports.index'))
        ->assertDontSee(route('admin.message-reports.index'))->assertDontSee(route('admin.reports.index'))
        ->assertDontSee('Confidential Candidate')->assertDontSee('Confidential profile')->assertDontSee('Secret accusation')
        ->assertDontSee('Secret conversation')->assertDontSee('Confidential hold')->assertDontSee('Secret statement')
        ->assertDontSee('private-person')->assertDontSee($this->candidate->email);
    $role->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
});

test('submission, closure and all-age open counts use separate clocks and weighted duration', function () {
    $start = today()->subDays(6);
    ($this->report)(['created_at' => $start->copy()->subHours(2), 'reviewed_at' => $start]);
    foreach (['before_photo', 'after_photo'] as $part) {
        ($this->report)(['part' => $part, 'reason' => 'stolen', 'created_at' => $start, 'reviewed_at' => $start->copy()->addHour()]);
    }
    ($this->report)(['part' => 'project', 'created_at' => now()->subDays(25), 'hidden_at' => now()->subDays(24), 'requested_at' => now()->subDays(24)]);
    ($this->report)(['created_at' => now()->addHour()]);
    ($this->message)();
    JobReport::forceCreate(['created_at' => now(), 'report_key' => Str::random(64), 'reason' => 'expired']);
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk();
    expect($response->viewData('current')['reports'])->toEqual(['received' => 4, 'resolved' => 4, 'seconds' => 7200])
        ->and($response->viewData('current')['byChannel']['photo']['resolved'])->toBe(2)
        ->and($response->viewData('previous')['reports']['received'])->toBe(1)
        ->and($response->viewData('series')['received']['points'][0])->toEqual([2, 0])
        ->and($response->viewData('series')['resolved']['points'][0])->toEqual([3, 0])
        ->and($response->viewData('openReports')['count'])->toBe(2)
        ->and($response->viewData('openReports')['age'])->toBe(25 * 86400)
        ->and($response->viewData('holds'))->toBe(1)
        ->and($response->viewData('topReasons')->all())->toEqual(['Stolen photo or work' => 2]);
});

test('appeal rates exclude other disputes, open requests and closures without action', function () {
    ($this->case)(['created_at' => today()->subDays(8), 'resolved_at' => today()->subDays(6), 'status' => 'accepted']);
    ($this->case)(['resolved_at' => now(), 'status' => 'declined']);
    ($this->case)(['resolved_at' => now(), 'status' => 'closed']);
    ($this->case)(['status' => 'waiting']);
    ($this->case)(['kind' => 'ownership', 'resolved_at' => now(), 'status' => 'accepted']);
    ($this->case)(['kind' => 'endorsement', 'status' => 'replied']);
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('50.0%');
    $data = $response->viewData('current');
    expect($data['byKind']['appeal'])->toEqual(['received' => 3, 'resolved' => 3, 'seconds' => 62400, 'accepted' => 1, 'declined' => 1, 'closed' => 1])
        ->and($data['byKind']['ownership']['accepted'])->toBe(1)
        ->and($response->viewData('openCases')['count'])->toBe(2)
        ->and($response->viewData('series')['filed']['previous'])->toBe(1)
        ->and($response->viewData('series')['decided']['total'])->toBe(4);
});

test('only confirmed findings count and repeat accounts are deduplicated across channels within each window', function () {
    ($this->message)();
    ($this->message)(['resolution' => 'dismissed']);
    ($this->message)(['created_at' => now()->subDays(10), 'reviewed_at' => now()->subDays(8)]);
    ($this->report)(['reviewed_at' => now()]);
    $report = ($this->report)();
    $this->actingAs($this->admin);
    $url = route('admin.profile-reports.review', $report);
    $this->patchJson($url, ['action' => 'close', 'version' => 1, 'revision' => 1, 'violation_confirmed' => 1, 'note' => 'Unreviewed'])->assertJsonValidationErrors('violation_confirmed');
    $this->patch($url, ['action' => 'request', 'version' => 1, 'revision' => 1, 'message' => 'Correct the public description'])->assertSessionHasNoErrors();
    $decision = ['action' => 'close', 'version' => 2, 'revision' => 1, 'violation_confirmed' => 1];
    $this->patchJson($url, $decision)->assertJsonValidationErrors('note');
    $this->patchJson($url, ['revision' => 2, 'note' => 'Stale'] + $decision)->assertJsonValidationErrors('violation_confirmed');
    $this->get($this->url)->assertViewHas('current', fn ($p) => $p['violations'] === ['total' => 1, 'members' => 1, 'repeats' => 0]);
    $this->patch($url, $decision + ['note' => 'Private review basis'])->assertSessionHasNoErrors();
    expect(AdminAuditEvent::where('action', 'profile-violation')->sole()->subject_id)->toBe($report->id);
    ($this->message)(['sender_id' => null]);
    ($this->message)(['sender_id' => null]);
    $this->get($this->url)->assertOk()->assertDontSee('Private review basis')
        ->assertViewHas('previous', fn ($p) => $p['violations']['repeats'] === 0)
        ->assertViewHas('current', fn ($p) => $p['violations'] === ['total' => 4, 'members' => 1, 'repeats' => 1]);
});
