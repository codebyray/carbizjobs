<?php

use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner);
});

test('a starter can be customized and used in the guided job editor', function () {
    visit('/jobs/create')
        ->click('Browse templates')
        ->assertSee('Automotive starters')
        ->click('#starter-automotive-technician summary')
        ->assertSee('Qualifications')
        ->click('#starter-automotive-technician a:not(.primary)')
        ->fill('name', 'Shop technician')
        ->select('program_type', 'apprenticeship')
        ->fill('program_months', '12')
        ->fill('advancement_path', 'Advance to line technician')
        ->click('#automotive-details summary')
        ->fill('ase_certifications', 'A5, A6')
        ->fill('required_specialties', 'Diesel diagnostics')
        ->fill('preferred_equipment', 'Alignment rack')
        ->fill('experience_years', '0')
        ->fill('guaranteed_hours', '35')
        ->select('work_schedule', 'four_tens')
        ->select('weekends', 'none')
        ->select('pay_basis', 'flat_rate')
        ->select('paid_training', '1')
        ->select('mentorship', '1')
        ->select('relocation_assistance', '0')
        ->fill('sign_on_bonus', '2500')
        ->press('Tool allowance')
        ->assertScript('document.querySelector("textarea[name=benefits]").value === "Tool allowance"')
        ->press('Save template')
        ->assertSeeIn('.portal-toast', 'Job template saved')
        ->click('.listing-line summary')
        ->assertSeeIn('.listing-line', 'Tool allowance')
        ->click('.listing-line a.primary')
        ->assertSee('From Shop technician')
        ->assertScript('document.querySelector("#automotive-details").open')
        ->assertScript('document.querySelector("[name=ase_certifications]").value === "A5, A6"')
        ->assertScript('document.querySelector("[name=relocation_assistance]").value === "0"')
        ->click('Next · Location')
        ->select('workplace', 'remote')
        ->click('Next · Pay')
        ->click('Next · Applications')
        ->type('apply_url', 'https://example.com/jobs/service')
        ->click('Save draft & preview')
        ->assertSee('Listing preview')
        ->assertSee('Save as template')
        ->assertSee('No experience required')
        ->assertSee('12 months')->assertSee('Advance to line technician')
        ->assertSee('Required specialties')->assertSee('Diesel diagnostics')
        ->assertSee('Preferred equipment experience')->assertSee('Alignment rack')
        ->assertSee('Flat rate')
        ->assertSee('Four 10-hour days')
        ->assertSee('$2,500')
        ->assertNoJavaScriptErrors();

    $job = $this->company->jobListings()->sole();
    expect($job->status)->toBe(ListingStatus::Draft)
        ->and($job->benefits)->toBe('Tool allowance')
        ->and($job->title)->toBe('Automotive Technician');
});

test('using a starter directly keeps chosen benefits through a validation error', function () {
    visit('/job-templates')
        ->click('#starter-service-advisor a.primary')
        ->assertSee('From Service Advisor')
        ->assertScript('document.querySelector("textarea[name=benefits]").value === ""')
        ->press('Paid advisor training')
        ->press('Health coverage')
        ->click('Next · Location')
        ->select('workplace', 'remote')
        ->click('Next · Pay')
        ->click('Next · Applications')
        ->fill('apply_url', 'https://localhost/jobs')
        ->click('Save draft & preview')
        ->assertSee('Enter a public web address')
        ->assertSee('From Service Advisor')
        ->assertScript('document.querySelector("textarea[name=benefits]").value === "Paid advisor training\nHealth coverage"')
        ->assertNoJavaScriptErrors();

    $this->assertDatabaseCount('job_templates', 0);
    $this->assertDatabaseCount('job_listings', 0);
});

test('a phone user can preview a starter, save it and confirm removal', function () {
    visit('/job-templates')->on()->mobile()
        ->click('#starter-service-advisor summary')
        ->assertSee('Qualifications')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('#starter-service-advisor a:not(.primary)')
        ->click('#automotive-details summary')
        ->fill('vehicle_brands', 'Ford, Lincoln')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Save template')
        ->assertSeeIn('.portal-toast', 'Job template saved')
        ->press('Delete')
        ->assertSeeIn('dialog[open]', 'Service Advisor')
        ->click('dialog[open] footer button.primary')
        ->assertSeeIn('.portal-toast', 'Job template deleted')
        ->assertSee('Your private library is empty')
        ->assertNoJavaScriptErrors();

    $this->assertDatabaseCount('job_templates', 0);
});
