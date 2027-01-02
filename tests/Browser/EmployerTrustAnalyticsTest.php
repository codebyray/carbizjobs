<?php

use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Models\JobListing;
use App\Models\JobReport;
use App\Models\User;
use Illuminate\Support\Str;

test('staff can inspect employer trust on mobile and return to the verification queue', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    EmployerVerification::forceCreate([
        'owner_id' => $owner->id, 'employer_id' => $company->id, 'business_name' => $company->name,
        'status' => 'approved', 'method' => 'manual', 'submitted_at' => now()->subHours(3),
        'reviewed_at' => now(), 'expires_at' => now()->addYear(),
    ]);
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.verifications.index', absolute: false))->on()->mobile()
        ->click('Employer trust')->assertSee('Employer trust analytics')
        ->assertSee('100.0%')->assertSee('3 hr')->assertSee('Candidate engagement')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.analytics-period a[href*="days=7"]')
        ->assertQueryStringHas('days', '7')
        ->assertScript('document.querySelectorAll(".activity-bars > span").length === 7')
        ->click('.growth-choices button:last-child')
        ->assertScript('document.querySelector(".growth-choices button:last-child").getAttribute("aria-pressed") === "true"')
        ->assertNoJavaScriptErrors()->click('Review queue')->assertSee('Awaiting review');
});

test('a moderator can record a listing violation and see the finding in employer trust', function () {
    $company = Employer::factory()->active()->for(User::factory()->create()->assignRole('employer'))->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create();
    JobReport::forceCreate(['job_listing_id' => $job->id, 'report_key' => Str::random(64), 'reason' => 'scam']);
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.reports.index', absolute: false))
        ->press('Confirm employer violation')->assertSeeIn('#admin-confirm-title', 'Confirm employer violation')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('Report reviewed.')->assertNoJavaScriptErrors();
    visit(route('admin.analytics.employer-trust', absolute: false))
        ->assertSeeIn('.analytics-panels:last-child .revenue-rates > div:first-child dd:last-child', '1')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
});
