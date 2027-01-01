<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

test('mobile applicants can review and revise optional evidence before sending', function () {
    $company = Employer::factory()->active()->for(User::factory()->create()->assignRole('employer'))->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create([
        'link_type' => LinkType::OnSite, 'required_specialties' => ['Diesel diagnostics'],
        'preferred_equipment' => ['Alignment rack'], 'experience_years' => 0,
    ]);
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/submitted-applications/apply/'.$job->id)->on()->mobile()
        ->assertSee('Required qualifications')->assertSee('Preferred qualifications')
        ->fill('experience', 'Fleet service')
        ->select('#qualification-0', 'no')
        ->fill('input[name="qualifications[0][note]"]', 'Taking a course')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Review application')->assertSee('Taking a course')->assertSee('Not yet')
        ->press('Edit')->select('#qualification-0', 'yes')
        ->fill('input[name="qualifications[0][note]"]', 'Completed diesel training')
        ->press('Review application')->assertSee('Completed diesel training')->assertSee('No answer')
        ->check('input[name="consent"]')->press('Submit application')
        ->assertSeeIn('.portal-toast', 'Application submitted.')
        ->assertSee('Self-reported · Yes')->assertSee('Unknown · No answer')
        ->assertSee('Candidate example · Completed diesel training')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
    expect(ApplicationSubmission::sole()->applicant['qualifications'][0]['answer'])->toBe('yes');
});
