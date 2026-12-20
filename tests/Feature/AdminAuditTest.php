<?php

use App\Actions\ModerateAccount;
use App\Actions\ReviewSubmission;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Models\JobSource;
use App\Models\ModerationReview;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Spatie\Permission\Models\Role;

beforeEach(function () {
    $this->travelTo('2026-12-20 15:25:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Http::preventStrayRequests();
    $this->admin = User::factory()->create(['name' => 'Taylor Admin'])->assignRole('admin');
    $this->account = User::factory()->create(['name' => 'Casey Example', 'email' => 'casey@example.test'])->assignRole('candidate');
    $this->index = route('admin.audit.index');
    $this->event = function (string $action = 'note', string $outcome = 'completed') {
        $event = AdminAuditEvent::begin($action === 'expired' ? null : $this->admin, $this->account, $action);
        $event->comment = 'Confidential case details';
        $event->finish($outcome);

        return $event;
    };
    $this->listEvents = fn (array $filters) => $this->get(route('admin.audit.index', $filters))->assertOk()->viewData('events');
});

test('audit routes are read-only and require verified staff with dedicated access', function () {
    $url = route('admin.audit.show', ($this->event)());
    $this->get($this->index)->assertRedirect(route('login'));
    foreach ([$this->account, User::factory()->create()->assignRole('employer'),
        User::factory()->create()->givePermissionTo(['admin.access', 'reports.view', 'settings.manage'])] as $staff) {
        $this->actingAs($staff)->get($this->index)->assertForbidden();
        $this->get($url)->assertForbidden();
        $this->getJson($url)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($this->index)->assertRedirect();
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertSee($this->index);
    $this->get($this->index)->assertOk()->assertSee($url)->assertDontSee('Confidential case details')
        ->assertSee('aria-controls="audit-event-dialog"', false)->assertSee('Close audit event');
    $modal = $this->getJson($url)->assertOk()->assertHeader('Cache-Control', 'no-store, private');
    expect($modal->json('html'))->toContain('Confidential case details', route('admin.users.show', $this->account))
        ->not->toContain('Back to audit log', '<html');
    $this->get($url)->assertOk()->assertSee('Confidential case details')->assertSee(route('admin.users.show', $this->account));
    $this->delete($url)->assertStatus(405);
    $this->put($url)->assertStatus(405);
    $this->assertDatabaseCount('admin_audit_events', 1);
});

test('limited auditors see the timeline without leaking privileged details through pages or search', function () {
    $audit = User::factory()->create()->givePermissionTo(['admin.access', 'audit.view']);
    $url = route('admin.audit.show', ($this->event)());
    $this->actingAs($audit)->get($this->index)->assertSee('Private note added')->assertDontSee('Casey Example');
    $this->get($url)->assertOk()->assertSee('Additional details require access')->assertDontSee('Confidential case details')
        ->assertDontSee('Casey Example')->assertDontSee(route('admin.users.show', $this->account));
    expect($this->getJson($url)->assertOk()->json('html'))->toContain('Additional details require access')
        ->not->toContain('Confidential case details', 'Casey Example', route('admin.users.show', $this->account));
    foreach (['Casey', 'casey@example.test', 'Confidential'] as $q) {
        expect(($this->listEvents)(compact('q'))->total())->toBe(0);
    }
    $audit->givePermissionTo('users.view');
    $this->actingAs($audit->fresh())->get($url)->assertDontSee('Confidential case details');
    $audit->givePermissionTo('users.moderate');
    $this->actingAs($audit->fresh())->get($url)->assertSee('Confidential case details');
    expect(($this->listEvents)(['q' => 'Casey'])->total())->toBe(1);
});

test('audit search combines literal text, account, administrator, dates, actions, outcomes and pagination', function () {
    $this->actingAs($this->admin);
    $first = ($this->event)('password-reset', 'failed');
    $this->travelTo('2026-12-20 23:59:59 UTC');
    ($this->event)('expired');
    $this->travel(1)->second();
    foreach (range(1, 22) as $i) {
        ($this->event)();
    }
    $page = ($this->listEvents)(['q' => 'casey@example.test', 'area' => 'Accounts']);
    expect($page->total())->toBe(23)->and($page->first()->id)->toBe(24)
        ->and($page->nextPageUrl())->toContain('area=Accounts', 'page=2');
    $filters = ['from' => '2026-12-20', 'to' => '2026-12-20'];
    expect(($this->listEvents)($filters)->total())->toBe(2)
        ->and(($this->listEvents)(['q' => 'Taylor'])->total())->toBe(23)
        ->and(($this->listEvents)(['actor' => 'system'])->total())->toBe(1)
        ->and(($this->listEvents)(['q' => 'password reset'])->total())->toBe(1)
        ->and(($this->listEvents)(['q' => '%'])->total())->toBe(0)
        ->and(($this->listEvents)(['subject' => 'user:'.$this->account->id])->total())->toBe(24)
        ->and(($this->listEvents)(['subject' => 'role:'.$this->account->id])->total())->toBe(0);
    $filters = ['action' => 'password-reset', 'outcome' => 'failed', 'actor' => $this->admin->id] + $filters;
    $detail = route('admin.audit.show', ['event' => $first] + $filters);
    $this->get(route('admin.audit.index', $filters))->assertSee($detail)->assertViewHas('events', fn ($events) => $events->total() === 1);
    $second = ['q' => 'Casey', 'page' => 2];
    $this->get(route('admin.audit.show', ['event' => $first] + $second))->assertSee(route('admin.audit.index', $second));
    $this->get($detail)->assertSee(route('admin.audit.index', $filters));
    $this->from($this->index)->get($this->index.'?from=2026-12-20&to=2026-12-19&action=unknown&subject=bad')
        ->assertSessionHasErrors(['to', 'action', 'subject']);
});

test('account restrictions, automatic reinstatement and deleted subjects retain history', function () {
    $this->actingAs($this->admin)->post(route('admin.users.moderate', [$this->account, 'suspend']),
        ['version' => 0, 'days' => 1, 'comment' => 'Investigating duplicate accounts.'])->assertSessionHas('notice');
    $event = AdminAuditEvent::sole();
    $this->get(route('admin.audit.show', $event))->assertSee('Investigating duplicate accounts.')->assertSee('Suspended until')
        ->assertSee('Active')->assertSee('Suspended');
    $this->travel(2)->days();
    app(ModerateAccount::class)->expireDue();
    $this->account->delete();
    $this->get($this->index)->assertSee('Suspension expired')->assertSee('System')->assertSee('User #'.$this->account->id);
    $this->get(route('admin.audit.show', $event))->assertOk()->assertDontSee('Open user');
});

test('role permission changes are encrypted, searchable by role and retained after deletion', function () {
    $this->actingAs($this->admin)->post(route('admin.roles.store'), ['name' => 'Reader', 'reason' => 'Customer service', 'permissions' => ['users.view']]);
    $role = Role::findByName('reader');
    $version = $this->get(route('admin.roles.show', $role))->viewData('version');
    $this->delete(route('admin.roles.destroy', $role), ['version' => $version, 'reason' => 'No longer needed'])->assertSessionHas('notice');
    $event = AdminAuditEvent::whereAction('role-deleted')->sole();
    expect($event->getRawOriginal('change_set'))->not->toContain('users.view')
        ->and($event->change_set['Permissions'][0])->toContain('users.view')
        ->and(($this->listEvents)(['q' => 'reader'])->total())->toBe(2);
    $this->get(route('admin.audit.show', $event))->assertSee('No longer needed')->assertSee('users.view')->assertDontSee('Open role');
});

test('company decisions and report resolutions are recorded once and exclude original reporter details', function () {
    $company = Employer::factory()->create(['name' => 'Apex Automotive']);
    $this->actingAs($this->admin)->post(route('admin.companies.review', $company), [
        'version' => ReviewSubmission::version($company->fresh()), 'action' => 'reject', 'notes' => 'Confirm your business address.',
    ])->assertSessionHas('notice');
    $event = AdminAuditEvent::sole();
    $this->get(route('admin.audit.show', $event))->assertSee('Confirm your business address.')->assertSee('Pending')->assertSee('Rejected');
    expect(($this->listEvents)(['q' => 'Apex'])->total())->toBe(1);
    $report = JobReport::forceCreate(['report_key' => str_repeat('a', 64), 'reason' => 'expired', 'details' => 'Reporter private information']);
    foreach (['resolved', 'dismissed'] as $resolution) {
        $this->patch(route('admin.reports.resolve', $report), compact('resolution'))->assertSessionHas('notice');
    }
    $this->assertDatabaseCount('admin_audit_events', 2);
    $this->get(route('admin.audit.show', AdminAuditEvent::whereAction('report-resolved')->sole()))
        ->assertSee('Report resolved')->assertDontSee('Reporter private information');
});

test('feed actions record useful changes without storing credentials, request bodies or raw failures', function () {
    config(['job-feeds.thejobsapi.token' => null]);
    $this->actingAs($this->admin)->post(route('admin.feeds.update', 'thejobsapi'), ['action' => 'enable'])->assertSessionHasErrors('feed');
    $failed = AdminAuditEvent::sole();
    expect($failed->outcome)->toBe('failed')->and(JobSource::count())->toBe(0);
    $this->get(route('admin.audit.show', $failed))->assertSee('Failed')->assertDontSee('THEJOBSAPI_KEY');
    config(['job-feeds.thejobsapi.token' => 'secret-value']);
    $this->put(route('admin.feeds.settings', 'thejobsapi'), ['priority' => 70, 'batch_limit' => 50,
        'monthly_records' => 1200, 'monthly_requests' => 200, 'include' => 'automotive', 'lifetime_days' => 14,
        'token' => 'sensitive-token'])->assertSessionHas('notice');
    $settings = AdminAuditEvent::whereAction('feed-settings')->sole();
    expect($settings->change_set['priority'])->toBe([40, 70])
        ->and(json_encode($settings->change_set))->not->toContain('sensitive-token', 'secret-value');
    $this->get(route('admin.audit.show', $settings))->assertSee('Priority')->assertDontSee('secret-value');
    foreach (['22.50', '35.00'] as $revenue) {
        $this->put(route('admin.feeds.revenue', 'thejobsapi'), ['month' => '2026-12', 'revenue' => $revenue])->assertSessionHas('notice');
    }
    $url = route('admin.audit.show', AdminAuditEvent::latest('id')->first());
    $this->get($url)->assertSee('$22.50')->assertSee('$35.00');
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'audit.view', 'settings.manage', 'jobs.moderate']);
    $this->actingAs($staff)->get($url)->assertDontSee('$22.50')->assertDontSee('$35.00');
});

test('the audit migration preserves past decision dates and keeps unresolved reports out of the timeline', function () {
    // Only exercise schema rollback on the disposable, in-memory test database.
    if (DB::connection()->getDatabaseName() !== ':memory:') {
        $this->markTestSkipped('Requires in-memory SQLite.');
    }
    $migration = require database_path('migrations/2026_12_20_000017_centralize_admin_audit_log.php');
    $migration->down();
    $company = Employer::factory()->active()->create();
    $job = JobListing::factory()->published()->for($company)->create(['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null]);
    $date = now()->subDays(14);
    ModerationReview::forceCreate(['employer_id' => $company->id, 'job_listing_id' => $job->id,
        'reviewer_id' => $this->admin->id, 'previous_status' => 'pending', 'status' => 'published', 'created_at' => $date]);
    JobReport::forceCreate(['report_key' => str_repeat('a', 64), 'reason' => 'expired', 'resolution' => 'dismissed',
        'reviewed_at' => $date, 'reviewed_by' => null]);
    JobReport::forceCreate(['report_key' => str_repeat('b', 64), 'reason' => 'other']);
    $migration->up();
    $this->assertDatabaseCount('admin_audit_events', 2);
    $event = AdminAuditEvent::whereAction('job-publish')->sole();
    expect($event->created_at->equalTo($date))->toBeTrue()->and($event->actor_id)->toBe($this->admin->id)
        ->and($event->subject_id)->toBe($job->id);
    $this->actingAs($this->admin->fresh())->get($this->index)->assertSee('Former administrator')->assertSee('Report dismissed')->assertSee('Job published');
    $this->get(route('admin.audit.show', $event))->assertSee(route('admin.listings.show', $job));
});
