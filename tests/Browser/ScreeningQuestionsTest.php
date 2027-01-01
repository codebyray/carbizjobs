<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner);
});

test('an employer can customize a starter, reuse it in a draft and save a separate copy', function () {
    $job = JobListing::factory()->remote()->for($this->company)->create(['link_type' => LinkType::OnSite]);
    visit('/job-templates')
        ->click('Question library')->click('New question set')
        ->fill('name', 'Weekend sales')
        ->select('.screening-editor select', '1')
        ->press('Add entire set')
        ->assertSee('Questions · 3 of 3')
        ->click('[aria-label="Remove question 3"]')
        ->click('[aria-label="Move question 2 up"]')
        ->fill('input[name="application_questions[0][prompt]"]', 'How do you follow up?')
        ->press('Save question set')
        ->assertSeeIn('.portal-toast', 'Question set saved.')
        ->assertSee('Weekend sales')->assertNoJavaScriptErrors();
    $set = $this->owner->screeningSets()->sole();
    expect($set->questions[0]['prompt'])->toBe('How do you follow up?')
        ->and($set->questions[1]['type'])->toBe('choice');
    visit('/jobs/'.$job->id.'/edit')
        ->click('Next · Location')->click('Next · Pay')->click('Next · Applications')
        ->select('.screening-editor select', (string) count(config('screening')))
        ->press('Add entire set')->assertSee('Questions · 2 of 3')
        ->press('Add question')
        ->fill('input[name="application_questions[2][prompt]"]', 'Can you work weekends?')
        ->select('select[name="application_questions[2][type]"]', 'yes_no')
        ->select('select[name="application_questions[2][required]"]', '0')
        ->click('Save draft & preview')
        ->assertSee('Can you work weekends?')->assertSee('Yes or no · Optional')
        ->assertSee('How do you follow up?')->click('Save questions to library')
        ->assertSee('Questions · 3 of 3')->assertNoJavaScriptErrors();
    expect($job->fresh()->application_questions)->toHaveCount(3)->and($set->fresh()->questions)->toHaveCount(2);
});

test('mobile candidates review, edit and submit the exact typed answers they chose', function () {
    $job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'link_type' => LinkType::OnSite,
        'application_questions' => [
            ['type' => 'number', 'prompt' => 'Years in sales?', 'required' => true],
            ['type' => 'choice', 'prompt' => 'Which shift?', 'required' => true, 'choices' => ['Morning', 'Afternoon']],
            ['type' => 'yes_no', 'prompt' => 'Can you work Saturdays?', 'required' => false],
        ],
    ]);
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/submitted-applications/apply/'.$job->id)->on()->mobile()
        ->fill('experience', 'Service advisor')->fill('#answer-0', '0')->select('#answer-1', 'Morning')
        ->press('Review application')->assertSee('Not answered')->assertSee('Morning')
        ->press('Edit')->select('#answer-1', 'Afternoon')->select('#answer-2', 'No')
        ->press('Review application')->assertSee('Afternoon')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->check('input[name="consent"]')->press('Submit application')
        ->assertSeeIn('.portal-toast', 'Application submitted.')->assertSee('Afternoon')->assertNoJavaScriptErrors();
    expect(array_column(ApplicationSubmission::sole()->applicant['responses'], 'answer'))->toBe(['0', 'Afternoon', 'No']);
});

test('an employer can filter submitted answers on mobile without widening the page', function () {
    $job = JobListing::factory()->published()->remote()->for($this->company)->create(['link_type' => LinkType::OnSite]);
    foreach (['Alex Applicant' => '2', 'Blair Applicant' => '6'] as $name => $answer) {
        $candidate = User::factory()->create()->assignRole('candidate');
        ApplicationSubmission::forceCreate([
            'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $candidate->id,
            'job_title' => $job->title, 'company_name' => $this->company->name,
            'applicant' => ['name' => $name, 'email' => $candidate->email,
                'responses' => [['question' => 'Years in sales?', 'type' => 'number', 'answer' => $answer]]],
        ]);
    }
    visit('/applicants')->on()->mobile()->click('More filters')->click('Filter by screening answers')
        ->fill('question', 'years')->select('select[name=match]', 'min')->fill('input[name=answer]', '4')
        ->press('.applicant-filters .primary')
        ->assertDontSee('Alex Applicant')->assertSee('Blair Applicant')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
