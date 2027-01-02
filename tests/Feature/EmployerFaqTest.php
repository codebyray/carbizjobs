<?php

use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\EmployerFaq;
use App\Models\JobListing;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->site = 'abcdefghijklmnopqrstuvwx';
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Summit Motors', 'keep_careers_live' => true,
        'career_locations' => [['id' => $this->site, 'name' => 'East Garage', 'city' => 'Riverside', 'state' => 'CA', 'zip' => '92501']],
    ]);
    $this->index = route('employer.companies.faqs.index', $this->company);
    $this->url = $this->company->publicUrl();
    $this->data = [
        'site' => $this->site, 'topic' => 'training', 'question' => 'Is training paid?',
        'answer' => 'We cover ASE exams and study guides.', 'visibility' => 'published',
    ];
    $this->publish = function () {
        $this->actingAs($this->owner)->post($this->index, $this->data)->assertSessionHasNoErrors()->assertRedirect($this->index);
        $this->faq = EmployerFaq::sole();
        $this->edit = route('employer.companies.faqs.update', [$this->company, $this->faq]);
        $this->vote = route('companies.faqs.feedback', [$this->company->profile_slug, $this->faq]);
    };
});

test('owners can draft, publish, unpublish and delete plain text FAQs without a subscription', function () {
    $draft = ['visibility' => 'draft'] + $this->data;
    $this->actingAs($this->owner)->get($this->index)->assertOk()->assertSee('Create your first FAQ');
    $this->post($this->index, $draft)->assertSessionHasNoErrors()->assertRedirect($this->index);
    $entry = EmployerFaq::sole();
    $url = route('employer.companies.faqs.update', [$this->company, $entry]);
    $this->get($this->url)->assertOk()->assertDontSee('id="faqs"', false)->assertDontSee($draft['question']);
    $this->get($this->index)->assertSee('Draft')->assertSee($draft['answer']);
    $this->put($url, ['revision' => 1, 'answer' => '<b>Paid</b> training'] + $this->data)->assertSessionHasNoErrors();
    $this->get($this->url)->assertOk()->assertSee('&lt;b&gt;Paid&lt;/b&gt;', false)->assertSee('East Garage')->assertDontSee('data-faq-feedback', false);
    $this->put($url, ['revision' => 1] + $draft)->assertSessionHasErrors('revision');
    $this->delete($url, ['revision' => 1])->assertSessionHasErrors('revision');
    $this->put($url, ['revision' => 2] + $draft)->assertRedirect($this->index);
    $this->get($this->url)->assertDontSee($draft['question']);
    $this->delete($url, ['revision' => 3])->assertRedirect($this->index);
    expect(EmployerFaq::count())->toBe(0);
});

test('only the current owner of the specific company can manage an FAQ', function () {
    ($this->publish)();
    $other = Employer::factory()->active()->for($this->owner)->create(['keep_careers_live' => true]);
    $wrong = route('employer.companies.faqs.update', [$other, $this->faq]);
    $this->put($wrong, ['revision' => 1] + $this->data)->assertNotFound();
    $this->delete($wrong, ['revision' => 1])->assertNotFound();
    $this->get($other->publicUrl())->assertDontSee($this->data['answer']);
    $this->actingAs($this->candidate)->get($this->index)->assertForbidden();
    $new = User::factory()->create()->assignRole('employer');
    $this->actingAs($new)->get($this->index)->assertForbidden();
    $this->post($this->index, $this->data)->assertForbidden();
    $this->delete($this->edit, ['revision' => 1])->assertForbidden();
    $this->company->forceFill(['user_id' => $new->id])->save();
    $this->get($this->index)->assertOk()->assertDontSee($this->data['answer']);
    $this->get($this->url)->assertOk()->assertDontSee($this->data['answer']);
    $this->put($this->edit, ['revision' => 1] + $this->data)->assertNotFound();
    $this->company->forceFill(['status' => EmployerStatus::Suspended])->save();
    $this->get($this->index)->assertForbidden();
});

test('only valid locations and topics can be used and removed sites never become company-wide answers', function () {
    $this->actingAs($this->owner)->post($this->index, [
        'site' => 'unknown', 'topic' => 'fake', 'answer' => 'Email me at owner@example.com',
        'question' => 'Visit https://example.org',
    ])->assertSessionHasErrors(['site', 'topic', 'answer', 'question', 'visibility']);
    ($this->publish)();
    $this->company->forceFill(['career_locations' => null])->save();
    expect($this->faq->refresh()->published_at)->toBeNull();
    $this->get($this->index)->assertSee('Location removed');
    $this->get($this->url)->assertDontSee($this->data['answer']);
    $this->actingAs($this->candidate)->postJson($this->vote, ['revision' => 2, 'helpful' => false])->assertNotFound();
});

test('feedback is scoped to one reader and version, only the owner sees totals and edited answers start fresh', function () {
    ($this->publish)();
    $vote = ['revision' => 1, 'helpful' => true];
    $this->postJson($this->vote, $vote)->assertForbidden();
    $this->actingAs($this->candidate)->postJson($this->vote, $vote)->assertOk()->assertJson(['helpful' => true]);
    $this->postJson($this->vote, ['helpful' => false] + $vote)->assertOk()->assertJson(['helpful' => false]);
    $this->get($this->url)->assertSee('value="0" aria-pressed="true"', false)->assertDontSee('found this helpful');
    expect(DB::table('employer_faq_votes')->count())->toBe(1);
    $this->actingAs($this->owner)->get($this->index)->assertSee('0 of 1 found this helpful');
    $this->put($this->edit, ['revision' => 1, 'answer' => 'All ASE exams are reimbursed.'] + $this->data)->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->postJson($this->vote, $vote)->assertStatus(409);
    expect(DB::table('employer_faq_votes')->count())->toBe(0);
});

test('guest votes require a live public company, the correct slug and a published answer', function () {
    ($this->publish)();
    auth()->logout();
    $vote = ['revision' => 1, 'helpful' => 1];
    $other = Employer::factory()->active()->for($this->owner)->create(['keep_careers_live' => true]);
    $this->postJson(route('companies.faqs.feedback', [$other->profile_slug, $this->faq]), $vote)->assertNotFound();
    $this->postJson($this->vote, ['helpful' => 'maybe'] + $vote)->assertUnprocessable();
    $this->get($this->url)->assertOk();
    $this->withCredentials()->withCookie(config('session.cookie'), session()->getId());
    $this->post($this->vote, $vote)->assertRedirect($this->url.'#faqs');
    $this->get($this->url)->assertSee('value="1" aria-pressed="true"', false);
    $this->company->forceFill(['keep_careers_live' => false])->save();
    $this->get($this->url)->assertNotFound();
    $this->postJson($this->vote, $vote)->assertNotFound();
    $this->actingAs($this->owner)->get(route('employer.companies.preview', $this->company))
        ->assertOk()->assertSee($this->data['answer'])->assertDontSee('data-faq-feedback', false);
    $this->delete($this->edit, ['revision' => 1])->assertRedirect($this->index);
    expect(DB::table('employer_faq_votes')->count())->toBe(0);
});

test('a listing can point to answers only when the company is identified', function () {
    ($this->publish)();
    $job = JobListing::factory()->remote()->published()->for($this->company)->create();
    $this->actingAs($this->candidate)->get($job->publicUrl())->assertOk()->assertSee($this->url.'#faqs');
    $this->get(route('messages.questions.create', $this->company->profile_slug))->assertOk()->assertSee($this->url.'#faqs');
    $job->forceFill(['is_confidential' => true])->save();
    $this->get($job->publicUrl())->assertOk()->assertDontSee($this->url.'#faqs');
});
