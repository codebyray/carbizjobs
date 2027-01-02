<?php

use App\Enums\LinkType;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\EmployerFaq;
use App\Models\Interview;
use App\Models\InterviewPreparation;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Notifications\PortalNotice;
use App\Services\RecruitingReminders;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Lakeside Motors', 'description' => 'Family owned since 1982',
        'career_locations' => [
            ['id' => 'east', 'name' => 'East service', 'city' => 'Moreno Valley', 'state' => 'CA', 'zip' => '92555',
                'workplace' => ['equipment_notes' => 'Four alignment racks']],
            ['id' => 'west', 'name' => 'West service', 'city' => 'Riverside', 'state' => 'CA', 'zip' => '92501',
                'workplace' => ['equipment_notes' => 'West side lifts']],
        ],
    ]);
    $this->job = JobListing::factory()->published()->for($this->company)->create([
        'link_type' => LinkType::OnSite, 'description' => 'Diagnose electrical faults', 'required_skills' => ['Diagnostics'],
    ]);
    $this->entry = ApplicationSubmission::forceCreate([
        'user_id' => $this->candidate->id, 'owner_id' => $this->owner->id, 'job_listing_id' => $this->job->id,
        'job_title' => $this->job->title, 'company_name' => $this->company->name,
        'applicant' => ['name' => 'Alex', 'email' => $this->candidate->email, 'qualifications' => [
            ['required' => true, 'type' => 'skills', 'value' => 'Diagnostics', 'answer' => 'yes', 'note' => 'Found intermittent shorts'],
        ]],
        'invited_at' => now(), 'replied_at' => now(), 'interview_reply' => 'interested', 'invitation' => 'video',
    ]);
    $this->meeting = Interview::forceCreate([
        'application_submission_id' => $this->entry->id, 'job_listing_id' => $this->job->id,
        'starts_at' => now()->addDay(), 'active_until' => now()->addDay()->addHour(), 'duration' => 60,
        'timezone' => 'America/Denver', 'format' => 'video', 'location' => 'https://meet.example.com/private',
        'slots' => [], 'status' => 'confirmed', 'preparation' => 'Hiring manager private brief',
    ]);
    $this->url = route('interviews.prepare', $this->meeting);
    $this->follow = route('interviews.follow-up', $this->meeting);
    $this->recap = ['revision' => 0, 'answers' => 'Tools provided', 'strengths' => 'My electrical example',
        'improve' => 'Explain safety first', 'next_steps' => 'Ask about training', 'thank_you' => 'Thank you for the tour',
        'follow_up_on' => ''];
    $this->finish = function () {
        $this->meeting->forceFill(['starts_at' => now()->subHours(2), 'active_until' => now()->subHour()])->save();
    };
    $this->data = ['revision' => 0, 'completed' => ['logistics'], 'notes' => 'My private reminder', 'talking_points' => 'My best repair'];
    $this->actingAs($this->candidate);
});

test('scheduled candidates see preparation shortcuts and only relevant published workplace context', function () {
    foreach (['company', 'east', 'west', 'draft'] as $site) {
        EmployerFaq::forceCreate([
            'employer_id' => $this->company->id, 'owner_id' => $this->owner->id, 'topic' => 'training',
            'site' => $site === 'draft' ? 'company' : $site, 'question' => 'Training?', 'answer' => 'Training at '.$site,
            'published_at' => $site === 'draft' ? null : now(),
        ]);
    }
    foreach ([route('dashboard'), route('interviews.index'), route('interviews.show', $this->meeting),
        route('candidate.submissions.show', $this->entry)] as $path) {
        $this->get($path)->assertOk()->assertSee($this->url)->assertSee('Prepare for interview');
    }
    $page = $this->get($this->url)->assertOk()->assertSee('Diagnose electrical faults')->assertSee('Required skills')
        ->assertSee('Found intermittent shorts')->assertSee('Family owned since 1982')->assertSee('camera')
        ->assertSee('Four alignment racks')->assertDontSee('West side lifts')->assertSee('Training at company')
        ->assertSee('Training at east')->assertDontSee('Training at west')->assertDontSee('Training at draft')
        ->assertDontSee('Hiring manager private brief');
    expect($page->headers->get('Cache-Control'))->toContain('no-store');
    expect(InterviewPreparation::count())->toBe(0);
    $this->actingAs($this->owner)->get(route('interviews.show', $this->meeting))->assertOk()->assertDontSee('Prepare for interview');
});

test('only the scheduled candidate can read or save encrypted preparation and stale edits cannot overwrite it', function () {
    $this->put($this->url, $this->data)->assertSessionHasNoErrors()->assertRedirect($this->url);
    $draft = InterviewPreparation::sole();
    expect($draft->completed)->toBe(['logistics'])
        ->and($draft->getRawOriginal('completed'))->not->toContain('logistics')
        ->and($draft->getRawOriginal('notes'))->not->toContain('My private reminder')
        ->and($draft->getRawOriginal('talking_points'))->not->toContain('My best repair')
        ->and($draft->toArray())->not->toHaveKeys(['notes', 'completed', 'talking_points']);
    $this->get($this->url)->assertOk()->assertSee('My private reminder')->assertSee('My best repair');
    $this->put($this->url, ['notes' => 'Older tab'] + $this->data)->assertStatus(409)->assertSee('Older tab');
    expect($draft->refresh()->notes)->toBe('My private reminder');
    $this->actingAs($this->owner)->get($this->url)->assertForbidden();
    $this->put($this->url, $this->data)->assertForbidden();
    $this->get(route('interviews.show', $this->meeting))->assertOk()->assertDontSee('My private reminder')->assertDontSee('My best repair');
    $other = User::factory()->create()->assignRole('candidate');
    $this->actingAs($other)->get($this->url)->assertNotFound();
    $this->put($this->url, $this->data)->assertNotFound();
    $this->actingAs($this->candidate)->put($this->url, ['revision' => 1, 'notes' => '', 'talking_points' => ''])->assertSessionHasNoErrors();
    expect($draft->refresh()->completed)->toBe([])->and($draft->notes)->toBeNull()->and($draft->talking_points)->toBeNull();
});

test('invalid input is rejected without flashing private text or creating a draft', function () {
    $this->put($this->url, ['completed' => ['unknown'], 'notes' => str_repeat('x', 5001)] + $this->data)
        ->assertSessionHasErrors(['completed.0', 'notes'])->assertSessionMissing('_old_input');
    expect(InterviewPreparation::count())->toBe(0);
});

test('confidential receipts stay confidential even after republication and unpublished job edits are excluded', function () {
    $this->entry->forceFill(['company_name' => 'Confidential'])->save();
    $this->job->forceFill(['is_confidential' => true])->save();
    $this->get($this->url)->assertOk()->assertSee('Diagnose electrical faults')->assertDontSee('Lakeside Motors')
        ->assertDontSee('Family owned since 1982')->assertDontSee('Four alignment racks');
    $this->job->forceFill(['is_confidential' => false, 'description' => 'Newly named shop'])->save();
    $this->get($this->url)->assertOk()->assertDontSee('Newly named shop')->assertDontSee('Lakeside Motors');
    $this->entry->forceFill(['company_name' => $this->company->name])->save();
    JobListing::whereKey($this->job)->update(['status' => 'draft', 'description' => 'Unpublished update']);
    $this->get($this->url)->assertOk()->assertDontSee('Unpublished update')->assertSee('Found intermittent shorts');
});

test('unscheduled, cancelled, past and withdrawn interviews cannot read or update private work', function () {
    foreach ([['starts_at' => null, 'status' => 'proposed'], ['status' => 'cancelled'], ['status' => 'declined'],
        ['active_until' => now()->subMinute()]] as $attributes) {
        $this->meeting->forceFill($attributes)->save();
        $this->get($this->url)->assertNotFound();
        $this->put($this->url, $this->data)->assertNotFound();
        $this->meeting->forceFill(['status' => 'confirmed', 'starts_at' => now()->addDay(), 'active_until' => now()->addDay()->addHour()])->save();
    }
    $this->entry->forceFill(['withdrawn_at' => now()])->save();
    $this->get($this->url)->assertNotFound();
    $this->put($this->url, $this->data)->assertNotFound();
});

test('accepted contact interviews use their own round and respect revoked contact access', function () {
    $this->put($this->url, $this->data)->assertSessionHasNoErrors();
    $profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'sam-hill', 'display_name' => 'Sam Hill', 'headline' => 'Mechanic',
        'skills' => 'Diesel', 'visibility' => 'employers', 'intro' => 'Experienced mechanic',
    ]);
    $contact = ContactRequest::forceCreate([
        'candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id, 'sender_id' => $this->owner->id,
        'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Introduction',
    ]);
    $second = $this->meeting->replicate();
    $second->forceFill(['application_submission_id' => null, 'contact_request_id' => $contact->id,
        'round_number' => 2, 'round_type' => 'skills', 'format' => 'onsite', 'location' => 'Meet in reception'])->save();
    $url = route('interviews.prepare', $second);
    $this->get($url)->assertOk()->assertSee('previous round')->assertSee('technical problem')->assertSee('parking')
        ->assertSee('Meet in reception')->assertDontSee('My private reminder');
    $this->put($url, $this->data)->assertSessionHasNoErrors();
    expect(InterviewPreparation::count())->toBe(2);
    $second->forceFill(['starts_at' => now()->subHours(2), 'active_until' => now()->subHour()])->save();
    $follow = route('interviews.follow-up', $second);
    $this->get($follow)->assertOk()->assertSee('Round 2')->assertDontSee('My private reminder');
    $this->put($follow, ['revision' => 1, 'follow_up_on' => today()->addDays(2)->toDateString()] + $this->recap)->assertRedirect();
    $this->get(route('candidate.actions.index'))->assertSee($follow)->assertSee('Lakeside Motors')->assertDontSee('Tools provided');
    $contact->forceFill(['status' => 'blocked'])->save();
    $this->get($follow)->assertNotFound();
    $this->get(route('candidate.actions.index'))->assertDontSee($follow);
    $this->get($url)->assertNotFound();
    $this->put($url, $this->data)->assertNotFound();
});

test('candidates carry questions into a private reflection without exposing employer or candidate notes', function () {
    $this->get($this->url)->assertSee('Questions to ask the employer');
    $this->put($this->url, ['questions' => 'Which tools should I bring?'] + $this->data)->assertRedirect();
    $this->get($this->follow)->assertNotFound();
    $this->put($this->follow, $this->recap)->assertNotFound();
    ($this->finish)();
    $this->get($this->url)->assertNotFound();
    $this->get(route('interviews.index', ['view' => 'past']))->assertSee($this->follow);
    $this->get(route('interviews.show', $this->meeting))->assertSee($this->follow);
    $this->get(route('candidate.submissions.show', $this->entry))->assertSee($this->follow);
    $this->get($this->follow)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('Which tools should I bring?')->assertDontSee('Hiring manager private brief')->assertDontSee('My private reminder');
    $this->put($this->follow, ['revision' => 1, 'thank_you_sent' => 1] + $this->recap)->assertRedirect($this->follow);
    $draft = InterviewPreparation::sole();
    expect($draft->getRawOriginal('questions'))->not->toContain('Which tools')
        ->and($draft->getRawOriginal('reflection'))->not->toContain('Tools provided', 'Thank you for the tour')
        ->and($draft->reflection['thank_you_sent'])->toBe(1)
        ->and($draft->toArray())->not->toHaveKeys(['questions', 'reflection', 'follow_up_at'])
        ->and($draft->notes)->toBe('My private reminder');
    $this->get($this->follow)->assertSee('Ask about training')->assertSee('Thank you for the tour');
    $this->put($this->follow, ['revision' => 1, 'answers' => 'Losing tab'] + $this->recap)->assertStatus(409)->assertSee('Losing tab');
    $this->put($this->follow, ['revision' => 2, 'thank_you' => str_repeat('z', 3001)] + $this->recap)->assertStatus(422)->assertSessionMissing('_old_input');
    expect($draft->refresh()->reflection['answers'])->toBe('Tools provided')->and($this->owner->notifications()->count())->toBe(0);
    $this->actingAs($this->owner)->get(route('interviews.show', $this->meeting))->assertOk()->assertDontSee($this->follow)->assertDontSee('Ask about training');
    foreach ([$this->owner, User::factory()->create()->assignRole('admin')] as $user) {
        $this->actingAs($user)->get($this->follow)->assertForbidden();
        $this->put($this->follow, $this->recap)->assertForbidden();
    }
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->follow)->assertNotFound();
    $this->put($this->follow, $this->recap)->assertNotFound();
});

test('only ended visible bookings support follow-up and confidential receipts stay confidential', function () {
    ($this->finish)();
    $this->entry->forceFill(['company_name' => 'Confidential'])->save();
    $this->get($this->follow)->assertOk()->assertDontSee('Lakeside Motors')->assertSee('your workplace');
    foreach (['cancelled', 'declined', 'proposed'] as $status) {
        $this->meeting->forceFill(['status' => $status, 'starts_at' => $status === 'proposed' ? null : now()->subHours(2)])->save();
        $this->get($this->follow)->assertNotFound();
        $this->put($this->follow, $this->recap)->assertNotFound();
    }
    expect(InterviewPreparation::count())->toBe(0);
});

test('one local morning reminder reaches only its candidate and completion or rescheduling invalidates older delivery', function () {
    Notification::fake();
    $this->travelTo(CarbonImmutable::parse('2027-03-13 18:00', 'UTC'));
    ($this->finish)();
    $this->put($this->follow, ['follow_up_on' => '2027-03-12'] + $this->recap)->assertStatus(422);
    $this->put($this->follow, ['follow_up_on' => '2027-03-14'] + $this->recap)->assertRedirect($this->follow);
    $draft = InterviewPreparation::sole();
    expect($draft->follow_up_at->utc()->format('Y-m-d H:i'))->toBe('2027-03-14 15:00');
    $this->candidate->applications()->create(['label' => 'Other follow-up', 'follow_up_on' => '2027-03-14']);
    $actions = route('candidate.actions.index', ['kind' => 'follow']);
    $this->get($actions)->assertOk()->assertSee($this->follow)->assertSee('Other follow-up')->assertDontSee('Explain safety first');
    $this->get(route('dashboard'))->assertSee($this->follow);
    $this->travelTo($draft->follow_up_at->subMinute());
    $reminders = app(RecruitingReminders::class);
    expect($reminders->run())->toBe(0);
    $this->travel(1)->minute();
    expect($reminders->run(true))->toBe(1)->and($draft->refresh()->follow_up_reminded_at)->toBeNull();
    expect($reminders->run())->toBe(1)->and($reminders->run())->toBe(0)->and($draft->refresh()->revision)->toBe(1);
    $notice = $this->candidate->notifications()->where('topic', 'interview_follow_up')->sole();
    expect(json_encode($notice->data))->not->toContain('Lakeside Motors', 'Explain safety', 'Thank you for the tour');
    $this->post(route('notifications.open', $notice))->assertRedirect($this->follow);
    $this->put($this->follow, ['revision' => 1, 'follow_up_on' => '2027-03-14', 'answers' => 'Revised notes'] + $this->recap)->assertRedirect();
    expect($reminders->run())->toBe(0)->and($draft->refresh()->follow_up_reminded_at)->not->toBeNull();
    $this->put($this->follow, ['revision' => 2, 'follow_up_on' => '2027-03-15'] + $this->recap)->assertRedirect();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->travelTo($draft->refresh()->follow_up_at);
    expect($reminders->run())->toBe(1);
    $second = $this->candidate->notifications()->where('topic', 'interview_follow_up')->where('id', '!=', $notice->id)->sole();
    (new DeliverNotice($second->id))->handle();
    Notification::assertSentTo($this->candidate, PortalNotice::class, fn ($n) => $n->toMail($this->candidate)->actionUrl === $this->follow);
    Notification::assertNotSentTo($this->owner, PortalNotice::class);
    $this->put($this->follow, ['revision' => 3, 'follow_up_on' => '2027-03-15', 'follow_up_done' => 1] + $this->recap)->assertRedirect();
    $this->get($actions)->assertDontSee($this->follow)->assertSee('Other follow-up');
    expect($draft->refresh()->follow_up_done_at)->not->toBeNull();
});

test('muting, clearing, and losing interview access suppress candidate reminders', function () {
    $this->travelTo(CarbonImmutable::parse('2027-02-02 20:00', 'UTC'));
    ($this->finish)();
    $this->get(route('notifications.preferences'))->assertSee('interview_follow_up');
    $this->candidate->forceFill(['notification_preferences' => ['interview_follow_up' => ['inbox' => false, 'mail' => false]]])->save();
    $due = ['follow_up_on' => '2027-02-02'] + $this->recap;
    $this->put($this->follow, $due)->assertRedirect();
    $reminders = app(RecruitingReminders::class);
    expect($reminders->run())->toBe(0)->and(InterviewPreparation::sole()->follow_up_reminded_at)->not->toBeNull();
    $this->candidate->forceFill(['notification_preferences' => []])->save();
    $this->put($this->follow, ['revision' => 1] + $this->recap)->assertRedirect();
    expect(InterviewPreparation::sole()->follow_up_at)->toBeNull();
    $this->put($this->follow, ['revision' => 2] + $due)->assertRedirect();
    $this->entry->forceFill(['withdrawn_at' => now()])->save();
    $this->get($this->follow)->assertNotFound();
    $this->get(route('candidate.actions.index'))->assertDontSee($this->follow);
    expect($reminders->run())->toBe(0)->and($this->candidate->notifications()->where('topic', 'interview_follow_up')->exists())->toBeFalse();
});
