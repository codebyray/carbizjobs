<?php

use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\MarketingCampaign;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Illuminate\Support\Facades\DB;

test('staff can record campaign spend with confirmation and inspect growth on mobile', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    $campaign = MarketingCampaign::create(['name' => 'Dealership outreach', 'slug' => 'outreach']);
    $link = $campaign->links()->create(['source' => 'linkedin', 'medium' => 'paid', 'destination' => 'employers']);
    DB::table('marketing_visits')->insert([
        'source' => 'linkedin', 'medium' => 'paid', 'campaign_link_id' => $link->id,
        'visit_key' => str_repeat('a', 64), 'created_at' => now(), 'registered_at' => now(), 'role' => 'employer',
    ]);

    visit(route('admin.analytics.campaigns', ['campaign' => $campaign->id], absolute: false))->on()->mobile()
        ->fill('amount', '124.75')
        ->press('Save spend')
        ->assertSee('This replaces any previous entry')
        ->click('dialog[open] footer .primary')
        ->assertSee('Campaign spend saved.')
        ->click('.report-tabs summary')
        ->click('.report-options a[href*="analytics/growth"]')
        ->assertSee('Growth analytics')
        ->assertSee('linkedin / paid')
        ->assertSee('$124.75')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.analytics-period a[href*="days=7"]')
        ->assertQueryStringHas('days', '7')
        ->assertNoJavaScriptErrors();
});

test('the desktop growth chart compares job sources and links to regional openings', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    DB::table('search_daily_totals')->insert([
        'state_code' => 'CA', 'city' => '', 'day' => now()->toDateString(), 'category' => '', 'department' => '',
        'searches' => 45, 'no_results' => 12, 'limited' => 9, 'matches' => 108,
    ]);
    $company = Employer::factory()->active()->create();
    foreach ([6, 5, 5, 3, 2, 1, 0] as $days) {
        JobListing::factory()->published()->for($company)->create(['first_published_at' => now()->subDays($days)]);
        ExternalJob::factory()->create(['created_at' => now()->subDays(6 - $days)]);
    }
    $campaign = MarketingCampaign::create(['name' => 'Dealership outreach', 'slug' => 'outreach']);
    $link = $campaign->links()->create(['source' => 'linkedin', 'medium' => 'paid', 'destination' => 'employers']);
    DB::table('campaign_spend')->insert(['marketing_campaign_id' => $campaign->id, 'day' => now()->subDays(6)->toDateString(), 'amount_cents' => 17500]);
    foreach (range(1, 20) as $i) {
        DB::table('marketing_visits')->insert([
            'source' => $i <= 12 ? 'linkedin' : 'google', 'medium' => $i <= 12 ? 'paid' : 'organic',
            'campaign_link_id' => $i <= 12 ? $link->id : null, 'visit_key' => hash('sha256', (string) $i),
            'created_at' => now()->subDays(6), 'registered_at' => $i % 4 === 1 ? now()->subDays(5) : null,
            'role' => $i % 4 === 1 ? ($i <= 12 ? 'employer' : 'candidate') : null, 'user_id' => $i === 1 ? $company->user_id : null,
        ]);
    }

    visit(route('admin.analytics.growth', ['days' => 7], absolute: false))
        ->assertSee('Direct share 50.0%')
        ->assertSee('$58.33')
        ->assertScript('document.querySelectorAll(".activity-bars > span").length === 7')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('a[href$="/jobs/in/california"]')
        ->assertSee('Automotive jobs in California')
        ->assertNoJavaScriptErrors();
});
