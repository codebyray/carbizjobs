<?php

use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobSource;
use App\Models\MarketingCampaign;
use App\Models\Referral;
use App\Models\ReferralLink;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Support\AuditLog;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2027-03-15 12:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->url = route('admin.analytics.growth', ['days' => 7]);
    $this->campaign = MarketingCampaign::create(['name' => 'Dealer leads', 'slug' => 'dealer-leads']);
    $this->link = $this->campaign->links()->create(['source' => 'linkedin', 'medium' => 'paid', 'destination' => 'employers']);
    $this->spend = route('admin.analytics.campaigns.spend', $this->campaign);
    $this->detail = route('admin.analytics.campaigns', ['campaign' => $this->campaign->id]);
    $this->visit = function (int $days, ?User $owner = null, array $values = []) {
        DB::table('marketing_visits')->insert($values + [
            'source' => 'linkedin', 'medium' => 'paid', 'campaign_link_id' => $this->link->id,
            'visit_key' => Str::random(64), 'created_at' => now()->subDays($days),
            'user_id' => $owner?->id, 'role' => $owner ? 'employer' : null,
            'registered_at' => $owner ? now()->subDays($days) : null,
        ]);
    };
});

test('growth access and spend permissions are independent and unknown costs stay unavailable', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->url)->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.analytics.growth'))->assertOk()->assertViewHas('days', 30)
        ->assertSee('No tracked visits')->assertViewHas('current', fn ($value) => $value['spend'] === null && $value['rate'] === null);
    $this->getJson(route('admin.analytics.growth', ['days' => 9]))->assertJsonValidationErrors('days');
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo('settings.manage');
    $this->actingAs($this->admin->fresh())->get($this->detail)->assertSee('Daily campaign spend')->assertDontSee('Save spend');
    $this->put($this->spend)->assertForbidden();
    $role->revokePermissionTo('subscriptions.manage');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertOk()->assertDontSee('Employer acquisition costs')
        ->assertViewMissing('campaignCosts')->assertViewHas('current', fn ($values) => ! array_key_exists('spend', $values));
    $this->get(route('admin.analytics.weekly'))->assertSee('Acquisition and referrals')->assertDontSee('Cost per employer signup');
    $this->get($this->detail)->assertDontSee('Daily campaign spend');
    expect(AuditLog::permittedActions($this->admin->fresh()))->not->toHaveKey('campaign-spend');
    $role->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
});

test('daily spend is exact, validated, replaceable and audited once per change', function () {
    $this->actingAs($this->admin);
    $date = ['day' => '2027-03-15'];
    foreach (['-10', '10.333', '1e2', '10000000', ''] as $amount) {
        $this->putJson($this->spend, ['amount' => $amount] + $date)->assertJsonValidationErrors('amount');
    }
    $this->putJson($this->spend, ['day' => '2027-03-16', 'amount' => '5'])->assertJsonValidationErrors('day');
    foreach (['10.1', '10.10', '0'] as $amount) {
        $this->put($this->spend, ['amount' => $amount] + $date)->assertSessionHasNoErrors()->assertSessionHas('notice');
    }
    $this->assertDatabaseCount('campaign_spend', 1);
    $this->get($this->detail)->assertSee('$0.00');
    $this->get($this->url)->assertViewHas('current', fn ($v) => $v['spend'] === 0 && $v['signupCost'] === null);
    $events = AdminAuditEvent::where('action', 'campaign-spend')->orderBy('id')->get();
    expect($events)->toHaveCount(2)
        ->and($events->last()->change_set['amount_cents'])->toBe([1010, 0]);
    $this->put($this->spend, ['remove' => '1'] + $date)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('campaign_spend', 0);
});

test('channel and cost comparisons count unique employers and include only visits on recorded campaign days', function () {
    $owner = User::factory()->create();
    $company = Employer::factory()->active()->for($owner)->create();
    JobListing::factory()->remote()->for($company)->count(2)->create(['first_published_at' => now()]);
    $other = $this->campaign->links()->create(['source' => 'google', 'medium' => 'paid', 'destination' => 'home']);
    ($this->visit)(0, $owner);
    ($this->visit)(0, User::factory()->create(), ['source' => 'google', 'campaign_link_id' => $other->id]);
    ($this->visit)(0);
    ($this->visit)(1, User::factory()->create());
    ($this->visit)(7, User::factory()->create());
    ($this->visit)(14);
    $this->actingAs($this->admin);
    foreach ([0 => '100.50', 2 => '30', 7 => '50'] as $days => $amount) {
        $this->put($this->spend, ['day' => now()->subDays($days)->toDateString(), 'amount' => $amount])->assertSessionHasNoErrors();
    }
    $this->get($this->url)->assertOk()->assertSee('$65.25')->assertSee('$130.50')->assertDontSee($owner->email)
        ->assertViewHas('current', fn ($v) => $v['visits'] === 4 && $v['rate'] == 75 && $v['employers'] === 3
            && $v['posts'] === 1 && $v['coveredEmployers'] === 2 && $v['coveredPosts'] === 1 && $v['spend'] === 13050)
        ->assertViewHas('previous', fn ($v) => $v['visits'] === 1 && $v['signupCost'] == 5000)
        ->assertViewHas('sources', fn ($rows) => $rows['linkedin / paid']['rate'] === 66.7 && $rows['google / paid']['visits'] === 1);
});

test('weekly growth closes Sunday UTC and excludes later signups, posts and spend', function () {
    $owner = User::factory()->create();
    ($this->visit)(1, $owner);
    ($this->visit)(1, User::factory()->create(), ['registered_at' => now()]);
    ($this->visit)(0);
    $company = Employer::factory()->active()->for($owner)->create();
    JobListing::factory()->remote()->for($company)->create(['first_published_at' => now()]);
    $this->actingAs($this->admin);
    foreach ([14, 15] as $day) {
        $this->put($this->spend, ['day' => "2027-03-$day", 'amount' => '40'])->assertSessionHasNoErrors();
    }
    $response = $this->get(route('admin.analytics.weekly'))->assertOk();
    $metrics = $response->viewData('sections')['Acquisition and referrals'];
    expect(array_column($metrics, 'value', 'label'))->toMatchArray([
        'Tracked visits' => '2', 'Visit to signup' => '50.0%', 'Employers posting' => '0',
        'Campaign spend' => '$40.00', 'Cost per employer signup' => '$40.00',
    ]);
});

test('referrals and credit activity follow event dates without revealing participants', function () {
    $owner = User::factory()->create();
    $link = ReferralLink::issue($owner, Employer::factory()->active()->for($owner)->create());
    $candidate = ReferralLink::issue(User::factory()->create(), null);
    Referral::forceCreate(['referral_link_id' => $candidate->id, 'status' => 'registered']);
    Referral::forceCreate(['referral_link_id' => $link->id, 'status' => 'pending']);
    Referral::forceCreate(['referral_link_id' => $link->id, 'status' => 'blocked']);
    $credit = Referral::forceCreate(['referral_link_id' => $link->id, 'status' => 'rewarded', 'qualified_at' => now(), 'created_at' => now()->subDays(9)]);
    JobOrder::forceCreate(['referral_id' => $credit->id, 'reference' => (string) Str::uuid(), 'type' => 'highlighted', 'amount_cents' => 0]);
    $this->actingAs($this->admin)->get($this->url)->assertOk()->assertDontSee($owner->email)->assertDontSee($link->code)
        ->assertViewHas('current', fn ($v) => $v['referredEmployers'] === 1 && $v['referredCandidates'] === 1 && $v['earned'] === 1 && $v['redeemed'] === 1)
        ->assertViewHas('previous', fn ($v) => $v['referredEmployers'] === 1 && $v['earned'] === 0);
});

test('state demand is thresholded and current market supply differs from first publications and imports', function () {
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'NY', 'name' => 'New York']]);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    JobListing::factory()->published()->create(['first_published_at' => now()->subDays(9)]);
    JobListing::factory()->published()->remote()->create();
    JobListing::factory()->published()->create(['apply_url' => 'https://carbizjobs.invalid/sample']);
    $source = JobSource::factory()->create(['is_enabled' => true]);
    ExternalJob::factory()->for($source, 'source')->create();
    ExternalJob::factory()->for($source, 'source')->create(['hidden_at' => now()]);
    foreach (['CA' => 10, 'NY' => 9] as $code => $count) {
        DB::table('search_daily_totals')->insert([
            'state_code' => $code, 'city' => '', 'day' => now()->toDateString(), 'category' => '', 'department' => '',
            'searches' => $count, 'no_results' => 3, 'limited' => 3, 'matches' => 18,
        ]);
    }
    $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('California')->assertDontSee('New York')
        ->assertViewHas('listings', fn ($v) => $v['direct'] === 1 && $v['previousDirect'] === 1 && $v['imported'] === 2 && round($v['share'], 1) === 33.3 && count($v['points']) === 7)
        ->assertViewHas('regions', fn ($regions) => $regions->sole()->direct === 1 && $regions->sole()->imported === 1
            && (int) $regions->sole()->limited_count === 6 && $regions->sole()->url === route('jobs.place', 'california'));
});
