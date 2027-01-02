<?php

use App\Jobs\DeliverNotice;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\EmployerFaq;
use App\Models\EmployerQuestion;
use App\Models\JobListing;
use App\Models\MessageReport;
use App\Models\PrivateMessage;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Services\PortalInbox;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->freezeSecond();
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create(['name' => 'Alex Rivera'])->assignRole('candidate');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create(['title' => 'Parts Manager', 'first_published_at' => now()]);
    $this->ask = route('messages.questions.create', [$this->company->profile_slug, $this->job->id]);
    $this->general = route('messages.questions.create', $this->company->profile_slug);
    $this->prepare = function ($url) {
        $recipient = $this->actingAs($this->candidate)->get($url)->assertOk()->viewData('recipient');

        return ['recipient' => $recipient, 'topic' => 'pay', 'question_body' => 'Are forty hours guaranteed?', 'client_id' => (string) Str::uuid()];
    };
    $this->start = function () {
        $data = ($this->prepare)($this->ask);
        $this->post($this->ask, $data)->assertSessionHasNoErrors()->assertRedirect();
        $this->question = EmployerQuestion::sole();
        $this->url = route('messages.questions.show', $this->question);

        return $data;
    };
    $this->reply = ['body' => 'We guarantee 36 hours.', 'client_id' => (string) Str::uuid()];
});

test('an owner can start a public FAQ with only a generic topic from a private question', function () {
    $data = ($this->start)();
    $create = route('employer.companies.faqs.create', [$this->company, 'topic' => 'pay']);
    $this->get($this->url)->assertDontSee($create);
    $this->actingAs($this->owner)->get($this->url)->assertOk()->assertSee($create);
    $this->get($create)->assertOk()->assertSee(EmployerFaq::TEMPLATES['pay'])
        ->assertDontSee($data['question_body'])->assertDontSee($this->candidate->name)->assertDontSee($this->candidate->email);
    $this->post(route('employer.companies.faqs.store', $this->company), [
        'question' => 'How does pay work?', 'answer' => 'Technicians earn a base hourly rate.',
        'topic' => 'pay', 'site' => 'company', 'visibility' => 'published',
        'question_body' => $data['question_body'], 'candidate_id' => $this->candidate->id,
    ])->assertSessionHasNoErrors();
    $this->get($this->company->publicUrl())->assertSee('Technicians earn a base hourly rate.')
        ->assertDontSee($data['question_body'])->assertDontSee($this->candidate->name);
    expect($this->question->refresh()->answered_at)->toBeNull();
});

test('a candidate can ask privately without granting recruiting access or exposing identity', function () {
    $this->get($this->ask)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->get($this->ask)->assertForbidden();
    $this->actingAs($this->candidate)->get($this->job->publicUrl())->assertOk()->assertSee($this->ask);
    $this->get($this->company->publicUrl())->assertOk()->assertSee($this->general);
    $data = ($this->start)();
    $this->post($this->ask, $data)->assertRedirect($this->url);
    $this->post($this->ask, $data + ['share_name' => '1'])->assertSessionHasErrors('question_body');
    expect(PrivateMessage::sole()->contact_request_id)->toBeNull()
        ->and(DB::table('private_messages')->value('body'))->not->toContain('forty hours')
        ->and($this->question->shared_name)->toBeNull()
        ->and(ContactRequest::count())->toBe(0)
        ->and(CandidateProfile::count())->toBe(0)
        ->and(PortalInbox::unreadThreads($this->owner))->toBe(1);
    $notice = $this->owner->inbox()->sole();
    expect(json_encode($notice->data))->not->toContain('forty hours', 'Alex Rivera', $this->candidate->email)
        ->and(route($notice->data['route'], $notice->data['parameters']))->toBe($this->url);
    (new DeliverNotice($notice->id))->handle();
    Notification::assertSentTo($this->owner, PortalNotice::class);

    $this->actingAs($this->owner);
    foreach ([$this->url, route('messages.index'), route('messages.index', ['folder' => 'questions'])] as $url) {
        $this->get($url)->assertOk()->assertSee('Private candidate')->assertSee('Parts Manager')->assertSee('Awaiting reply')
            ->assertDontSee('Alex Rivera')->assertDontSee($this->candidate->email)->assertDontSee('View candidate profile');
    }
    $this->getJson($this->url.'?after=0')->assertOk()->assertDontSee('Alex Rivera')->assertSee('forty hours');
    $this->postJson(route('messages.questions.read', $this->question), ['through' => PrivateMessage::sole()->id])->assertOk();
    expect($notice->refresh()->read_at)->not->toBeNull()->and(PortalInbox::unreadThreads($this->owner))->toBe(0);
});

test('a name is shared only for the selected question and tracked answers survive follow ups', function () {
    $data = ($this->prepare)($this->general);
    $this->post($this->general, $data + ['share_name' => '1'])->assertSessionHasNoErrors();
    $thread = EmployerQuestion::sole();
    $url = route('messages.questions.show', $thread);
    expect($thread->job_listing_id)->toBeNull()->and(DB::table('employer_questions')->value('shared_name'))->not->toContain('Alex');
    $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Alex Rivera')->assertDontSee($this->candidate->email);
    $this->postJson($url, $this->reply)->assertCreated();
    $this->postJson($url, $this->reply)->assertCreated();
    expect($thread->refresh()->first_answered_at->equalTo(now()))->toBeTrue()->and($thread->messages()->count())->toBe(2);
    $this->actingAs($this->candidate)->get($url)->assertSee('Answered')->assertSee('36 hours');
    expect($this->candidate->inbox()->sole()->data['title'])->toBe('Employer replied to your question');
    $this->travel(5)->minutes();
    $this->postJson($url, ['body' => 'Even in winter?', 'client_id' => (string) Str::uuid()])->assertCreated();
    expect($thread->refresh()->answered_at)->toBeNull()->and($thread->first_answered_at->equalTo(now()->subMinutes(5)))->toBeTrue();
    $this->getJson($url.'?after=0')->assertJsonPath('question_status', 'Follow-up pending');
    $this->patch($url, ['action' => 'archive'])->assertRedirect();
    $this->get(route('messages.index', ['folder' => 'archived']))->assertSee('Even in winter?');
    $this->actingAs($this->owner)->postJson($url, ['body' => 'Yes', 'client_id' => (string) Str::uuid()])->assertCreated();
    $this->actingAs($this->candidate)->get(route('messages.index'))->assertSee('Answered');
    $this->patch($url, ['action' => 'end'])->assertRedirect();
    $this->actingAs($this->owner)->get($url)->assertNotFound();
});

test('only live attributed jobs at the displayed company and current owner can receive questions', function () {
    $data = ($this->prepare)($this->ask);
    $other = Employer::factory()->active()->for($this->owner)->create(['keep_careers_live' => true]);
    $this->get(route('messages.questions.create', [$other->profile_slug, $this->job->id]))->assertNotFound();
    $this->post($this->general, $data)->assertSessionHasErrors('recipient');
    $this->post($this->ask, array_replace($data, ['topic' => 'bad', 'question_body' => ' ', 'share_name' => 'yes']))
        ->assertSessionHasErrors(['topic', 'question_body', 'share_name']);
    $replacement = User::factory()->create()->assignRole('employer');
    $this->company->forceFill(['user_id' => $replacement->id, 'keep_careers_live' => true])->save();
    $this->post($this->ask, $data)->assertSessionHasErrors('recipient');
    $this->job->forceFill(['is_confidential' => true])->save();
    $this->get($this->job->publicUrl())->assertDontSee('Ask an employer');
    $this->post($this->ask, $data)->assertNotFound();
    $this->job->forceFill(['is_confidential' => false])->save();
    $this->travelTo($this->job->expires_at);
    $this->post($this->ask, $data)->assertNotFound();
    expect(EmployerQuestion::count())->toBe(0);
});

test('unrelated users and new owners cannot access questions or receive stale alerts', function () {
    ($this->start)();
    $notice = $this->owner->inbox()->sole();
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->get($this->url)->assertNotFound();
    $this->postJson($this->url, $this->reply)->assertNotFound();
    $this->get(route('messages.index'))->assertDontSee('forty hours');
    $this->company->forceFill(['user_id' => $other->id])->save();
    foreach ([$this->owner, $other, $this->candidate] as $user) {
        $this->actingAs($user)->getJson($this->url.'?after=0')->assertNotFound();
        $this->postJson($this->url, $this->reply)->assertNotFound();
    }
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
});

test('question blocks apply to the account pair and only the blocker may lift them', function (string $side) {
    ($this->start)();
    $other = Employer::factory()->active()->for($this->owner)->create(['keep_careers_live' => true]);
    $next = route('messages.questions.create', $other->profile_slug);
    $data = ($this->prepare)($next);
    $block = route('messages.questions.block', $this->question);
    $this->actingAs($this->{$side})->post($block)->assertRedirect(route('messages.questions.blocks'));
    $this->get(route('messages.questions.blocks'))->assertSee('Summit Motors');
    $this->actingAs($side === 'owner' ? $this->candidate : $this->owner)->delete($block)->assertNotFound();
    $this->actingAs($this->candidate)->get($next)->assertNotFound()->assertSee('Questions unavailable')->assertDontSee('forty hours');
    $this->post($next, $data)->assertNotFound();
    $this->actingAs($this->{$side})->delete($block)->assertRedirect();
    $this->actingAs($this->candidate)->get($this->url)->assertNotFound();
    $this->post($next, $data)->assertSessionHasNoErrors()->assertRedirect();
})->with(['candidate', 'owner']);

test('an existing contact block also cuts off employer questions', function () {
    ($this->start)();
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'alex-r', 'display_name' => 'Alex R', 'visibility' => 'private']);
    $contact = ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'introduction' => 'A separate contact request.']);
    $this->patch(route('candidate.contacts.respond', $contact), ['action' => 'block'])->assertRedirect();
    $this->get($this->general)->assertNotFound();
    $this->actingAs($this->owner)->get($this->url)->assertNotFound();
    expect($this->question->refresh()->closed_at)->not->toBeNull();
});

test('a question and a contact with the same id stay separate in previews, reads and reports', function () {
    ($this->start)();
    $questionMessage = PrivateMessage::sole();
    $profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'alex-r', 'display_name' => 'Alex R',
        'visibility' => 'employers', 'accepts_contact' => true,
    ]);
    $contact = ContactRequest::forceCreate([
        'id' => $this->question->id, 'candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'introduction' => 'Separate recruiting conversation.',
    ]);
    $this->postJson(route('messages.store', $contact), ['body' => 'Here is my resume.', 'client_id' => (string) Str::uuid()])->assertCreated();
    $this->actingAs($this->owner)->get(route('messages.index'))->assertSee('forty hours')->assertSee('Here is my resume.');
    $this->get(route('messages.index', ['folder' => 'questions']))->assertSee('Private candidate')->assertDontSee('Alex R')->assertDontSee('my resume');
    $this->postJson(route('messages.reports.store', [$contact, $questionMessage]), ['reason' => 'spam'])->assertNotFound();
    $this->postJson(route('messages.questions.read', $this->question), ['through' => $questionMessage->id])->assertOk();
    expect(PortalInbox::unreadThreads($this->owner))->toBe(1)
        ->and($this->owner->inbox()->whereNull('read_at')->sole()->data['route'])->toBe('messages.show');
    $this->patch($this->url, ['action' => 'end'])->assertRedirect();
    $this->get(route('messages.show', $contact))->assertOk()->assertSee('my resume');
});

test('only a recipient can report an answer and confirmation closes the exact question', function () {
    ($this->start)();
    $this->actingAs($this->owner)->postJson($this->url, $this->reply)->assertCreated();
    $report = route('messages.questions.reports.store', [$this->question, PrivateMessage::latest('id')->first()]);
    $this->postJson($report, ['reason' => 'spam'])->assertNotFound();
    $this->actingAs($this->candidate)->postJson($report, ['reason' => 'spam'])->assertCreated();
    $case = MessageReport::sole();
    expect($case->evidence)->toBe($this->reply['body']);
    $admin = User::factory()->create()->assignRole('admin');
    $this->actingAs($admin)->patch(route('admin.message-reports.resolve', $case), ['action' => 'pause', 'note' => 'Repeated spam confirmed.'])->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->get($this->url)->assertNotFound();
    $this->get($this->general)->assertNotFound();
});
