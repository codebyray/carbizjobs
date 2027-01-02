<?php

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

test('an owner can compare workforce periods for one opening on mobile', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create(['program_type' => 'apprenticeship']);
    $this->get($job->publicUrl('training'))->assertOk();
    $this->actingAs($owner);

    visit('/analytics/distribution')->on()->mobile()
        ->click('.report-tabs summary')
        ->click('.report-options a[href*="analytics/workforce"]')
        ->assertSee('Workforce development')->assertSee('Apprenticeships')->assertSee('School and training referrals')
        ->select('listing', (string) $job->id)->press('Filter')
        ->assertQueryStringHas('listing', (string) $job->id)
        ->click('.analytics-period a[href*="days=7"]')->assertQueryStringHas('days', '7')
        ->assertSelected('listing', (string) $job->id)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('platform reporting includes candidate progress on a narrow screen', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.analytics', absolute: false))->on()->mobile()
        ->click('.report-tabs summary')
        ->click('.report-options a[href*="analytics/workforce"]')->assertSee('Learning activity')->assertSee('Career and certification progress')
        ->click('.analytics-period a[href*="days=90"]')->assertQueryStringHas('days', '90')
        ->assertSee('Goals completed')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
