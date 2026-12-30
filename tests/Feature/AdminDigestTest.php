<?php

use App\Enums\ListingStatus;
use App\Jobs\DeliverNotice;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobReport;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Services\AdminDigest;
use App\Services\PlatformSignals;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-12-21 13:00:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    Http::preventStrayRequests();
    config(['queue.default' => 'database']);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->command = 'admins:weekly-digest';
    $this->url = route('admin.analytics.weekly', ['week' => '2026-12-14']);
    $this->search = function ($day, $city, $count, $empty) {
        DB::table('search_daily_totals')->insert([
            'day' => $day, 'category' => 'Service Advisor', 'department' => 'Service', 'state_code' => 'CO', 'city' => $city,
            'searches' => $count, 'no_results' => $empty, 'limited' => 0, 'matches' => ($count - $empty) * 3,
        ]);
    };
    $this->sale = fn ($date, $amount, $refund = 0) => JobOrder::forceCreate([
        'reference' => (string) Str::uuid(), 'type' => 'highlighted', 'amount_cents' => $amount,
        'paid_at' => $date, 'refunded_cents' => $refund,
    ]);
    $this->remote = ['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null];
});

test('weekly admin digest compares closed UTC weeks and links to the same report from both channels', function () {
    $start = '2026-12-14 00:00:00';
    $last = '2026-12-20 23:59:59';
    $prior = '2026-12-13 23:59:59';
    $today = '2026-12-21 00:00:00';
    User::factory()->create(['created_at' => $start])->assignRole('candidate');
    User::factory()->create(['created_at' => $last])->assignRole('employer');
    User::factory()->create(['created_at' => $today])->assignRole('candidate');
    User::factory()->create(['created_at' => $start, 'email' => 'demo@carbizjobs.invalid'])->assignRole('candidate');
    $listing = JobListing::factory()->published()->create($this->remote + ['published_at' => $last]);
    foreach ([$prior, $start, $last, $today] as $date) {
        DB::table('listing_events')->insert([
            'job_listing_id' => $listing->id, 'event' => 'click', 'created_at' => $date,
            'source' => 'search', 'visitor_id' => (string) Str::uuid(),
        ]);
    }
    ($this->sale)($prior, 500);
    ($this->sale)($start, 900, 125);
    ($this->sale)($last, 1900);
    ($this->sale)($today, 5000);
    ($this->search)('2026-12-13', 'Pueblo', 30, 20);
    ($this->search)('2026-12-14', 'Denver', 12, 6);
    ($this->search)('2026-12-20', 'Aurora', 4, 4);
    ($this->search)('2026-12-21', 'Boulder', 50, 40);

    $this->artisan($this->command.' --dry-run')->expectsOutputToContain('1 eligible')->assertSuccessful();
    $this->assertDatabaseCount('notifications', 0);
    $this->artisan($this->command)->expectsOutputToContain('1 new')->assertSuccessful();
    $this->artisan($this->command)->expectsOutputToContain('0 new')->assertSuccessful();
    $this->artisan($this->command.' --dry-run')->expectsOutputToContain('0 eligible')->assertSuccessful();
    $notice = $this->admin->inbox()->sole();
    expect($notice->data['message'])->toBe('2 signups · 1 direct publication · 2 outbound clicks')
        ->and($notice->data)->not->toHaveKey('digest')->and($notice->mail_status)->toBe('pending');
    Notification::assertNothingSent();

    Employer::factory()->create(['name' => 'Private dealership']);
    JobListing::factory()->create($this->remote + ['status' => ListingStatus::Pending]);
    JobReport::forceCreate(['report_key' => Str::random(64), 'reason' => 'expired', 'details' => 'Private report']);
    JobReport::forceCreate(['report_key' => Str::random(64), 'reason' => 'expired', 'reviewed_at' => now()]);
    PlatformSignals::record('scheduler');
    PlatformSignals::record(PlatformSignals::workerKey());
    PlatformSignals::record('jobs:alerts', false);
    $delivery = new DeliverNotice($notice->id);
    $delivery->handle();
    $delivery->handle();
    expect($notice->refresh()->mail_status)->toBe('sent');
    $mail = Notification::sent($this->admin, PortalNotice::class)->sole()->toMail($this->admin);
    $data = $mail->data();
    $sections = $data['sections'];
    expect($sections['Listing activity']['click']['change'])->toBe('+1')
        ->and($sections['Search demand']['searches']['value'])->toBe('16')
        ->and($sections['Search demand']['no_results']['prior'])->toBe('20')
        ->and($sections['Upgrade revenue']['net']['value'])->toBe('$26.75')
        ->and($sections['Upgrade revenue']['net']['change'])->toBe('+$21.75')
        ->and(array_column($data['reviews'], 1))->toBe([1, 1, 1, 0])
        ->and($data['health']['count'])->toBe(1);
    $html = (string) $mail->render();
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $data);
    foreach ([$html, $text] as $body) {
        expect($body)->toContain('Acquisition and referrals', 'Cost per employer signup', 'Launch performance', 'Active candidates', 'Dec 14', 'Dec 20, 2026', 'Denver', 'Job alerts', '$26.75', $this->url,
            route('notifications.preferences'), route('admin.companies.index', ['status' => 'pending']))
            ->not->toContain('Private report', 'Private dealership', 'Pueblo', 'Boulder', 'Aurora', $listing->apply_url);
    }
    expect($html)->toContain('logo_white.png', 'Admin dashboard')->not->toContain('Find your next role');
    $this->actingAs($this->admin)->post(route('notifications.open', $notice->id))->assertRedirect($this->url);
    $this->travel(7)->days();
    $this->get($this->url)->assertOk()->assertViewHas('sections', $sections)->assertSee('Current priorities');
    $this->artisan($this->command)->expectsOutputToContain('1 new')->assertSuccessful();
});

test('weekly report and preferences follow verified reporting permissions including direct grants', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    foreach (['candidate', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get($this->url)->assertForbidden();
        $this->get(route('notifications.preferences'))->assertDontSee('Weekly administrator digest');
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($this->url)->assertRedirect();
    $restricted = User::factory()->create()->givePermissionTo(['admin.access', 'reports.view']);
    $this->actingAs($restricted)->get($this->url)->assertOk()->assertSee('Search demand')
        ->assertDontSee('Platform health')->assertDontSee('Upgrade revenue')->assertDontSee('Current priorities');
    $this->get(route('notifications.preferences'))->assertSee('Weekly administrator digest');
    $this->get(route('admin.analytics'))->assertSee(route('admin.analytics.weekly'));
    $this->artisan($this->command)->expectsOutputToContain('2 new')->assertSuccessful();
    $restricted->revokePermissionTo('reports.view');
    $this->actingAs($restricted->fresh())->get($this->url)->assertForbidden();
    expect($restricted->fresh()->inbox()->count())->toBe(0);
});

test('delivery rebuilds restricted sections after a permission change', function () {
    ($this->sale)('2026-12-20', 1900);
    $this->artisan($this->command)->assertSuccessful();
    $notice = $this->admin->notifications()->sole();
    $this->admin->roles()->first()->revokePermissionTo(['subscriptions.manage', 'settings.manage', 'jobs.moderate']);
    (new DeliverNotice($notice->id))->handle();
    $mail = Notification::sent($this->admin, PortalNotice::class)->sole()->toMail($this->admin);
    expect((string) $mail->render())->toContain('Companies awaiting approval')
        ->not->toContain('Campaign spend', 'Cost per employer signup', 'Platform health', 'Upgrade revenue', 'Payments to review', 'Open job reports', '$19.00');
});

test('digest preferences support inbox only, email only and full opt out', function () {
    $this->actingAs($this->admin);
    $save = fn ($settings) => $this->put(route('notifications.save'), ['channels' => ['admin_digest' => $settings]])->assertSessionHasNoErrors();
    $save(['inbox' => 0, 'mail' => 0]);
    $this->artisan($this->command)->expectsOutputToContain('0 new')->assertSuccessful();
    $save(['inbox' => 1]);
    $this->artisan($this->command)->assertSuccessful();
    expect($this->admin->inbox()->sole()->mail_status)->toBeNull();
    $this->travel(7)->days();
    $save(['mail' => 1]);
    $this->artisan($this->command)->assertSuccessful();
    expect($this->admin->inbox()->count())->toBe(1)
        ->and($this->admin->notifications()->where('mail_status', 'pending')->count())->toBe(1);
});

test('queued admin digests skip stale, disabled or unauthorized mail', function (string $change) {
    $this->artisan($this->command)->assertSuccessful();
    $notice = $this->admin->notifications()->sole();
    match ($change) {
        'mail' => $this->admin->forceFill(['notification_preferences' => ['admin_digest' => ['mail' => false]]])->save(),
        'unverified' => $this->admin->forceFill(['email_verified_at' => null])->save(),
        'permission' => $this->admin->roles()->first()->revokePermissionTo('reports.view'),
        'stale' => $this->travel(7)->days(),
    };
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    Notification::assertNothingSent();
})->with(['mail', 'unverified', 'permission', 'stale']);

test('weekly navigation rejects partial weeks and redirects expired comparisons', function () {
    $url = route('admin.analytics.weekly');
    $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Dec 14')->assertSee('Dec 20, 2026');
    foreach (['2026-12-21', '2026-12-28', '2026-12-15', 'broken'] as $date) {
        $this->getJson($url.'?week='.$date)->assertJsonValidationErrors('week');
    }
    $this->get($url.'?week=2025-12-22')->assertRedirect($url)->assertSessionHas('notice');
    $this->travelTo('2027-01-04 13:00:00 UTC');
    expect((new AdminDigest(AdminDigest::latestWeek()))->dates())->toBe('Dec 28, 2026 – Jan 3, 2027');
});

test('the health monitor tracks the Monday morning Eastern digest schedule', function () {
    $event = collect(Schedule::events())->firstWhere('description', $this->command);
    expect(PlatformSignals::TASKS)->toHaveKey($this->command)
        ->and($event->isDue(app()))->toBeTrue();
    $this->travelTo('2026-07-06 12:00:00 UTC');
    expect($event->isDue(app()))->toBeTrue();
    $this->travel(1)->hour();
    expect($event->isDue(app()))->toBeFalse();
});
