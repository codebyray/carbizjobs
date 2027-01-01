<?php

use App\Enums\NoticeTopic;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobReport;
use App\Models\JobSource;
use App\Models\User;
use App\Services\NoticeCenter;
use App\Services\PlatformHealth;
use App\Services\PlatformSignals;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Console\Events\ScheduledTaskFailed;
use Illuminate\Console\Events\ScheduledTaskFinished;
use Illuminate\Queue\Events\Looping;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-12-21 14:01:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->url = route('admin.analytics.health');
    config(['queue.default' => 'database', 'queue.connections.database.queue' => 'default']);
    $this->health = app(PlatformHealth::class);
    $this->pulse = function () {
        PlatformSignals::record('scheduler');
        PlatformSignals::record(PlatformSignals::workerKey());
    };
    $this->feed = function (string $slug, int $hours = 1, string $driver = 'json') {
        config(["job-feeds.$slug" => ['name' => $slug, 'driver' => $driver]]);

        return JobSource::factory()->create([
            'slug' => $slug, 'name' => $slug, 'is_enabled' => true,
            'last_synced_at' => now()->subHours($hours),
        ]);
    };
    $this->job = fn ($date) => JobListing::factory()->published()->create([
        'workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null,
        'published_at' => $date->subDays(30), 'expires_at' => $date,
    ]);
});

test('only verified reporting admins with settings access can read health and sections respect other permissions', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    foreach (['candidate', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get($this->url)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($this->url)->assertRedirect();
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee($this->url);
    $this->get($this->url)->assertOk()->assertSee('Platform health')->assertSee('Stripe payments')
        ->assertSee('Review queues')->assertSee('Scheduled tasks')->assertSee('No check-in yet');
    $this->getJson($this->url.'?days=365')->assertJsonValidationErrors('days');
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo(['jobs.moderate', 'subscriptions.manage']);
    $this->actingAs($this->admin->fresh())->get($this->url)->assertOk()->assertDontSee('Stripe payments')
        ->assertDontSee('Manage feeds')->assertDontSee('Job reports')->assertDontSee('Listing trends');
    $role->revokePermissionTo('settings.manage');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
    $this->get(route('admin.analytics'))->assertOk()->assertDontSee($this->url);
    $role->givePermissionTo('settings.manage')->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
});

test('scheduler and worker signals age independently and only the configured queue counts', function () {
    $this->artisan('health:check')->expectsOutputToContain('[Waiting] Scheduler')->assertFailed();
    $tracking = ['launch:tracking', 'social:tracking', 'verification:tracking'];
    expect(DB::table('platform_signals')->orderBy('name')->pluck('name')->all())->toBe($tracking);
    event(new Looping('database', 'other'));
    event(new Looping('redis', 'default'));
    expect(DB::table('platform_signals')->orderBy('name')->pluck('name')->all())->toBe($tracking);
    event(new Looping('database', 'urgent,default'));
    PlatformSignals::record('scheduler');
    $this->artisan('health:check')->assertSuccessful();
    $this->travel(5)->minutes();
    PlatformSignals::record('scheduler');
    $data = $this->health->snapshot();
    expect($data['checks']['scheduler']['state'])->toBe('Healthy')
        ->and($data['checks']['worker']['state'])->toBe('Overdue')
        ->and($data['tasks']['notifications:deliver']['state'])->toBe('Overdue')
        ->and($data['tasks']['employers:weekly-digest']['state'])->toBe('Waiting');
    $this->assertDatabaseCount('notifications', 0);
});

test('the actual schedule updates its heartbeat and task failure clears after a successful run', function (string $name) {
    Schedule::call(fn () => true)->name('notifications:deliver')->everyMinute();
    $this->runScheduledCallbacks();
    $this->assertDatabaseHas('platform_signals', ['name' => 'scheduler']);
    $this->assertDatabaseHas('platform_signals', ['name' => 'accounts:reinstate', 'successful' => true]);
    $this->assertDatabaseHas('platform_signals', ['name' => 'notifications:deliver', 'successful' => true]);
    $task = collect(Schedule::events())->firstWhere('description', $name);
    event(new ScheduledTaskFailed($task, new RuntimeException('secret error')));
    expect($this->health->snapshot()['tasks'][$name]['state'])->toBe('Failed');
    $task->exitCode = 0;
    event(new ScheduledTaskFinished($task, 0.8));
    expect($this->health->snapshot()['tasks'][$name]['state'])->toBe('Healthy');
})->with(['jobs:alerts', 'candidates:search-alerts', 'plans:sync', 'onboarding:remind', 'hires:remind']);

test('ready queue backlog, delayed jobs, failures and late email are monitored without revealing payloads', function () {
    $timestamp = now()->timestamp;
    foreach ([[-600, null], [900, null], [-1200, $timestamp]] as [$offset, $reserved]) {
        DB::table('jobs')->insert(['queue' => 'default', 'payload' => 'private payload', 'attempts' => 0,
            'reserved_at' => $reserved, 'available_at' => $timestamp + $offset, 'created_at' => $timestamp - 1200]);
    }
    foreach ([1, 25] as $age) {
        DB::table('failed_jobs')->insert(['uuid' => Str::uuid(), 'connection' => 'database', 'queue' => 'default',
            'payload' => 'private payload', 'exception' => 'secret exception', 'failed_at' => now()->subHours($age)]);
    }
    $recipient = User::factory()->create()->assignRole('admin');
    foreach (['pending', 'failed'] as $status) {
        NoticeCenter::send($recipient, NoticeTopic::Reports, 'Secret user name', 'Private contents', 'admin.reports.index');
        $recipient->notifications()->latest('id')->first()->forceFill(['mail_status' => $status, 'created_at' => now()->subMinutes(15)])->save();
    }
    JobAlert::forceCreate(['user_id' => $this->admin->id, 'name' => 'private filters', 'filters' => [],
        'is_enabled' => true, 'next_check_at' => now()->subMinutes(31)]);
    $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('1 ready · 1 reserved · 1 delayed')
        ->assertSee('Backlog')->assertSee('1 recorded in 24 hours')->assertSee('1 failed · 1 pending 15+ min')
        ->assertSee('1 overdue by 30+ min')->assertDontSee('private payload')->assertDontSee('secret exception')
        ->assertDontSee('Private contents')->assertDontSee('private filters');
    config(['queue.default' => 'broken', 'queue.failed.table' => 'missing_log',
        'queue.connections.broken' => ['table' => 'missing_jobs_table'] + config('queue.connections.database')]);
    $this->get($this->url)->assertOk()->assertSee('Failure log unreachable')->assertSee('Queue depth could not be read');
});

test('feed checks flag overdue, missing, stalled and failed imports and do not call providers', function () {
    Http::preventStrayRequests();
    ($this->feed)('healthy');
    ($this->feed)('stale', 36);
    ($this->feed)('late', 12);
    ($this->feed)('live-only', 48, 'live');
    ($this->feed)('paused')->forceFill(['is_enabled' => false])->save();
    ($this->feed)('new')->forceFill(['last_synced_at' => null])->save();
    ($this->feed)('missing', 1, 'thejobsapi');
    $source = ($this->feed)('broken');
    $run = $source->importRuns()->make();
    $run->forceFill(['status' => 'failed', 'started_at' => now()->subMinutes(20), 'error' => 'sensitive error'])->save();
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk()->assertDontSee('sensitive error')
        ->assertSee(route('admin.feeds.show', 'broken'));
    $feeds = $response->viewData('feeds');
    expect($feeds['healthy']['state'])->toBe('Healthy')->and($feeds['stale']['state'])->toBe('Stale')
        ->and($feeds['late']['state'])->toBe('Overdue')->and($feeds['broken']['state'])->toBe('Failed')
        ->and($feeds['missing']['state'])->toBe('Unconfigured')->and($feeds['live-only']['state'])->toBe('On demand')
        ->and($feeds['new']['state'])->toBe('Never synced')->and($feeds)->not->toHaveKey('paused');
    $run->forceFill(['status' => 'running'])->save();
    expect($this->health->snapshot()['feeds']['broken']['state'])->toBe('Stalled');
    $run->forceFill(['status' => 'completed'])->save();
    expect($this->health->snapshot()['feeds']['broken']['state'])->toBe('Healthy');
    $this->assertDatabaseCount('notifications', 0);
});

test('monitoring deduplicates recurring alerts by day and respects recipient preferences', function () {
    ($this->pulse)();
    $muted = User::factory()->create(['notification_preferences' => ['platform_health' => ['inbox' => false, 'mail' => false]]])->assignRole('admin');
    $unverified = User::factory()->unverified()->create()->assignRole('admin');
    PlatformSignals::record('jobs:alerts', false);
    $this->health->notify();
    $this->health->notify();
    $notice = $this->admin->notifications()->sole();
    expect($notice->topic)->toBe('platform_health')->and($notice->mail_status)->toBeNull()
        ->and($notice->data['route'])->toBe('admin.analytics.health')
        ->and($muted->notifications()->count())->toBe(0)->and($unverified->notifications()->count())->toBe(0);
    $this->admin->forceFill(['notification_preferences' => ['platform_health' => ['mail' => true]]])->save();
    $this->travel(1)->day();
    ($this->pulse)();
    foreach (array_keys(PlatformSignals::TASKS) as $task) {
        PlatformSignals::record($task, $task !== 'jobs:alerts');
    }
    $this->health->notify();
    expect($this->admin->notifications()->where('mail_status', 'pending')->count())->toBe(1);
    $this->admin->roles()->first()->revokePermissionTo('settings.manage');
    expect($this->admin->fresh()->inbox()->count())->toBe(0);
});

test('new incidents on the same day alert independently and use the correct delivery topic', function () {
    ($this->pulse)();
    PlatformSignals::record('notifications:deliver');
    ($this->feed)('overdue-feed', 36);
    PlatformSignals::record('stripe:exception', false);
    PlatformSignals::record('jobs:alerts', false);
    $this->health->notify();
    $this->travel(5)->minutes();
    PlatformSignals::record('scheduler');
    PlatformSignals::record('notifications:deliver');
    PlatformSignals::record('accounts:reinstate');
    PlatformSignals::record('candidates:search-alerts');
    $this->health->notify();
    $this->health->notify();

    $notices = $this->admin->notifications()->get();
    expect($notices)->toHaveCount(4)
        ->and($notices->where('topic', 'platform_health')->pluck('data.title')->all())
        ->toContain('Scheduled task · Job alerts · Failed', 'Queue worker · Overdue')
        ->and($notices->sole('topic', 'payments')->data['route'])->toBe('admin.orders.index')
        ->and($notices->sole('topic', 'feeds')->data['parameters'])->toBe(['overdue-feed']);
    expect($this->health->snapshot()['feeds']['overdue-feed']['detail'])->toContain('Listings hidden');
});

test('admin queues use open reports and payment exceptions without exposing private data', function () {
    JobOrder::forceCreate(['reference' => Str::uuid(), 'type' => 'bump', 'amount_cents' => 500, 'paid_at' => now(),
        'payment_id' => 'pi_private', 'review_reason' => 'private reason']);
    JobReport::forceCreate(['report_key' => Str::random(64), 'reason' => 'expired', 'details' => 'private report']);
    PlatformSignals::record('stripe:exception', false);
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('1 open report')
        ->assertSee(route('admin.orders.index', ['review' => 1]))->assertSee('Processing error at')
        ->assertDontSee('private reason')->assertDontSee('pi_private')->assertDontSee('private report');
    expect($response->viewData('reviews')['payments']['state'])->toBe('Review');
    $this->travel(25)->hours();
    expect($this->health->snapshot()['reviews']['webhooks']['state'])->toBe('Healthy');
});

test('expiration trends survive renewal and distinguish reports filed from open reports', function (int $days) {
    $start = now()->startOfDay()->subDays($days - 1);
    $expired = ($this->job)($start);
    ($this->job)($start->subSecond());
    ($this->job)($start->subDays($days)->subSecond());
    ($this->job)(now()->addMinute());
    ($this->job)(now())->forceFill(['apply_url' => 'https://carbizjobs.invalid/demo'])->save();
    $expired->forceFill(['published_at' => null, 'expires_at' => null, 'status' => 'pending'])->save();
    JobReport::forceCreate(['report_key' => Str::random(64), 'reason' => 'expired', 'reviewed_at' => now()]);
    $response = $this->actingAs($this->admin)->get($this->url.'?days='.$days)->assertOk();
    $metrics = $response->viewData('metrics');
    expect($metrics['expired']['total'])->toBe(1)->and($metrics['expired']['previous'])->toBe(1)
        ->and($metrics['expired']['points'])->toHaveCount($days)->and($metrics['expired']['points'][0])->toBe([1, 0])
        ->and($metrics['reports']['total'])->toBe(1)->and($response->viewData('reviews')['reports']['state'])->toBe('Healthy');
})->with([7, 30, 90]);
