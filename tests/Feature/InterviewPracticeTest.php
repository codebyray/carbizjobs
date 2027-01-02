<?php

use App\Enums\LinkType;
use App\Models\AdminAuditEvent;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\InterviewPractice;
use App\Models\InterviewQuestion;
use App\Models\JobListing;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->index = route('interviews.practice.index');
    $this->library = route('admin.interview-questions.index');
    $this->data = ['answer' => 'Private repair example', 'reflection' => 'More detail on scope', 'rating' => 'building', 'revision' => 1, 'action' => 'next'];
    $this->question = ['title' => 'Explain the diagnosis process.', 'guidance' => 'Include your diagnostic approach.',
        'role' => 'service-advisor', 'topic' => 'technical', 'published' => 0];
    $this->actingAs($this->candidate);
});

test('every active automotive role has targeted practice and mixed sessions cover all four topics', function () {
    foreach (array_keys(InterviewQuestion::roles()) as $role) {
        $questions = collect(InterviewQuestion::draw(InterviewQuestion::library($role, null), null));
        expect($questions->pluck('topic')->all())->toEqualCanonicalizing(array_keys(InterviewQuestion::TOPICS))
            ->and(InterviewQuestion::whereIn('id', $questions->pluck('id'))->where('role', $role)->count())->toBeGreaterThanOrEqual(2);
    }
    $this->get($this->index.'?role=automotive-technician')->assertOk()->assertSee('intermittent no-start')
        ->assertSee('Customer service')->assertDontSee('two similar parts');
    $this->post($this->index, ['role' => 'automotive-technician'])->assertSessionHasNoErrors();
    $practice = InterviewPractice::sole();
    expect($practice->questions)->toHaveCount(4);
    $url = route('interviews.practice.show', $practice);
    for ($revision = 1; $revision <= 4; $revision++) {
        $this->put($url, ['revision' => $revision] + $this->data)->assertRedirect($url)->assertSessionHasNoErrors();
    }
    $this->get($url)->assertOk()->assertSee('Practice complete')->assertSee('Private repair example')->assertSee('Getting there');
    expect($practice->refresh()->completed_at)->not->toBeNull()->and($practice->answered())->toBe(4);
    $this->put($url, ['revision' => 5] + $this->data)->assertStatus(409);
    $this->get($this->index)->assertOk()->assertSee('4 of 4 rated')->assertDontSee('Private repair example');
});

test('a candidate can save a rated draft, resume, finish and delete without sharing their work', function () {
    $question = InterviewQuestion::where('role', 'service-advisor')->where('topic', 'technical')->sole();
    $this->post($this->index, ['role' => 'service-advisor', 'question' => $question->id, 'user_id' => $this->owner->id])->assertSessionHasNoErrors();
    $practice = InterviewPractice::sole();
    $url = route('interviews.practice.show', $practice);
    expect($practice->user_id)->toBe($this->candidate->id)->and($practice->questions)->toHaveCount(1);
    $this->put($url, ['action' => 'draft'] + $this->data)->assertSessionHasNoErrors();
    $practice->refresh();
    expect($practice->answered())->toBe(0)->and($practice->completed_at)->toBeNull()
        ->and($practice->getRawOriginal('responses'))->not->toContain('Private repair example', 'More detail on scope', 'building')
        ->and($practice->toArray())->not->toHaveKeys(['responses', 'questions']);
    $page = $this->get($url)->assertOk()->assertSee('Private repair example')->assertSee('More detail on scope');
    expect($page->headers->get('Cache-Control'))->toContain('no-store');
    $this->put($url, ['answer' => 'Unsaved text'] + $this->data)->assertStatus(409)->assertSee('Unsaved text');
    $this->delete($url, ['revision' => 1])->assertSessionHasErrors('revision');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($url)->assertNotFound();
    $this->put($url, $this->data)->assertNotFound();
    $this->delete($url, ['revision' => 2])->assertNotFound();
    foreach ([$this->owner, $this->admin] as $viewer) {
        $this->actingAs($viewer)->get($this->index)->assertForbidden();
        $this->get($url)->assertForbidden();
        $this->post($this->index)->assertForbidden();
        $this->put($url, $this->data)->assertForbidden();
        $this->delete($url, ['revision' => 2])->assertForbidden();
    }
    $this->actingAs($this->candidate)->put($url, ['revision' => 2] + $this->data)->assertSessionHasNoErrors();
    $this->get($url)->assertOk()->assertSee('Practice complete');
    $this->delete($url, ['revision' => 3])->assertRedirect($this->index);
    expect(InterviewPractice::count())->toBe(0);
});

test('only the candidate with a scheduled interview can use it as a practice starting point', function () {
    $company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Private Autos']);
    $job = JobListing::factory()->remote()->published()->for($company)->create(['link_type' => LinkType::OnSite, 'is_confidential' => true]);
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'user_id' => $this->candidate->id, 'owner_id' => $this->owner->id,
        'job_title' => $job->title, 'company_name' => 'Confidential', 'applicant' => ['name' => 'Alex'],
        'invited_at' => now(), 'replied_at' => now(), 'interview_reply' => 'interested', 'invitation' => 'video',
    ]);
    $meeting = Interview::forceCreate([
        'application_submission_id' => $entry->id, 'job_listing_id' => $job->id, 'timezone' => 'America/Denver',
        'starts_at' => now()->addDay(), 'active_until' => now()->addDay()->addHour(), 'duration' => 60,
        'format' => 'video', 'location' => 'https://meet.example.com/private', 'slots' => [], 'status' => 'confirmed',
    ]);
    $params = ['interview' => $meeting->id];
    $path = route('interviews.practice.index', $params);
    $this->get(route('interviews.prepare', $meeting))->assertOk()->assertSee($path);
    $this->get($path)->assertOk()->assertViewHas('role', 'automotive-technician')->assertDontSee('Private Autos');
    $this->post($this->index, $params)->assertSessionHasNoErrors();
    $practice = InterviewPractice::sole();
    expect($practice->interview_id)->toBe($meeting->id)->and($practice->role_name)->toBe('Automotive Technician');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($path)->assertNotFound();
    $this->post($this->index, $params)->assertNotFound();
    $meeting->forceFill(['status' => 'cancelled'])->save();
    $this->actingAs($this->candidate)->get($path)->assertNotFound();
    $this->post($this->index, $params)->assertNotFound();
    $this->get(route('interviews.practice.show', $practice))->assertOk()->assertDontSee(route('interviews.prepare', $meeting));
});

test('practice validates topics, question membership, private answers and required assessments', function () {
    $this->post($this->index, ['role' => 'unknown', 'topic' => 'fake'])->assertSessionHasErrors(['role', 'topic']);
    $other = InterviewQuestion::where('role', 'diesel-technician')->firstOrFail();
    $this->post($this->index, ['role' => 'service-advisor', 'question' => $other->id])->assertSessionHasErrors('question');
    $this->post($this->index, ['topic' => 'customer'])->assertSessionHasNoErrors();
    $practice = InterviewPractice::sole();
    expect($practice->questions)->toHaveCount(3);
    $url = route('interviews.practice.show', $practice);
    $this->put($url, ['rating' => null] + $this->data)->assertSessionHasErrors('rating')->assertSessionMissing('_old_input');
    $this->put($url, ['rating' => 'hidden', 'answer' => str_repeat('x', 4001)] + $this->data)->assertSessionHasErrors(['rating', 'answer']);
    $this->put($url, ['action' => 'draft', 'rating' => null] + $this->data)->assertSessionHasNoErrors();
    expect($practice->refresh()->answered())->toBe(0);
});

test('staff can manage and audit the library without changing existing practice sessions', function () {
    foreach ([$this->owner, $this->candidate, User::factory()->create()->givePermissionTo('admin.access')] as $viewer) {
        $this->actingAs($viewer)->get($this->library)->assertForbidden();
        $this->post($this->library, $this->question)->assertForbidden();
    }
    $this->actingAs($this->admin)->get(route('admin.interview-questions.create'))->assertOk();
    $this->post($this->library, $this->question)->assertRedirect($this->library);
    $question = InterviewQuestion::where('title', $this->question['title'])->sole();
    $edit = route('admin.interview-questions.update', $question);
    $this->get($this->library.'?published=0')->assertOk()->assertSee($question->title)->assertDontSee('intermittent no-start');
    $this->get(route('admin.interview-questions.edit', $question))->assertOk()->assertSee($question->title);
    $selection = ['question' => $question->id, 'role' => 'service-advisor'];
    $this->actingAs($this->candidate)->post($this->index, $selection)->assertSessionHasErrors('question');
    $this->actingAs($this->admin)->put($edit, ['revision' => 1, 'published' => 1] + $this->question)->assertSessionHasNoErrors();
    $this->put($edit, ['revision' => 1] + $this->question)->assertSessionHasErrors('revision');
    $this->actingAs($this->candidate)->post($this->index, $selection)->assertSessionHasNoErrors();
    $url = route('interviews.practice.show', InterviewPractice::sole());
    $this->put($url, $this->data)->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->get(route('admin.audit.index', ['area' => 'Interview questions', 'q' => 'diagnosis process']))
        ->assertOk()->assertSee('Practice question updated')->assertDontSee('Private repair example');
    $this->delete($edit, ['revision' => 2])->assertRedirect($this->library);
    expect(AdminAuditEvent::where('action', 'question-delete')->sole()->outcome)->toBe('completed');
    $this->actingAs($this->candidate)->get($url)->assertOk()->assertSee($question->title)->assertSee($question->guidance);
    $this->post($this->index, $selection)->assertSessionHasErrors('question');
});
