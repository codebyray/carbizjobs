<?php

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PlanBilling;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-20 15:00:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->url = route('admin.analytics.conversions');
    $this->engage = route('pricing.engagement');
});

test('the conversions tab requires both billing and reporting permissions', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->url)->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.analytics', ['days' => 7]))->assertSee($this->url.'?days=7');
    $this->get($this->url)->assertOk()->assertSee('Employer conversions')->assertSee('Test billing')
        ->assertSee('No cancellation requests')->assertDontSee('NaN')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->getJson($this->url.'?days=14')->assertJsonValidationErrors('days');
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo('subscriptions.manage');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
    $this->get(route('admin.analytics'))->assertDontSee($this->url);
    $role->givePermissionTo('subscriptions.manage')->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
});

test('pricing actions and successful employer registrations count once per anonymous visit', function () {
    config(['promotions.subscriptions' => true, 'promotions.stripe_secret' => 'sk_test_fixture', 'promotions.webhook_secret' => 'whsec_fixture']);
    Notification::fake();
    $this->postJson($this->engage, ['action' => 'free'])->assertNoContent();
    $this->assertDatabaseCount('conversion_visits', 0);
    $this->get(route('pricing'))->assertOk()->assertSee('data-pricing-action="paid"', false)
        ->assertSee('data-pricing-action="free"', false)->assertSee($this->engage);
    $this->get(route('pricing'))->assertOk();
    foreach (['annual', 'annual', 'compare', 'paid', 'free'] as $action) {
        $this->postJson($this->engage, compact('action'))->assertNoContent();
    }
    $this->postJson($this->engage, ['action' => 'registered'])->assertJsonValidationErrors('action');
    $this->get(route('register', ['role' => 'employer']))->assertOk();
    $this->post(route('register.store'), ['role' => 'employer'])->assertSessionHasErrors('email');
    $this->assertDatabaseHas('conversion_visits', ['registered_at' => null]);
    $this->post(route('register.store'), [
        'name' => 'Private Employer', 'email' => 'private@example.com', 'role' => 'employer',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('conversion_visits', 1);
    $visit = DB::table('conversion_visits')->sole();
    expect((array) $visit)->not->toHaveKeys(['user_id', 'email', 'ip', 'session_id']);
    $this->flushSession();
    $report = $this->actingAs($this->admin)->get($this->url)->assertOk()->assertDontSee($visit->id)
        ->assertDontSee('Private Employer')->assertDontSee('private@example.com');
    expect($report->viewData('current'))->toMatchArray([
        'views' => 1, 'guests' => 1, 'clicks' => 1, 'annual' => 1, 'comparisons' => 1,
        'paid_clicks' => 1, 'free_clicks' => 1, 'opens' => 1, 'completions' => 1, 'pricing_signups' => 1, 'signups' => 1,
    ]);
});

test('head requests, crawlers, prefetches and admins are excluded and UTC midnight starts a new visit', function () {
    $this->head(route('pricing'));
    $this->get(route('pricing'), ['User-Agent' => 'Googlebot']);
    $this->get(route('pricing'), ['Purpose' => 'prefetch']);
    $this->assertDatabaseCount('conversion_visits', 0);
    $this->get(route('pricing'));
    $this->travel(1)->day();
    $this->postJson($this->engage, ['action' => 'annual'])->assertNoContent();
    $this->get(route('pricing'));
    $this->travel(1)->day();
    $this->actingAs($this->admin)->get(route('pricing'));
    $this->assertDatabaseCount('conversion_visits', 2);
    expect(DB::table('conversion_visits')->whereNotNull('annual_at')->count())->toBe(0);
});

test('onboarding counts owners once and retains first submission and publication after withdrawal or deletion', function () {
    $owner = User::factory()->create()->assignRole('employer');
    User::factory()->unverified()->create()->assignRole('employer');
    User::factory()->create(['email' => 'example@carbizjobs.invalid'])->assignRole('employer');
    User::factory()->create(['created_at' => now()->subDays(7)])->assignRole('employer');
    User::factory()->create()->assignRole('candidate');
    $company = Employer::factory()->active()->for($owner)->create();
    Employer::factory()->active()->for($owner)->create();
    $remote = ['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null];
    $listing = JobListing::factory()->state($remote)->for($company)->published()->create();
    $listing->delete();
    JobListing::factory()->state($remote)->for($company)->published()->create();
    $another = User::factory()->create()->assignRole('employer');
    $business = Employer::factory()->active()->for($another)->create();
    JobListing::factory()->state($remote)->for($business)->published()->create(['apply_url' => 'https://carbizjobs.invalid/demo']);
    $draft = JobListing::factory()->state($remote)->for($business)->create();
    $draft->forceFill(['submitted_at' => now()])->save();
    $draft->forceFill(['submitted_at' => null])->save();
    $report = $this->actingAs($this->admin)->get($this->url.'?days=7')->assertOk();
    expect($report->viewData('current'))->toMatchArray(['signups' => 3, 'verified' => 2, 'setup' => 2,
        'drafted' => 2, 'submitted' => 2, 'published' => 1])
        ->and($report->viewData('previous')['signups'])->toBe(1);
});

test('free to paid counts companies once and excludes grants, unpaid attempts, other billing modes and sample owners', function () {
    $pro = SubscriptionPlan::whereName('Pro')->sole();
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $other = Employer::factory()->active()->for($owner)->create();
    Employer::factory()->active()->for($owner)->create()->planGrants()->forceCreate([
        'starts_at' => now()->subDay(), 'subscription_plan_id' => $pro->id,
    ]);
    $demo = User::factory()->create(['email' => 'demo@carbizjobs.invalid'])->assignRole('employer');
    Employer::factory()->active()->for($demo)->create();
    foreach ([[$company, false, true], [$company, false, true], [$other, true, true], [$other, false, false]] as [$business, $live, $paid]) {
        PlanBilling::forceCreate([
            'employer_id' => $business->id, 'user_id' => $owner->id, 'plan_name' => 'Pro', 'subscription_plan_id' => $pro->id,
            'reference' => (string) Str::uuid(), 'interval' => 'month', 'amount_cents' => 2900, 'live' => $live,
            'checkout_expires_at' => now()->addHour(), 'paid_until' => $paid ? now()->addMonth() : null,
            'status' => $paid ? 'active' : 'checkout',
        ]);
    }
    $this->actingAs($this->admin);
    expect($this->get($this->url)->viewData('current'))->toMatchArray(['companies' => 2, 'converted' => 1]);
});
