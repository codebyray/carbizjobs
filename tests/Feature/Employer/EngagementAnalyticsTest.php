<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateInterest;
use App\Models\Employer;
use App\Models\EmployerFaq;
use App\Models\EmployerQuestion;
use App\Models\HiringEvent;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create([
        'link_type' => LinkType::OnSite, 'apply_url' => null, 'title' => 'Parts Manager',
    ]);
    $this->url = route('employer.analytics.engagement');
    $this->report = fn ($filters = []) => $this->actingAs($this->owner)->get(route('employer.analytics.engagement', $filters))
        ->assertOk()->assertHeader('Cache-Control', 'no-store, private')->assertDontSee($this->candidate->email)
        ->assertDontSee('Private content')->viewData('report');
    $this->question = fn ($data = []) => EmployerQuestion::forceCreate($data + [
        'owner_id' => $this->owner->id, 'employer_id' => $this->company->id, 'candidate_id' => $this->candidate->id,
        'topic' => 'pay', 'shared_name' => 'Private content', 'created_at' => now()->subDay(),
    ]);
    $this->interest = fn ($data = []) => CandidateInterest::forceCreate($data + [
        'owner_id' => $this->owner->id, 'employer_id' => $this->company->id, 'user_id' => $this->candidate->id,
        'company_name' => $this->company->name, 'introduction' => ['name' => 'Private content', 'body' => 'Private content'],
    ]);
    $this->direct = ['job_listing_id' => $this->job->id, 'listing_published_at' => $this->job->published_at];
    $this->apply = function () {
        $this->actingAs($this->candidate)->post(route('candidate.submissions.store', $this->job), [
            'experience' => 'Private content', 'consent' => 1,
            'version' => $this->job->applicationVersion($this->candidate), 'published_at' => $this->job->published_at->timestamp,
        ])->assertSessionHasNoErrors()->assertRedirect();

        return ApplicationSubmission::sole();
    };
});

test('question reports count threads once, keep the first response and separate company FAQ votes', function () {
    ($this->question)(['first_answered_at' => now()->subHours(23), 'answered_at' => now(), 'job_listing_id' => $this->job->id]);
    ($this->question)(['first_answered_at' => now()->subHours(21)]);
    ($this->question)(['topic' => 'schedule']);
    ($this->question)(['closed_at' => now()]);
    ($this->question)(['created_at' => now()->subDays(7)]);
    $faq = EmployerFaq::forceCreate(['employer_id' => $this->company->id, 'owner_id' => $this->owner->id,
        'topic' => 'pay', 'site' => 'company', 'question' => 'Private content', 'answer' => 'Private content', 'published_at' => now()->subDays(10)]);
    foreach ([0, 1, 2] as $i) {
        DB::table('employer_faq_votes')->insert(['employer_faq_id' => $faq->id, 'voter' => hash('sha256', (string) $i),
            'helpful' => $i === 1, 'created_at' => now()->subDays(10), 'updated_at' => $i === 2 ? now()->subDays(8) : now()]);
    }
    $report = ($this->report)(['days' => 7]);
    expect($report['questions'])->toMatchArray(['total' => 3, 'answered' => 2, 'median' => 7200, 'followUps' => 1])
        ->and($report['questions']['topics']['pay'])->toMatchArray(['questions' => 2, 'faqs' => 1, 'votes' => 2, 'helpful' => 1])
        ->and($report['series'])->toHaveCount(7)
        ->and($report['series'][5]['questions'])->toBe(3)
        ->and(json_encode($report))->not->toContain('Private content', 'candidate_id', 'user_id');
    $position = ($this->report)(['listing' => $this->job->id]);
    expect($position['visits'])->toBeNull()
        ->and($position['questions'])->toMatchArray(['total' => 1, 'median' => 3600])
        ->and($position['questions']['topics']['pay']['votes'])->toBe(0);
    $faq->forceFill(['published_at' => null])->save();
    expect(($this->report)()['questions']['topics']['pay']['faqs'])->toBe(0);
});

test('an exact company invitation takes priority and each linked application counts once per outcome', function () {
    $direct = ($this->interest)($this->direct);
    $invited = ($this->interest)(['community_at' => now()]);
    $this->actingAs($this->owner)->patch(route('employer.interests.review', $invited), [
        'action' => 'invite', 'job_listing_id' => $this->job->id,
    ])->assertSessionHasNoErrors();
    $entry = ($this->apply)();
    expect($invited->refresh()->application_submission_id)->toBe($entry->id)
        ->and($direct->refresh()->application_submission_id)->toBeNull();
    $this->travel(2)->days();
    foreach ([1, 2] as $round) {
        Interview::forceCreate(['application_submission_id' => $entry->id, 'job_listing_id' => $this->job->id,
            'round_number' => $round, 'timezone' => 'America/Denver', 'duration' => 30, 'format' => 'phone',
            'location' => 'Private content', 'slots' => [], 'status' => 'confirmed', 'attendance' => 'completed',
            'starts_at' => now()->subHours(2), 'active_until' => now()->subHour()]);
    }
    JobOffer::forceCreate(['owner_id' => $this->owner->id, 'candidate_id' => $this->candidate->id, 'employer_id' => $this->company->id,
        'job_listing_id' => $this->job->id, 'application_submission_id' => $entry->id, 'terms' => ['Private content'],
        'expires_at' => now()->addDay(), 'status' => 'accepted', 'hired_at' => now(), 'hiring_started_at' => $entry->created_at]);
    $report = ($this->report)();
    expect($report['interest']['totals'])->toMatchArray(['introductions' => 2, 'reviewed' => 1, 'members' => 1, 'invitations' => 1,
        'invited_applications' => 1, 'applications' => 1, 'interviews' => 1, 'hires' => 1])
        ->and($report['interest']['sources']['company']['applications'])->toBe(1)
        ->and($report['series'][27]['introductions'])->toBe(2)
        ->and(($this->report)(['listing' => $this->job->id])['interest']['totals']['applications'])->toBe(0);
    $entry->forceFill(['withdrawn_at' => now()])->save();
    expect(($this->report)()['interest']['totals'])->toMatchArray(['applications' => 0, 'interviews' => 0, 'hires' => 0]);
});

test('listing interest can convert directly and withdrawal removes its link without deleting the application', function () {
    $interest = ($this->interest)($this->direct);
    $entry = ($this->apply)();
    expect(($this->report)()['interest']['totals'])->toMatchArray(['applications' => 1, 'invited_applications' => 0]);
    $this->actingAs($this->candidate)->patch(route('candidate.interests.withdraw', $interest), ['action' => 'withdraw'])->assertRedirect();
    expect($interest->refresh()->application_submission_id)->toBeNull()
        ->and(($this->report)()['interest']['totals']['introductions'])->toBe(0);
    $this->assertModelExists($entry);
});

test('unrelated, expired and stale interest cannot acquire application credit', function () {
    ($this->interest)();
    ($this->interest)(['listing_published_at' => now()->subYear()] + $this->direct);
    ($this->interest)(['invited_job_id' => $this->job->id, 'invited_publication' => $this->job->published_at,
        'invited_at' => now()->subDays(15), 'created_at' => now()->subDays(16)]);
    ($this->interest)(['user_id' => User::factory()->create()->assignRole('candidate')->id] + $this->direct);
    ($this->question)(['job_listing_id' => $this->job->id]);
    ($this->apply)();
    expect(CandidateInterest::whereNotNull('application_submission_id')->count())->toBe(0)
        ->and(($this->report)()['interest']['totals']['applications'])->toBe(0);
});

test('analytics retention unlinks the outcome without deleting either record', function () {
    $interest = ($this->interest)($this->direct);
    $entry = ($this->apply)();
    expect($interest->refresh()->application_submission_id)->toBe($entry->id);
    $this->travel(180)->days();
    collect(Schedule::events())->firstWhere('description', 'listing-events:prune')->run(app());
    expect($interest->refresh()->application_submission_id)->toBeNull()
        ->and($interest->introduction['name'])->toBe('Private content');
    $this->assertModelExists($entry);
});

test('automated traffic receives no interest credit', function () {
    $interest = ($this->interest)($this->direct);
    $this->withHeader('User-Agent', 'ExampleBot');
    ($this->apply)();
    expect($interest->refresh()->application_submission_id)->toBeNull();
});

test('attendance includes only completed visits and distinguishes missing check-ins from no-shows', function () {
    $host = fn ($data) => HiringEvent::forceCreate($data + ['employer_id' => $this->company->id, 'owner_id' => $this->owner->id,
        'title' => 'Private content', 'slug' => 'visit', 'description' => 'Visit', 'instructions' => 'Join', 'format' => 'in_person',
        'timezone' => 'America/Denver', 'starts_at' => now()->subDay(), 'ends_at' => now()->subHours(23), 'published_at' => now()->subDays(2)]);
    $tour = $host(['visit_type' => 'shop_tour']);
    $host(['visit_type' => 'workplace_visit']);
    $host(['visit_type' => 'shop_tour', 'cancelled_at' => now()]);
    $host(['visit_type' => 'shop_tour', 'ends_at' => now()->addHour()]);
    $host(['visit_type' => null]);
    foreach (['checked', 'absent', 'unmarked', 'waiting', 'cancelled'] as $state) {
        $guest = $tour->registrations()->forceCreate(['user_id' => User::factory()->create()->assignRole('candidate')->id,
            'status' => in_array($state, ['waiting', 'cancelled']) ? $state : 'confirmed']);
        if (in_array($state, ['checked', 'absent'])) {
            $tour->visits()->forceCreate(['event_registration_id' => $guest->id, 'notes' => 'Private content',
                'checked_in_at' => $state === 'checked' ? $tour->starts_at : null]);
        }
    }
    $visits = ($this->report)()['visits'];
    expect($visits)->toHaveCount(2)
        ->and($visits['shop_tour'])->toMatchArray(['sessions' => 1, 'confirmed' => 3, 'attended' => 1, 'absent' => 1, 'unmarked' => 1])
        ->and($visits['workplace_visit'])->toMatchArray(['sessions' => 1, 'confirmed' => 0]);
});

test('only entitled owners can report on their company and position', function () {
    $other = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $other->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->actingAs($other)->get($this->url)->assertOk()->assertDontSee('Summit Motors');
    $this->get($this->url.'?company='.$this->company->id)->assertNotFound();
    $this->get($this->url.'?listing='.$this->job->id)->assertNotFound();
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    $second = Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner)->get($this->url.'?company='.$second->id.'&listing='.$this->job->id)->assertNotFound();
    $this->getJson($this->url.'?days=365')->assertUnprocessable();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['enforce_plans' => true]])->save();
    $this->get($this->url.'?company='.$this->company->id)->assertOk()->assertSee('Compare plans')->assertViewHas('report', null);
});
