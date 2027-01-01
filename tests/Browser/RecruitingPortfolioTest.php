<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PortfolioProject;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('mobile candidates can review and revise their project selection before applying', function () {
    $company = Employer::factory()->active()->for(User::factory()->create()->assignRole('employer'))->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create(['link_type' => LinkType::OnSite]);
    $person = User::factory()->create()->assignRole('candidate');
    CandidateProfile::forceCreate(['user_id' => $person->id, 'handle' => 'casey-ford', 'display_name' => 'Casey Ford', 'visibility' => 'employers']);
    foreach (['Brakes', 'Transmission', 'Suspension', 'Electrical'] as $title) {
        $projects[$title] = PortfolioProject::forceCreate(['user_id' => $person->id, 'title' => $title, 'visibility' => 'employers', 'details' => []]);
    }
    $checkbox = fn ($title) => 'input[name="projects[]"][value="'.$projects[$title]->selectionKey().'"]';
    $this->actingAs($person);
    $page = visit('/submitted-applications/apply/'.$job->id)->on()->mobile()
        ->fill('experience', 'Service technician')
        ->check($checkbox('Electrical'))->check($checkbox('Suspension'))->check($checkbox('Transmission'))
        ->assertScript('document.querySelectorAll("input[name=\"projects[]\"]:disabled").length === 1')
        ->press('Review application')->assertSee('Electrical')->assertDontSee('Brakes')
        ->press('Edit')->uncheck($checkbox('Electrical'))->check($checkbox('Brakes'))
        ->press('Review application')->assertSee('Brakes')->assertDontSee('Electrical')
        ->check('input[name="consent"]')->press('Submit application')
        ->assertSee('Linked projects')->assertSee('Brakes')->assertDontSee('Electrical')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
    expect(ApplicationSubmission::sole()->portfolioProjects()->count())->toBe(3);
    $page->click('form[action$="/portfolio/'.$projects['Brakes']->id.'"] button')->click('.account-dialog footer .primary')
        ->assertSee('Project removed from this application.')->assertDontSee('Brakes')->assertSee('Transmission');
    expect(ApplicationSubmission::sole()->portfolioProjects()->count())->toBe(2);
});

test('employers open a linked photo from the applicant inbox on mobile', function () {
    Storage::fake('local');
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    $job = JobListing::factory()->published()->remote()->for($company)->create(['link_type' => LinkType::OnSite]);
    $person = User::factory()->create()->assignRole('candidate');
    CandidateProfile::forceCreate(['user_id' => $person->id, 'handle' => 'sam-ford', 'display_name' => 'Sam Ford', 'visibility' => 'employers']);
    $project = PortfolioProject::forceCreate(['user_id' => $person->id, 'title' => 'Axle restoration',
        'details' => ['description' => 'Replaced bearings', 'result' => null, 'skills' => [], 'tools' => [], 'completed' => null],
        'visibility' => 'employers', 'after_photo' => (string) Str::uuid()]);
    Storage::disk('local')->put($project->path($project->after_photo), UploadedFile::fake()->image('test.jpg', 250, 200)->get());
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $owner->id, 'user_id' => $person->id,
        'job_title' => $job->title, 'company_name' => $company->name,
        'applicant' => ['name' => 'Sam Ford', 'email' => $person->email, 'experience' => 'Service', 'responses' => []],
    ]);
    $entry->portfolioProjects()->attach($project);
    $this->actingAs($owner);
    visit('/applicants')->on()->mobile()->click('Sam Ford')->click('1 project')
        ->assertSee('Selected for this job')->assertSee('Replaced bearings')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('a[aria-label^="Enlarge after"]')->assertVisible('dialog.portfolio-viewer[open]')
        ->assertScript('document.querySelector(".portfolio-viewer img").naturalWidth === 250')
        ->click('[aria-label="Close photo"]')->assertMissing('dialog.portfolio-viewer[open]')->assertNoJavaScriptErrors();
});
