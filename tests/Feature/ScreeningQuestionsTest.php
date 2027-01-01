<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->other = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->questions = [
        ['prompt' => 'Can you work Saturdays?', 'type' => 'yes_no', 'required' => true, 'choices' => []],
        ['prompt' => 'Preferred shift?', 'type' => 'choice', 'required' => false, 'choices' => ['Morning', 'Afternoon']],
        ['prompt' => 'Years in service?', 'type' => 'number', 'required' => true, 'choices' => []],
    ];
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'link_type' => LinkType::OnSite, 'application_questions' => $this->questions,
    ]);
    $this->apply = route('candidate.submissions.store', $this->job);
    $this->data = ['version' => $this->job->applicationVersion($this->candidate), 'experience' => 'Customer service',
        'consent' => '1', 'published_at' => $this->job->published_at->timestamp];
    $this->library = route('employer.templates.questions.index');
    $this->fields = $this->job->only('title', 'job_category_id', 'employment_type_id', 'employer_id')
        + ['workplace' => 'remote', 'link_type' => 'onsite'];
    $this->actingAs($this->owner);
});

test('the library supports automotive sets and private copies with owner-only changes', function () {
    $this->get($this->library)->assertOk()->assertSee('Automotive starter sets');
    $this->get($this->library.'/create?listing='.$this->job->id)->assertOk()->assertSee('Preferred shift?');
    foreach (config('screening') as $name => $questions) {
        $this->post($this->library, ['name' => $name, 'application_questions' => $questions])->assertSessionHasNoErrors();
    }
    $input = ['name' => 'Weekend shop', 'application_questions' => $this->questions];
    $this->post($this->library, $input)->assertRedirect($this->library)->assertSessionHas('notice');
    $set = $this->owner->screeningSets()->where('name', 'Weekend shop')->sole();
    $this->post($this->library, $input)->assertSessionHasErrors('name');
    $url = route('employer.templates.questions.update', $set);
    $this->get(route('employer.listings.create'))->assertOk()->assertSee('Weekend shop');
    $this->actingAs($this->other)->get($this->library)->assertDontSee('Weekend shop');
    $this->get($url.'/edit')->assertNotFound();
    $this->put($url, $input)->assertNotFound();
    $this->delete($url)->assertNotFound();
    $this->get($this->library.'/create?listing='.$this->job->id)->assertForbidden();
    $this->actingAs($this->candidate)->get($this->library)->assertForbidden();
    $this->post($this->library, $input)->assertForbidden();
    $this->actingAs($this->owner)->put($url, ['name' => 'New set', 'application_questions' => [$this->questions[1]]])->assertSessionHasNoErrors();
    expect($set->fresh()->questions)->toHaveCount(1);
    $this->delete($url)->assertRedirect($this->library);
    expect($set->fresh())->toBeNull()->and($this->job->fresh()->screeningQuestions())->toHaveCount(3);
});

test('typed prompts are copied into a job and stripped for external application links', function () {
    $questions = $this->questions;
    $questions[1]['choices'] = " Morning \r\nAfternoon ";
    $this->post(route('employer.listings.store'), $this->fields + ['application_questions' => $questions])->assertSessionHasNoErrors();
    $draft = JobListing::where('status', 'draft')->sole();
    expect($draft->screeningQuestions()[1]['choices'])->toBe(['Morning', 'Afternoon'])
        ->and($draft->screeningQuestions()[1]['required'])->toBeFalse();
    $this->get(route('employer.listings.show', $draft))->assertOk()->assertSee('Multiple choice')->assertSee('Morning · Afternoon')->assertSee('Save questions to library');
    $this->put(route('employer.listings.update', $draft), ['link_type' => 'apply', 'apply_url' => 'https://example.com/jobs/1',
        'application_questions' => $questions] + $this->fields)->assertSessionHasNoErrors();
    expect($draft->fresh()->application_questions)->toBeNull();
});

test('listing and library reject invalid types, duplicate prompts and invalid choice lists', function () {
    foreach ([
        [['type' => 'file'], 'type'], [['choices' => ['First']], 'choices'],
        [['choices' => ['Morning', ' MORNING ']], 'choices.0'], [['required' => 'maybe'], 'required'],
        [['prompt' => 'can you   work saturdays?'], 'prompt'], [['choices' => range(1, 9)], 'choices'],
    ] as [$invalid, $key]) {
        $questions = $this->questions;
        $questions[1] = $invalid + $questions[1];
        $input = ['application_questions' => $questions];
        $this->post($this->library, ['name' => 'Rejected'] + $input)->assertSessionHasErrors('application_questions.1.'.$key);
        $this->post(route('employer.listings.store'), $input + $this->fields)->assertSessionHasErrors('application_questions.1.'.$key);
    }
    $this->post($this->library, ['name' => 'Empty'])->assertSessionHasErrors('application_questions');
    expect($this->owner->screeningSets()->count())->toBe(0);
});

test('typed applications enforce the reviewed options and preserve omitted optional answers and zero', function () {
    $this->actingAs($this->candidate)->get($this->apply)->assertOk()->assertSee('Preferred shift?')->assertSee('Morning');
    foreach ([
        [['Maybe', 'Morning', '0'], 'answers.0'], [['Yes', 'Other', '0'], 'answers.1'],
        [['Yes', ['Morning'], '1'], 'answers.1'], [['No', null, '3.456'], 'answers.2'],
        [['Yes', '', '1e4'], 'answers.2'], [['No', 'Morning'], 'answers.2'],
        [['Yes', null, '1', 'unexpected'], 'answers'],
    ] as [$answers, $key]) {
        $this->post($this->apply, ['answers' => $answers] + $this->data)->assertSessionHasErrors($key);
    }
    $this->post($this->apply, ['answers' => [0 => 'No', 2 => '0']] + $this->data)->assertSessionHasNoErrors();
    $entry = ApplicationSubmission::sole();
    expect(array_column($entry->applicant['responses'], 'answer'))->toBe(['No', null, '0'])
        ->and($entry->getRawOriginal('applicant'))->not->toContain('Preferred shift?');
    $this->job->update(['application_questions' => ['Other prompt']]);
    $this->get(route('candidate.submissions.show', $entry))->assertSee('Not answered')->assertSee('Preferred shift?')->assertDontSee('Other prompt');
    $this->actingAs($this->owner)->get(route('employer.applicants.index'))->assertOk()->assertSee('Not answered');
});

test('a changed choice invalidates review and a fully optional written question may be skipped', function () {
    $this->actingAs($this->candidate);
    $questions = $this->questions;
    $questions[1]['choices'][] = 'Evening';
    $this->job->update(['application_questions' => $questions]);
    $this->post($this->apply, ['answers' => ['Yes', 'Morning', '2.5']] + $this->data)->assertSessionHasErrors('listing');
    $this->job->update(['application_questions' => [['prompt' => 'Which skills?', 'type' => 'text', 'required' => false]]]);
    $this->post($this->apply, ['version' => $this->job->applicationVersion($this->candidate)] + $this->data)->assertSessionHasNoErrors();
    expect(ApplicationSubmission::sole()->applicant['responses'][0]['answer'])->toBeNull();
});

test('inbox filters compare the same answer, respect access and never count unasked questions as skipped', function () {
    $entry = function ($name, $responses) {
        return ApplicationSubmission::forceCreate([
            'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => User::factory()->create()->assignRole('candidate')->id,
            'job_title' => $this->job->title, 'company_name' => $this->company->name,
            'applicant' => ['name' => $name, 'email' => 'test@example.com', 'responses' => $responses],
        ]);
    };
    $first = $entry('Alex Mechanic', [['question' => 'Years in service?', 'type' => 'number', 'answer' => '10.5'],
        ['question' => 'Preferred shift?', 'type' => 'choice', 'answer' => null]]);
    $entry('Blair Mechanic', [['question' => 'Years in service?', 'type' => 'number', 'answer' => '2'],
        ['question' => 'Preferred shift?', 'type' => 'choice', 'answer' => 'Morning']]);
    $third = $entry('Chris Mechanic', [['question' => 'Other?', 'answer' => '12']]);
    $filter = fn ($data) => $this->get(route('employer.applicants.index', $data))->assertOk();
    $min = ['match' => 'min', 'answer' => '3'];
    $filter($min)->assertSee('Alex Mechanic')->assertDontSee('Blair Mechanic')->assertDontSee('Chris Mechanic');
    $filter(['question' => 'Shift', 'match' => 'skipped'])->assertSee('Alex Mechanic')->assertDontSee('Blair Mechanic')->assertDontSee('Chris Mechanic');
    $filter(['question' => 'Years', 'answer' => 'Morning'])->assertDontSee('Blair Mechanic');
    $filter(['match' => 'equals', 'answer' => 'morning'])->assertSee('Blair Mechanic')->assertDontSee('Alex Mechanic');
    $filter(['match' => 'max', 'answer' => '2'])->assertSee('Blair Mechanic')->assertDontSee('Alex Mechanic');
    $filter(['answer' => '12'])->assertSee('Chris Mechanic');
    foreach ([$first, $third] as $submission) {
        $this->postJson(route('employer.applicants.compare.update'), ['add' => 'application-'.$submission->id])->assertOk();
    }
    $this->get(route('employer.applicants.compare'))->assertOk()->assertSeeInOrder(['Preferred shift?', 'Not answered', 'Not asked']);
    $this->postJson(route('employer.applicants.compare.update'), ['clear' => 1])->assertOk();
    $this->actingAs($this->other);
    $filter($min)->assertDontSee('Alex Mechanic')->assertDontSee('Years in service?');
    $this->actingAs($this->owner);
    $first->forceFill(['withdrawn_at' => now()])->save();
    $filter($min)->assertDontSee('Alex Mechanic');
});
