<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'title' => 'Diesel technician', 'workplace' => 'remote', 'city' => null, 'zip_code' => null,
        'state_code' => null, 'link_type' => LinkType::OnSite,
    ]);
    $candidate = User::factory()->create()->assignRole('candidate');
    ApplicationSubmission::forceCreate([
        'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $candidate->id,
        'job_title' => $this->job->title, 'company_name' => $this->company->name, 'created_at' => now()->subDays(8),
        'applicant' => ['name' => 'Casey Taylor', 'email' => $candidate->email, 'experience' => 'Three years', 'responses' => []],
    ]);
});

test('owners can follow overdue responses from the mobile action center to a position report', function () {
    $this->actingAs($this->owner);
    visit('/action-center')->on()->mobile()
        ->click('Responsiveness')->assertSee('Average time to review')->assertSee('End of period')
        ->assertDontSee('Casey Taylor')->assertSee('1 waiting 7+ days')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.analytics-period a[href*="days=7"]')
        ->assertQueryStringHas('days', '7')
        ->assertScript('document.querySelectorAll(".activity-bars > span").length === 7')
        ->click('.growth-choices button:last-child')->assertSee('Period totals')
        ->click('.billing-row')->assertQueryStringHas('company', (string) $this->company->id)
        ->assertSee('Positions by wait time')->click('.billing-row')
        ->assertQueryStringHas('listing', (string) $this->job->id)->assertQueryStringHas('days', '7')
        ->assertSee('Diesel technician')->click('Open action center')
        ->assertPathIs('/action-center')->assertNoJavaScriptErrors();
});

test('staff can inspect a company and change the period without losing their selection', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.analytics', absolute: false))->on()->mobile()
        ->click('.report-tabs summary')
        ->click('.report-options a[href*="analytics/responsiveness"]')->assertSee('Companies by wait time')->assertDontSee('Casey Taylor')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.billing-row')->click('.analytics-period a[href*="days=90"]')
        ->assertQueryStringHas('company', (string) $this->company->id)->assertSee('Summit Motors')
        ->click('← All companies')->assertQueryStringHas('days', '90')
        ->assertSee('Companies by wait time')->assertNoJavaScriptErrors();
});
