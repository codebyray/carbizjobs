<?php

use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\EarlyAccessInvitation;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use App\Services\AdminDigest;
use App\Services\LaunchAnalytics;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;

beforeEach(function () {
    $this->travelTo('2027-02-22 12:00:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->url = route('admin.analytics.launch');
    $this->tracking = DB::table('platform_signals')->where('name', 'launch:tracking');
    $this->tracking->update(['first_seen_at' => now()->subDays(200)]);
});

test('only reporting staff can see launch analytics and periods stay in sync', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->url)->assertForbidden();
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo(['settings.manage', 'subscriptions.manage']);
    $this->actingAs($this->admin->fresh())->get(route('admin.analytics', ['days' => 90]))->assertSee($this->url.'?days=90');
    $this->get($this->url)->assertOk()->assertViewHas('days', 30)->assertSee('Launch analytics')
        ->assertSee('Day 30 return')->assertDontSee('NaN')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->get($this->url.'?days=90')->assertOk()->assertViewHas('days', 90);
    $this->getJson($this->url.'?days=15')->assertJsonValidationErrors('days');
    $role->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
});

test('invite acceptance uses issued email invites and separates partial group link redemption', function () {
    $make = fn ($email) => EarlyAccessInvitation::create(['email' => $email, 'role' => 'candidate']);
    $make('waiting@example.org');
    $accepted = $make('invited@example.org');
    $accepted->issue(7);
    $accepted->redeem();
    $revoked = $make('revoked@example.org');
    $revoked->issue(7);
    $revoked->close('revoked');
    $make('demo@carbizjobs.invalid')->issue(7);
    $group = $make(null);
    $group->issue(7, 8);
    $group->redeem();
    $group->redeem();
    $prior = $make('prior@example.org');
    $prior->issue(14);
    $prior->invited_at = now()->startOfDay()->subDays(6)->subSecond();
    $prior->save();

    $page = $this->actingAs($this->admin)->get($this->url.'?days=7')->assertOk()
        ->assertSee('25.0%')->assertSee('50.0%')->assertDontSee('invited@example.org')->assertDontSee($group->token_hash);
    expect($page->viewData('current'))->toMatchArray(['issued' => 2, 'accepted' => 1, 'seats' => 8, 'redeemed' => 2])
        ->and($page->viewData('previous'))->toMatchArray(['issued' => 1, 'accepted' => 0]);
});

test('candidate signup counts a same day form visit once without changing employer conversion counts', function () {
    $this->get(route('register'), ['Purpose' => 'prefetch']);
    $this->get(route('register'), ['User-Agent' => 'Googlebot']);
    $this->assertDatabaseCount('conversion_visits', 0);
    $this->get(route('register'))->assertOk();
    $this->get(route('register'))->assertOk();
    $this->post(route('register.store'), ['role' => 'candidate'])->assertSessionHasErrors('email');
    $this->assertDatabaseHas('conversion_visits', ['signup_completed_at' => null]);
    $this->post(route('register.store'), [
        'role' => 'candidate', 'email' => 'private@example.org', 'name' => 'Private signup',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();
    $visit = DB::table('conversion_visits')->sole();
    expect($visit->registration_at)->toBeNull()->and($visit->registered_at)->toBeNull()
        ->and((array) $visit)->not->toHaveKeys(['user_id', 'email', 'ip'])
        ->and((new LaunchAnalytics(7))->report()['current'])->toMatchArray(['opens' => 1, 'completions' => 1]);
});

test('first milestones and onboarding count each real signup once and never expose profile or applicant details', function () {
    $start = now()->subDays(3);
    $owner = User::factory()->create(['created_at' => $start])->assignRole('employer');
    $candidate = User::factory()->create(['created_at' => $start])->assignRole('candidate');
    User::factory()->unverified()->create(['onboarding_dismissed_at' => now()])->assignRole('candidate');
    User::factory()->create(['email' => 'test@carbizjobs.invalid'])->assignRole('candidate');
    $this->admin->assignRole('employer');
    CandidateProfile::forceCreate([
        'user_id' => $candidate->id, 'handle' => 'hidden-handle', 'display_name' => 'Private candidate',
        'headline' => 'Technician', 'intro' => 'Private information', 'specialties' => 'Repairs', 'dream_job' => 'Lead',
    ]);
    foreach ([8, 4] as $delay) {
        $company = Employer::factory()->active()->for($owner)->create();
        $listing = JobListing::factory()->remote()->for($company)->create(['first_published_at' => $start->copy()->addHours($delay)]);
        ApplicationSubmission::forceCreate([
            'job_listing_id' => $listing->id, 'user_id' => $candidate->id, 'owner_id' => $owner->id,
            'job_title' => 'Private role', 'company_name' => 'Private business', 'applicant' => ['name' => 'Private applicant'],
            'created_at' => $start->copy()->addHours($delay + 1),
        ]);
        $listing->delete();
    }
    JobListing::factory()->remote()->for($company)->create(['apply_url' => 'https://carbizjobs.invalid/sample', 'first_published_at' => $start]);
    $data = $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('4 hr')->assertSee('5 hr')
        ->assertDontSee('Private applicant')->assertDontSee('hidden-handle')->assertDontSee($candidate->email)
        ->assertDontSee('Private business')->viewData('current');
    expect($data['candidate'])->toMatchArray(['registrations' => 2, 'verified' => 1, 'onboarded' => 1, 'reached' => 1, 'seconds' => 18000])
        ->and($data['employer'])->toMatchArray(['registrations' => 1, 'onboarded' => 1, 'reached' => 1, 'seconds' => 14400]);
});

test('only successful human page views record one account day across visits and sessions', function () {
    $user = User::factory()->create()->assignRole('candidate');
    $this->get(route('home'))->assertOk();
    $this->actingAs($this->admin)->get(route('home'))->assertOk();
    $this->actingAs(User::factory()->create(['email' => 'demo@carbizjobs.invalid'])->assignRole('candidate'))->get(route('home'));
    $this->actingAs($user)->head(route('home'));
    $this->get(route('home'), ['Purpose' => 'prefetch']);
    $this->getJson(route('home'));
    $this->get($this->url)->assertForbidden();
    $this->assertDatabaseCount('launch_activity_days', 0);
    $this->get(route('home'))->assertOk();
    $this->get(route('dashboard'))->assertOk();
    $this->flushSession();
    $this->actingAs($user)->get(route('home'))->assertOk();
    $this->assertDatabaseCount('launch_activity_days', 1);
    $this->travel(1)->day();
    $this->get(route('home'))->assertOk();
    $this->assertDatabaseCount('launch_activity_days', 2);
    $user->delete();
    $this->assertDatabaseCount('launch_activity_days', 0);
});

test('retention uses exact completed UTC return dates and never treats missing history as inactivity', function () {
    $this->tracking->update(['first_seen_at' => now()->subDays(4)]);
    foreach ([7, 8, 9, 10, 11, 31] as $age) {
        $user = User::factory()->create(['created_at' => now()->subDays($age)])->assignRole('candidate');
        foreach (match ($age) {
            8 => [1, 2], 9 => [1], 31 => [1], default => []
        } as $days) {
            DB::table('launch_activity_days')->insert(['user_id' => $user->id, 'active_on' => now()->subDays($days)->toDateString()]);
        }
    }
    $page = $this->actingAs($this->admin)->get($this->url.'?days=7')->assertOk()->assertSee('partial coverage');
    expect($page->viewData('current')['candidate'])->toMatchArray([
        'active' => 3, 'days' => 4, 'repeat' => 1, 'eligible7' => 3, 'returned7' => 1, 'eligible30' => 1, 'returned30' => 1,
    ])->and($page->viewData('previous')['candidate']['active'])->toBeNull();
});

test('daily cleanup keeps exactly 180 UTC dates of account activity', function () {
    $user = User::factory()->create()->assignRole('candidate');
    foreach ([179, 180] as $days) {
        DB::table('launch_activity_days')->insert(['user_id' => $user->id, 'active_on' => now()->subDays($days)->toDateString()]);
    }
    collect(Schedule::events())->firstWhere('description', 'listing-events:prune')->run(app());
    expect(DB::table('launch_activity_days')->sole()->active_on)->toBe(now()->subDays(179)->toDateString());
});

test('launch digest only compares activity from the selected completed weeks', function () {
    $week = AdminDigest::latestWeek();
    $account = User::factory()->create(['created_at' => $week->subWeek()])->assignRole('employer');
    foreach ([$week->subDay(), $week, $week->addDays(6), $week->addWeek()] as $date) {
        DB::table('launch_activity_days')->insert(['user_id' => $account->id, 'active_on' => $date->toDateString()]);
    }
    $rows = (new AdminDigest($week))->report($this->admin)['sections']['Launch performance'];
    $metrics = collect($rows)->keyBy('label');
    expect($metrics['Active employers'])->toMatchArray(['value' => '1', 'prior' => '1', 'change' => '0'])
        ->and($metrics['Day 7 return rate']['value'])->toBe('100%')
        ->and($metrics['Avg. to first job']['value'])->toBe('—');
});
