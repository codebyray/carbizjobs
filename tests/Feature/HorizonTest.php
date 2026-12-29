<?php

use App\Enums\UserStatus;
use App\Jobs\DeliverNotice;
use App\Jobs\SendJobAlert;
use App\Models\User;
use App\Services\PlatformSignals;
use App\Services\RuntimeHealth;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Horizon;
use Laravel\Horizon\ProvisioningPlan;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->admin = User::factory()->create()->assignRole('admin');
});

test('Horizon is limited to the admin host and verified administrators with health access', function () {
    $url = route('horizon.index');
    expect($url)->toBe('https://admin.carbizjobs.test/horizon');
    $this->get($url)->assertRedirect(route('login'));
    $this->getJson(route('horizon.stats.index'))->assertUnauthorized();
    foreach (['candidate', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get($url)->assertForbidden();
        $this->getJson(route('horizon.stats.index'))->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($url)->assertRedirect();
    $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Laravel')->assertSee('Horizon')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get('https://carbizjobs.test/horizon')->assertNotFound();
    $this->get('https://app.carbizjobs.test/horizon/api/stats')->assertNotFound();
    $this->get(route('admin.analytics.health'))->assertOk()->assertSee($url);

    $this->admin->roles()->first()->revokePermissionTo('settings.manage');
    $this->actingAs($this->admin->fresh())->get($url)->assertForbidden();
    $this->postJson(route('horizon.retry-jobs.show', 'example'))->assertForbidden();
});

test('the admin sidebar opens Horizon in a new tab only for authorized staff', function () {
    $url = route('horizon.index');
    $response = $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();
    $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $link = $page->querySelector('nav[aria-label="Main navigation"] a[href="'.$url.'"]');

    expect(trim($link->textContent))->toBe('Horizon')
        ->and($link->getAttribute('target'))->toBe('_blank')
        ->and($link->getAttribute('rel'))->toContain('noopener');

    $this->admin->roles()->first()->revokePermissionTo('settings.manage');
    $this->actingAs($this->admin->fresh())->get(route('admin.dashboard'))->assertOk()->assertDontSee($url);
});

test('the local environment cannot bypass staff two-factor checks or the Horizon gate', function () {
    $this->app->detectEnvironment(fn () => 'local');
    $this->actingAs($this->admin);
    expect(Horizon::check(request()))->toBeTrue();
    $this->admin->status = UserStatus::Suspended;
    expect(Horizon::check(request()))->toBeFalse();
    $this->admin->status = UserStatus::Active;
    $this->admin->staff_two_factor_required = true;
    $this->get(route('horizon.index'))->assertRedirect(route('security.edit'));
    $this->get(route('horizon.stats.index'))->assertRedirect(route('security.edit'));
});

test('Horizon supervises separate transactional and alert queues with safe retry timing', function () {
    config(['queue.default' => 'redis']);
    $primary = config('queue.connections.redis.queue');
    $alerts = config('queue.connections.redis.alerts_queue');
    expect((new SendJobAlert(1))->queue)->toBe($alerts)
        ->and((new DeliverNotice('example'))->queue)->toBeNull();
    $plan = ProvisioningPlan::get('test');
    foreach (['production', '*'] as $environment) {
        $worker = $plan->parsed[$environment]['carbizjobs'];
        expect($worker->connection)->toBe('redis')
            ->and($worker->queue)->toBe($primary.','.$alerts)
            ->and($worker->minProcesses)->toBe(1)
            ->and($worker->maxProcesses)->toBeGreaterThanOrEqual(2)
            ->and($worker->timeout)->toBeLessThan(config('queue.connections.redis.retry_after'));
    }
    config(['queue.default' => 'database']);
    expect((new SendJobAlert(1))->queue)->toBeNull();
});

test('health tracks Horizon, snapshots and the two worker heartbeats independently', function () {
    config(['queue.default' => 'redis']);
    Queue::fake();
    $masters = $this->mock(MasterSupervisorRepository::class);
    $masters->shouldReceive('all')->andReturn([], [(object) ['status' => 'paused']], [(object) ['status' => 'running']]);
    $health = new RuntimeHealth;
    expect($health->read()['checks']['horizon']['state'])->toBe('Inactive');
    event(new Looping('redis', config('queue.connections.redis.alerts_queue')));
    expect(DB::table('platform_signals')->where('name', PlatformSignals::workerKey())->exists())->toBeFalse();
    $snapshot = $health->read();
    expect($snapshot['checks']['horizon']['state'])->toBe('Paused')
        ->and($snapshot['checks']['worker']['state'])->toBe('Waiting')
        ->and($snapshot['checks']['alert_worker']['state'])->toBe('Healthy');
    event(new Looping('redis', config('queue.connections.redis.queue')));
    PlatformSignals::record('horizon:snapshot');
    $snapshot = $health->read();
    expect($snapshot['checks']['horizon']['state'])->toBe('Healthy')
        ->and($snapshot['checks']['worker']['state'])->toBe('Healthy')
        ->and($snapshot['tasks']['horizon:snapshot']['state'])->toBe('Healthy');
});
