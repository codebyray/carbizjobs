<?php

use App\Models\CandidateCertification;
use App\Models\CandidateProfile;
use App\Models\InterviewAnswer;
use App\Models\InterviewPractice;
use App\Models\InterviewQuestion;
use App\Models\PortfolioProject;
use App\Models\SkillEndorsement;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('candidate');
    $this->other = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->owner);
    $this->library = route('interviews.answers.index');
    $this->achievement = ['kind' => 'accomplishment', 'revision' => 0, 'title' => 'Restored fender',
        'competency' => 'technical', 'role' => 'automotive-technician', 'month' => '2025-02',
        'action' => 'Aligned the panel.', 'result' => 'Consistent gaps.'];
    $this->star = ['kind' => 'star', 'question' => 'How do you ensure quality?', 'situation' => 'A damaged panel.',
        'task' => 'Restore the original fit.', 'title' => 'Attention to detail', 'competency' => 'quality'] + $this->achievement;
});

test('candidates build independent STAR answers, filter examples and copy only the narrative', function () {
    $this->post($this->library, $this->achievement + ['user_id' => $this->other->id])->assertRedirect($this->library);
    $entry = InterviewAnswer::sole();
    expect($entry->user_id)->toBe($this->owner->id)
        ->and($entry->getRawOriginal('title'))->not->toContain('Restored')
        ->and($entry->getRawOriginal('details'))->not->toContain('Aligned');
    $this->get(route('interviews.answers.create', ['example' => $entry->id]))->assertOk()->assertSee('New STAR answer')
        ->assertSee('Aligned the panel.')->assertSee('Consistent gaps.');
    $this->post($this->library, $this->star)->assertRedirect($this->library);
    $star = InterviewAnswer::where('kind', 'star')->sole();
    $this->get($this->library.'?kind=star&role=automotive-technician')->assertOk()->assertSee('Attention to detail')->assertDontSee('Restored fender');
    $this->get($this->library.'?competency=technical')->assertOk()->assertSee('Restored fender')->assertDontSee('Attention to detail');
    $this->get($this->library.'?role=service-advisor')->assertSee('No entries match');
    $this->getJson(route('interviews.answers.choices'))->assertJsonCount(2)->assertDontSee('Aligned');
    $this->getJson(route('interviews.answers.text', $star))->assertHeader('Cache-Control', 'no-store, private')
        ->assertExactJson(['text' => "A damaged panel.\n\nRestore the original fit.\n\nAligned the panel.\n\nConsistent gaps."]);
    $this->delete(route('interviews.answers.destroy', $entry), ['revision' => 1])->assertRedirect($this->library);
    expect(InterviewAnswer::sole()->id)->toBe($star->id);
});

test('only current personal projects, credentials and skills can be linked and removing them preserves the story', function () {
    $profile = CandidateProfile::forceCreate(['user_id' => $this->owner->id, 'handle' => 'alex-park', 'display_name' => 'Alex Park',
        'headline' => 'Body technician', 'intro' => 'Collision repair', 'visibility' => 'private', 'skills' => 'Painting, Welding']);
    $project = PortfolioProject::forceCreate(['user_id' => $this->owner->id, 'title' => 'Panel alignment',
        'details' => ['description' => 'Shaped the panel.', 'skills' => ['Welding'], 'tools' => [], 'completed' => '2025-02', 'result' => 'Consistent gaps.']]);
    $certificate = CandidateCertification::forceCreate(['user_id' => $this->owner->id, 'name' => 'A5', 'kind' => 'ase', 'visibility' => 'private']);
    $links = ['portfolio_project_id' => $project->id, 'candidate_certification_id' => $certificate->id, 'skills' => [SkillEndorsement::keyFor('Welding')]];
    $url = route('interviews.answers.create', ['project' => $project->id]);
    $this->get(route('candidate.portfolio.index'))->assertOk()->assertSee($url);
    $this->get($url)->assertOk()->assertSee('New accomplishment')->assertSee('Shaped the panel.')->assertSee('Consistent gaps.')->assertSee('Welding');
    $this->post($this->library, $links + $this->achievement)->assertRedirect($this->library);
    $this->get($this->library)->assertOk()->assertSee('Panel alignment')->assertSee('Skills · Welding')->assertSee('#credential-'.$certificate->id);
    expect($project->refresh()->visibility)->toBe('private')->and($certificate->refresh()->visibility)->toBe('private');
    $this->actingAs($this->other)->get($url)->assertNotFound();
    foreach ($links as $key => $value) {
        $this->post($this->library, [$key => $value] + $this->star)->assertStatus(422)->assertDontSee('Panel alignment');
    }
    $profile->skills = 'Painting';
    $profile->save();
    $project->delete();
    $certificate->delete();
    $this->actingAs($this->owner)->get($this->library)->assertOk()->assertSee('Consistent gaps.')->assertDontSee('Skills · Welding')->assertDontSee('Panel alignment');
    expect(InterviewAnswer::sole()->portfolio_project_id)->toBeNull()->and(InterviewAnswer::sole()->candidate_certification_id)->toBeNull();
});

test('only the owner can open, change, reuse or remove an example', function () {
    $this->post($this->library, $this->achievement)->assertRedirect();
    $answer = InterviewAnswer::sole();
    $this->actingAs($this->other)->get($this->library)->assertOk()->assertDontSee('Restored fender');
    $this->getJson(route('interviews.answers.choices'))->assertExactJson([]);
    $this->get(route('interviews.answers.edit', $answer))->assertNotFound();
    $this->get(route('interviews.answers.create', ['example' => $answer->id]))->assertNotFound();
    $this->getJson(route('interviews.answers.text', $answer))->assertNotFound();
    $this->put(route('interviews.answers.update', $answer), ['revision' => 1] + $this->achievement)->assertNotFound();
    $this->delete(route('interviews.answers.destroy', $answer), ['revision' => 1])->assertNotFound();
    foreach (['admin', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get($this->library)->assertForbidden();
        $this->getJson(route('interviews.answers.text', $answer))->assertForbidden();
        $this->post($this->library, $this->star)->assertForbidden();
    }
    expect(InterviewAnswer::sole()->revision)->toBe(1);
});

test('incomplete and stale drafts never overwrite private examples or flash answers to other pages', function () {
    foreach (['task' => '', 'situation' => '', 'action' => '', 'result' => '', 'role' => 'invalid', 'competency' => 'invalid', 'month' => '2099-01'] as $key => $value) {
        $this->post($this->library, [$key => $value] + $this->star)->assertStatus(422)->assertSee('Attention to detail')->assertSessionMissing('_old_input');
    }
    $this->post($this->library, $this->star)->assertRedirect();
    $answer = InterviewAnswer::sole();
    $url = route('interviews.answers.update', $answer);
    $this->get(route('interviews.answers.edit', $answer))->assertOk()->assertSee('Aligned the panel.');
    $this->put($url, ['revision' => 1] + $this->achievement)->assertStatus(422);
    $this->put($url, ['revision' => 1, 'title' => 'Updated story'] + $this->star)->assertRedirect();
    $this->put($url, ['revision' => 1] + $this->star)->assertStatus(409)->assertSee('Another tab');
    $this->delete($url, ['revision' => 1])->assertSessionHasErrors('revision');
    expect($answer->refresh()->title)->toBe('Updated story')->and($answer->revision)->toBe(2);
});

test('a completed practice question and personal response can guide a new answer without copying self assessments', function () {
    $question = InterviewQuestion::where('role', 'service-advisor')->where('topic', 'technical')->sole();
    $this->post(route('interviews.practice.index'), ['role' => 'service-advisor', 'question' => $question->id])->assertRedirect();
    $practice = InterviewPractice::sole();
    $url = route('interviews.answers.create', ['practice' => $practice->id, 'position' => 0]);
    $this->get($url)->assertNotFound();
    $this->put(route('interviews.practice.answer', $practice), ['answer' => 'My private repair story', 'reflection' => 'More detail next time',
        'rating' => 'building', 'revision' => 1, 'action' => 'next'])->assertRedirect();
    $this->get($url)->assertOk()->assertSee('My private repair story')->assertSee($question->title)->assertDontSee('More detail next time');
    $this->actingAs($this->other)->get($url)->assertNotFound();
    expect(InterviewAnswer::count())->toBe(0);
});
