<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\InterviewAnswer;
use App\Models\InterviewPractice;
use App\Models\InterviewPreparation;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-16 02:00:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Private Motors']);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create(['link_type' => LinkType::OnSite]);
    $this->entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => 'Service technician', 'company_name' => 'Confidential', 'applicant' => ['name' => 'Private candidate'],
        'invited_at' => now()->subDays(20), 'invitation' => 'video', 'replied_at' => now()->subDays(19), 'interview_reply' => 'interested',
    ]);
    $this->meeting = fn (int $round, int $days, array $extra = []) => Interview::forceCreate($extra + [
        'job_listing_id' => $this->job->id, 'application_submission_id' => $this->entry->id,
        'starts_at' => now()->addDays($days), 'active_until' => now()->addDays($days)->addHour(),
        'timezone' => 'America/Denver', 'round_number' => $round, 'status' => 'confirmed', 'format' => 'video',
        'duration' => 60, 'slots' => [], 'location' => 'Hidden meeting link', 'preparation' => 'Employer brief',
    ]);
    $this->session = fn ($date, string $rating, array $extra = []) => InterviewPractice::forceCreate($extra + [
        'user_id' => $this->candidate->id, 'role_name' => 'Service Advisor', 'completed_at' => $date,
        'questions' => [['topic' => 'technical', 'title' => 'Archived question']],
        'responses' => [['rating' => $rating, 'submitted' => (bool) $date, 'answer' => 'Private story', 'reflection' => 'Private assessment']],
    ]);
    $this->url = route('interviews.readiness');
    $this->actingAs($this->candidate);
});

test('readiness is private to candidates and useful before a first interview', function () {
    $this->get($this->url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('Start a practice session')->assertSee('Build your first STAR answer')
        ->assertSee('No ratings')->assertSee('No eligible interviews')->assertDontSee('0%');
    $this->get(route('interviews.index'))->assertSee($this->url);
    $this->getJson($this->url.'?days=365')->assertUnprocessable();
    foreach ([$this->owner, User::factory()->create()->assignRole('admin')] as $viewer) {
        $this->actingAs($viewer)->get($this->url)->assertForbidden();
    }
});

test('confidence uses finished sessions and Eastern date boundaries across DST without exposing answers or drafts', function () {
    $boundary = CarbonImmutable::parse('2027-03-09 05:00:00 UTC');
    ($this->session)($boundary->subSecond(), 'ready');
    ($this->session)($boundary, 'retry');
    $recent = ($this->session)(now()->subHour(), 'ready');
    $draft = ($this->session)(null, 'building');
    $other = User::factory()->create()->assignRole('candidate');
    ($this->session)(now()->subMinute(), 'ready', ['user_id' => $other->id, 'role_name' => 'Another candidate role']);
    $url = $this->url.'?days=7';
    $page = $this->get($url)->assertOk()->assertSee('50%')->assertSee('Previously 1 of 1 confident')
        ->assertSee('Practice technical skills')->assertSee(route('candidate.skills-gap'))
        ->assertSee(route('interviews.practice.show', $draft))->assertDontSee('Another candidate role')
        ->assertDontSee('Private story')->assertDontSee('Archived question')->assertDontSee('Private assessment');
    $stats = $page->viewData('practice');
    expect($stats['finished'])->toBe(2)->and($stats['rated'])->toBe(2)->and($stats['topics']['technical']['building'])->toBe(0)
        ->and($stats['history'][0]['id'])->toBe($recent->id);
    $this->get($this->url.'?days=90')->assertSee('2 of 3 confident');
    $recent->delete();
    $this->get($url)->assertSee('0 of 1 confident')->assertDontSee('50%');
});

test('the next interview uses the real checklist and only the current candidate’s preparation', function () {
    $next = ($this->meeting)(1, 1);
    ($this->meeting)(2, 4);
    $this->put(route('interviews.prepare', $next), ['revision' => 0, 'completed' => ['role', 'logistics'],
        'talking_points' => 'Private talking points', 'questions' => 'Private question', 'notes' => 'Private prep'])->assertRedirect();
    ($this->session)(now()->subHour(), 'building', ['interview_id' => $next->id]);
    InterviewAnswer::forceCreate(['user_id' => $this->candidate->id, 'kind' => 'star', 'title' => 'Secret STAR', 'details' => [], 'competency' => 'technical']);
    $total = count($this->get(route('interviews.prepare', $next))->viewData('checklist'));
    $data = $this->get($this->url)->assertOk()->assertSee('2 of '.$total.' done')->assertSee('Confidential')
        ->assertSee(route('interviews.prepare', $next))->assertSee('Prepare for Service technician')
        ->assertDontSee('Private Motors')->assertDontSee('Private question')->assertDontSee('Private talking points')
        ->assertDontSee('Private prep')->assertDontSee('Employer brief')->assertDontSee('Hidden meeting link')
        ->assertDontSee('Secret STAR')->assertDontSee('Build your first STAR answer')->viewData('next');
    expect($data['questions'])->toBeTrue()->and($data['rehearsed'])->toBeTrue();
    $this->entry->forceFill(['withdrawn_at' => now()])->save();
    $this->get($this->url)->assertSee('No interview scheduled')->assertDontSee('Service technician');
});

test('rounds count later bookings and the first visible offer once without reading employer attendance', function () {
    $first = ($this->meeting)(1, -10, ['attendance' => 'completed']);
    $second = ($this->meeting)(2, -5);
    ($this->meeting)(3, -3, ['status' => 'cancelled']);
    ($this->meeting)(3, 1, ['status' => 'proposed', 'starts_at' => null]);
    InterviewPreparation::forceCreate(['user_id' => $this->candidate->id, 'interview_id' => $first->id,
        'revision' => 1, 'completed' => [], 'reflection' => ['strengths' => 'Private strengths']]);
    InterviewPreparation::forceCreate(['user_id' => $this->candidate->id, 'interview_id' => $second->id,
        'revision' => 1, 'completed' => [], 'reflection' => ['thank_you' => 'Private thank-you'], 'follow_up_at' => now()->subMinute()]);
    foreach ([1, 2] as $revision) {
        JobOffer::forceCreate(['candidate_id' => $this->candidate->id, 'owner_id' => $this->owner->id, 'employer_id' => $this->company->id,
            'job_listing_id' => $this->job->id, 'application_submission_id' => $this->entry->id, 'revision' => $revision,
            'terms' => ['salary' => 'Secret terms'], 'expires_at' => now()->addDay()]);
    }
    $page = $this->get($this->url)->assertOk()->assertSee('Review your follow-up')->assertDontSee('Reflect on your last interview')
        ->assertDontSee('Private strengths')->assertDontSee('Private thank-you')->assertDontSee('Secret terms');
    $rounds = $page->viewData('outcomes')['rounds'];
    expect($rounds)->toHaveCount(2)->and($rounds[1])->toBe(['past' => 1, 'advanced' => 1, 'offers' => 0, 'reflected' => 1])
        ->and($rounds[2])->toBe(['past' => 1, 'advanced' => 0, 'offers' => 1, 'reflected' => 0]);
    $first->forceFill(['attendance' => 'no_show'])->save();
    expect($this->get($this->url)->viewData('outcomes')['rounds'])->toBe($rounds);
});

test('contact rounds stay separate from applications for the same job and disappear on revocation', function () {
    ($this->meeting)(1, -6);
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'sam-hill', 'display_name' => 'Sam Hill',
        'headline' => 'Mechanic', 'skills' => 'Diesel', 'visibility' => 'employers', 'intro' => 'Experienced mechanic']);
    $contact = ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id,
        'sender_id' => $this->owner->id, 'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Hello']);
    $source = ['application_submission_id' => null, 'contact_request_id' => $contact->id];
    ($this->meeting)(2, -3, $source);
    ($this->meeting)(3, 1, $source);
    $rounds = $this->get($this->url)->assertOk()->viewData('outcomes')['rounds'];
    expect($rounds[1]['advanced'])->toBe(0)->and($rounds[2]['advanced'])->toBe(1);
    $contact->forceFill(['status' => 'blocked'])->save();
    $page = $this->get($this->url)->assertOk()->assertDontSee('Private Motors');
    // Blocking the sender also revokes Quick Apply interview access for that pair.
    expect($page->viewData('outcomes')['rounds'])->toBeEmpty()->and($page->viewData('next'))->toBeNull();
});
