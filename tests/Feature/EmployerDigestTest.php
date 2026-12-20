<?php

use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Jobs\DeliverNotice;
use App\Models\Employer;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Services\EmployerDigest;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Mail\Markdown;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-12-21 14:00:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motor Group']);
    $this->remote = ['workplace' => 'remote', 'state_code' => null, 'zip_code' => null, 'city' => null];
    $this->posting = fn (Employer $company, string $title, int $age = 14) => JobListing::factory()->published()->for($company)
        ->create($this->remote + ['title' => $title, 'published_at' => now()->subDays($age)]);
    $this->record = function (JobListing $job, string $event, string $when, ?string $visitor = null) {
        DB::table('listing_events')->insert([
            'job_listing_id' => $job->id, 'event' => $event, 'created_at' => $when,
            'source' => 'search', 'visitor_id' => $visitor ?? (string) Str::uuid(),
        ]);
    };
    $this->follow = fn (Employer $company, string $when) => JobAlert::forceCreate([
        'user_id' => User::factory()->create()->assignRole('candidate')->id,
        'employer_id' => $company->id, 'name' => 'Private alert', 'filters' => [],
        'is_enabled' => false, 'created_at' => $when,
    ]);
    $this->command = 'employers:weekly-digest';
    $this->week = ['week' => '2026-12-14'];
});

test('a single employer digest covers all companies, preserves weekly boundaries and renders both mail formats', function () {
    $second = Employer::factory()->active()->for($this->owner)->create(['name' => 'Northline Motors']);
    $parts = ($this->posting)($this->company, 'Parts Manager', 25);
    $sales = ($this->posting)($second, 'Sales Associate');
    $viewer = (string) Str::uuid();
    ($this->record)($parts, 'view', '2026-12-14 00:00:00', $viewer);
    ($this->record)($sales, 'view', '2026-12-15 13:00:00', $viewer);
    ($this->record)($sales, 'click', '2026-12-20 23:59:59');
    ($this->record)($parts, 'save', '2026-12-13 23:59:59');
    ($this->record)($parts, 'click', '2026-12-21 00:00:00');
    $follow = ($this->follow)($second, '2026-12-14 00:00:00');
    ($this->follow)($this->company, '2026-12-21 00:00:00');

    $this->artisan($this->command.' --dry-run')->expectsOutputToContain('1 eligible digests')->assertSuccessful();
    $this->assertDatabaseCount('notifications', 0);
    $this->artisan($this->command)->expectsOutputToContain('1 new digests')->assertSuccessful();
    $this->artisan($this->command)->expectsOutputToContain('0 new digests')->assertSuccessful();
    $this->artisan($this->command.' --dry-run')->expectsOutputToContain('0 eligible digests')->assertSuccessful();
    $notice = $this->owner->inbox()->sole();
    expect($notice->topic)->toBe('weekly_performance')->and($notice->mail_status)->toBe('pending')
        ->and($notice->data['message'])->toBe('1 unique viewer · 1 link click · 1 new follower')
        ->and($notice->data)->not->toHaveKey('digest');
    Notification::assertNothingSent();
    $delivery = new DeliverNotice($notice->id);
    $delivery->handle();
    $delivery->handle();
    expect($notice->refresh()->mail_status)->toBe('sent');
    $mail = Notification::sent($this->owner, PortalNotice::class)->sole()->toMail($this->owner);
    $data = $mail->data();
    expect($data['totals']->saves)->toBe(0)->and($data['previous']->saves)->toBe(1)
        ->and($data['top']->pluck('title')->all())->toBe(['Sales Associate', 'Parts Manager'])
        ->and($data['expiring']->pluck('id')->all())->toBe([$parts->id]);
    $html = (string) $mail->render();
    $text = (string) app(Markdown::class)->renderText($mail->markdown, $data);
    $url = route('employer.analytics', $this->week);
    expect($html)->toContain('logo_white.png', 'Manage listings', '1 new company follower', 'Recommended improvements', 'Choose a pay basis',
        'Closes Dec 26', 'Summit Motor Group', 'Northline Motors', $url, route('notifications.preferences'))
        ->not->toContain($viewer, $follow->user->email, 'Private alert', $parts->apply_url);
    expect($text)->toContain('Unique viewers', 'Parts Manager', 'Sales Associate', 'Closes Dec 26', $url);
    $this->actingAs($this->owner)->post(route('notifications.open', $notice->id))->assertRedirect($url);
    $this->travel(3)->days();
    $this->get($url)->assertOk()->assertSee('Weekly digest')->assertViewHas('days', 7)->assertViewHas('followers', 1)
        ->assertViewHas('totals', fn ($row) => $row->viewers === 1 && $row->clicks === 1)
        ->assertSee(route('employer.analytics', $this->week + ['listing' => $sales->id]));
    $this->get(route('employer.analytics', $this->week + ['listing' => $parts->id]))->assertOk()
        ->assertViewHas('totals', fn ($row) => $row->clicks === 0);
    $this->travel(4)->days();
    $this->artisan($this->command)->expectsOutputToContain('1 new digests')->assertSuccessful();
    expect($this->owner->inbox()->count())->toBe(2);
});

test('only relevant owned jobs and current follows count and idle accounts are skipped', function () {
    $sample = ($this->posting)($this->company, 'Demo warehouse associate');
    $sample->update(['apply_url' => 'https://carbizjobs.invalid/preview']);
    $hidden = Employer::factory()->for($this->owner)->create();
    $other = Employer::factory()->active()->create();
    foreach ([$sample, ($this->posting)($hidden, 'Pending'), ($this->posting)($other, 'Other owner')] as $job) {
        ($this->record)($job, 'view', '2026-12-17 13:00:00');
    }
    ($this->posting)($this->company, 'New today', 0);
    JobListing::factory()->for($this->company)->create($this->remote);
    ($this->follow)($hidden, '2026-12-15 14:00:00');
    $this->artisan($this->command)->expectsOutputToContain('0 new digests')->assertSuccessful();
    ($this->follow)($this->company, '2026-12-15 14:00:00');
    $this->artisan($this->command)->expectsOutputToContain('1 new digests')->assertSuccessful();
    $report = (new EmployerDigest($this->owner, EmployerDigest::latestWeek()))->report();
    expect($report['totals']->viewers)->toBe(0)->and($report['followers'])->toBe(1)
        ->and($report['top'])->toBeEmpty()->and($report['tips'])->toBeEmpty();
    $this->actingAs($this->owner)->get(route('employer.analytics', $this->week))->assertDontSee('Demo warehouse associate')->assertDontSee('Other owner')->assertDontSee('New today');
    $this->get(route('employer.analytics', $this->week + ['listing' => $sample->id]))->assertNotFound();
});

test('preferences control weekly inbox and mail independently and late opt outs stop pending mail', function () {
    ($this->posting)($this->company, 'Advisor');
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate)->get(route('notifications.preferences'))->assertDontSee('Weekly performance digest');
    $this->actingAs($this->owner)->get(route('notifications.preferences'))->assertSee('Weekly performance digest');
    $save = fn (array $choice) => $this->put(route('notifications.save'), ['channels' => ['weekly_performance' => $choice]])->assertSessionHasNoErrors();
    $save(['mail' => 0, 'inbox' => 0]);
    $this->artisan($this->command)->expectsOutputToContain('0 new digests')->assertSuccessful();
    $save(['mail' => 1]);
    $this->artisan($this->command)->assertSuccessful();
    expect($this->owner->inbox()->count())->toBe(0);
    $notice = $this->owner->notifications()->sole();
    $save(['inbox' => 1]);
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    Notification::assertNothingSent();
    $this->travel(7)->days();
    $this->artisan($this->command)->assertSuccessful();
    expect($this->owner->inbox()->sole()->mail_status)->toBeNull();
});

test('pending digests cannot send stale or unauthorized data', function (string $change) {
    $job = ($this->posting)($this->company, 'Advisor');
    $this->artisan($this->command)->assertSuccessful();
    $notice = $this->owner->inbox()->sole();
    match ($change) {
        'role' => $this->owner->removeRole('employer'),
        'verified' => $this->owner->forceFill(['email_verified_at' => null])->save(),
        'suspension' => $this->company->forceFill(['status' => EmployerStatus::Suspended])->save(),
        'stale' => $this->travel(7)->days(),
        'closed' => $job->forceFill(['status' => ListingStatus::Archived])->save(),
    };
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    Notification::assertNothingSent();
})->with(['role', 'verified', 'suspension', 'stale', 'closed']);

test('weekly ranking, expirations and recommendations are bounded and based on the closed week', function () {
    $job = ($this->posting)($this->company, 'Service Advisor', 26);
    foreach (range(1, 15) as $i) {
        ($this->record)($job, 'view', '2026-12-15 13:00:00');
    }
    ($this->record)($job, 'click', '2026-12-21 00:00:00');
    foreach (range(1, 4) as $i) {
        $other = ($this->posting)($this->company, 'Technician '.$i, 24);
        ($this->record)($other, 'click', '2026-12-17 12:30:00');
    }
    $report = (new EmployerDigest($this->owner, EmployerDigest::latestWeek()))->report();
    expect($report['top'])->toHaveCount(3)->and($report['expiring'])->toHaveCount(3)
        ->and($report['tips'])->toHaveCount(2)->and($report['tips'][0]['advice'])->toContain('Test the destination');
});

test('digest rows escape employer content and do not convert markdown into third-party links', function () {
    $job = ($this->posting)($this->company, 'Service Tech [link](https://example.invalid) <script>bad()</script>');
    ($this->record)($job, 'view', '2026-12-18 12:00:00');
    $this->artisan($this->command)->assertSuccessful();
    (new DeliverNotice($this->owner->inbox()->sole()->id))->handle();
    $mail = Notification::sent($this->owner, PortalNotice::class)->sole()->toMail($this->owner);
    expect((string) $mail->render())->toContain('Service Tech', 'Manage notification preferences')
        ->not->toContain('<script>', 'href="https://example.invalid', 'Find your next role');
});

test('digest links reject invalid or unfinished weeks and redirect after analytics retention', function () {
    $this->actingAs($this->owner);
    foreach (['2026-12-21', '2026-12-15', 'bad-date'] as $week) {
        $this->getJson(route('employer.analytics', compact('week')))->assertJsonValidationErrors('week');
    }
    $this->getJson(route('employer.analytics', $this->week + ['days' => 30]))->assertJsonValidationErrors('week');
    $this->get(route('employer.analytics', ['week' => '2025-12-15']))->assertRedirect(route('employer.analytics'));
});
