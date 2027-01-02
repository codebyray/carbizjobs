<?php

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->shop = Employer::factory()->active()->for($this->owner)->create(['workplace_profile' => ['features' => ['lifts']]]);
    $this->job = JobListing::factory()->published()->remote()->for($this->shop)->create();
    $this->get(route('companies.index', ['features' => ['lifts']]))->assertOk();
});

test('owners can inspect daily discovery activity and switch to one position on mobile', function () {
    $this->actingAs($this->owner);
    visit('/analytics/distribution')->on()->mobile()
        ->click('.report-tabs summary')
        ->click('.report-options a[href*="analytics/discovery"]')
        ->assertSee('Vehicle lifts')->assertSee('Appearances by day')
        ->click('.recruiting-switch button:nth-child(3)')->assertSee('Job views by day')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->select('listing', (string) $this->job->id)->press('Filter')
        ->assertDontSee('Workplace interest')->assertSee('Opening activity and applications')
        ->click('.analytics-period a[href*="days=7"]')->assertQueryStringHas('days', '7')
        ->assertSelected('listing', (string) $this->job->id)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('administrators can see aggregated employer engagement and explore longer periods', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.analytics', absolute: false))->on()->mobile()
        ->click('.report-tabs summary')
        ->click('.report-options a[href*="analytics/discovery"]')->assertSee('Personalized matches')
        ->click('.analytics-period a[href*="days=90"]')->assertQueryStringHas('days', '90')
        ->assertSee('Vehicle lifts')->assertDontSee($this->shop->name)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
