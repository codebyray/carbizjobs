<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\Interview;
use App\Models\JobInvitation;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\TalentPool;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-15 12:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'alex-rivera', 'display_name' => 'Alex Rivera',
        'headline' => 'Service Advisor', 'visibility' => 'employers', 'discoverable' => true, 'accepts_contact' => true,
    ]);
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create([
        'title' => 'Service Advisor', 'link_type' => LinkType::OnSite, 'apply_url' => null,
    ]);
    $this->url = route('employer.analytics.sourcing');
    $this->suggestions = route('employer.search.recommendations', ['job' => $this->job->id]);
    $this->origin = function (string $url) {
        $page = $this->get($url)->assertOk()->assertSee('Invite to apply');
        preg_match('/href="([^"]+job-invitations\/new\/[^"]+)"/', $page->getContent(), $matches);
        parse_str(parse_url(html_entity_decode($matches[1]), PHP_URL_QUERY), $params);

        return $params['origin'];
    };
    $this->send = function (?string $origin, ?JobListing $job = null) {
        $this->post(route('employer.invitations.store', $this->profile), [
            'origin' => $origin, 'job_listing_id' => ($job ?? $this->job)->id, 'employer_id' => $this->company->id,
            'message' => 'Private note inviting you to work with our team.',
        ])->assertSessionHasNoErrors()->assertRedirect();

        return JobInvitation::latest('id')->firstOrFail();
    };
    $this->apply = function () {
        $this->actingAs($this->candidate)->post(route('candidate.submissions.store', $this->job), [
            'experience' => 'Private work history', 'consent' => '1', 'published_at' => $this->job->published_at->timestamp,
            'version' => $this->job->applicationVersion($this->candidate),
        ])->assertSessionHasNoErrors();
        $this->actingAs($this->owner);

        return ApplicationSubmission::sole();
    };
    $this->interview = fn (array $source, int $round = 1) => Interview::forceCreate($source + [
        'job_listing_id' => $this->job->id, 'round_number' => $round, 'timezone' => 'America/Denver',
        'duration' => 30, 'format' => 'phone', 'location' => 'Private number', 'slots' => [],
        'status' => 'confirmed', 'attendance' => 'completed', 'starts_at' => now()->subHours(2), 'active_until' => now()->subHour(),
    ]);
    $this->actingAs($this->owner);
});

test('recommendation engagement counts unique pairs and only successful actions from suggestions', function () {
    $this->get($this->url)->assertOk()->assertSee('No sourcing activity');
    $this->get($this->suggestions, ['Purpose' => 'prefetch'])->assertOk();
    $this->assertDatabaseCount('candidate_suggestion_days', 0);
    ($this->origin)($this->suggestions);
    ($this->origin)($this->suggestions);
    $this->assertDatabaseCount('candidate_suggestion_days', 1);
    $this->travel(1)->day();
    $origin = ($this->origin)($this->suggestions);
    $this->assertDatabaseCount('candidate_suggestion_days', 2);
    $this->get($this->profile->url().'?origin='.urlencode($origin))->assertOk();
    $this->putJson(route('employer.search.save', ['handle' => $this->profile->handle, 'company' => $this->company->id]), compact('origin'))->assertOk();
    $this->post(route('employer.pools.add'), ['destination' => $this->company->id.':new', 'name' => 'Future hires',
        'source' => 'profile', 'id' => $this->profile->id, 'origin' => $origin])->assertSessionHasNoErrors();
    ($this->send)($origin);
    $report = $this->get($this->url)->assertOk()->assertSee('Results by channel')->assertDontSee('Alex Rivera')
        ->assertDontSee('Private note')->viewData('report');
    expect($report['engagement'])->toMatchArray(['shown' => 1, 'engaged' => 1, 'viewed' => 1, 'saved' => 1, 'pooled' => 1, 'invited' => 1, 'contacted' => 0])
        ->and($report['channels']['recommendation']['sent'])->toBe(1)->and($report['pools'])->toBeEmpty();
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->get($this->url)->assertOk()->assertSee('No sourcing activity');
});

test('only the originating pool receives credit through acceptance, application, completed rounds and hire', function () {
    foreach (['Advisors', 'Other pool'] as $name) {
        $this->post(route('employer.pools.add'), ['destination' => $this->company->id.':new', 'name' => $name,
            'source' => 'profile', 'id' => $this->profile->id, 'note' => 'Private team note'])->assertSessionHasNoErrors();
    }
    $pool = TalentPool::whereName('Advisors')->sole();
    $origin = ($this->origin)(route('employer.pools.index', ['pool' => $pool->id]));
    $invite = ($this->send)($origin);
    $this->actingAs($this->candidate)->patch(route('candidate.invitations.respond', $invite), ['action' => 'accept'])->assertSessionHasNoErrors();
    $entry = ($this->apply)();
    $this->travel(3)->days();
    ($this->interview)(['application_submission_id' => $entry->id]);
    ($this->interview)(['application_submission_id' => $entry->id], 2);
    JobOffer::forceCreate([
        'owner_id' => $this->owner->id, 'candidate_id' => $this->candidate->id, 'employer_id' => $this->company->id,
        'job_listing_id' => $this->job->id, 'application_submission_id' => $entry->id, 'terms' => ['private terms'],
        'expires_at' => now()->addDay(), 'status' => 'accepted', 'hired_at' => now(), 'hiring_started_at' => $entry->created_at,
    ]);
    $report = $this->get($this->url)->assertOk()->assertSee('Advisors')->assertDontSee('Other pool')
        ->assertDontSee('Private work history')->assertDontSee('Private team note')->assertDontSee('private terms')->viewData('report');
    expect($report['pools'][$pool->id])->toMatchArray(['sent' => 1, 'accepted' => 1, 'converted' => 1, 'applications' => 1, 'interviews' => 1, 'hires' => 1])
        ->and($report['channels']['pool'])->toBe($report['totals']);
    $pool->delete();
    $report = $this->get($this->url)->assertOk()->assertDontSee('Advisors')->viewData('report');
    expect($report['pools'])->toBeEmpty()->and($report['channels']['pool']['hires'])->toBe(1);
});

test('a declined search invitation counts toward the denominator without an acceptance or application', function () {
    $invite = ($this->send)(($this->origin)(route('employer.search.index')));
    $this->actingAs($this->candidate)->patch(route('candidate.invitations.respond', $invite), ['action' => 'decline'])->assertSessionHasNoErrors();
    $report = $this->actingAs($this->owner)->get($this->url)->assertOk()->viewData('report');
    expect($report['channels']['search'])->toMatchArray(['sent' => 1, 'accepted' => 0, 'declined' => 1, 'converted' => 0]);
});

test('outcomes use their own dates and a direct application never counts as an acceptance', function () {
    ($this->send)(null);
    $this->travel(8)->days();
    $entry = ($this->apply)();
    $report = $this->get($this->url.'?days=7')->assertOk()->viewData('report');
    expect($report['channels']['invitation'])->toMatchArray(['sent' => 0, 'applications' => 1, 'accepted' => 0, 'converted' => 0]);
    $report = $this->get($this->url)->assertOk()->viewData('report');
    expect($report['channels']['invitation'])->toMatchArray(['sent' => 1, 'applications' => 1, 'accepted' => 0, 'converted' => 1]);
    $entry->forceFill(['withdrawn_at' => now()])->save();
    expect($this->get($this->url)->viewData('report')['totals'])->toMatchArray(['applications' => 0, 'converted' => 0]);
});

test('a sourced conversation counts completed interviews while unrelated applications stay separate', function () {
    $origin = ($this->origin)($this->suggestions);
    $this->postJson(route('employer.contacts.store', $this->profile->handle), [
        'origin' => $origin, 'employer_id' => $this->company->id, 'job_listing_id' => $this->job->id,
        'introduction' => 'We are looking for a great advisor for our team.',
    ])->assertCreated();
    $contact = ContactRequest::sole();
    $contact->forceFill(['status' => 'accepted'])->save();
    ($this->apply)();
    ($this->interview)(['contact_request_id' => $contact->id]);
    ($this->interview)(['contact_request_id' => $contact->id, 'status' => 'cancelled'], 2);
    $report = $this->get($this->url)->assertOk()->viewData('report');
    expect($report['engagement']['contacted'])->toBe(1)
        ->and($report['channels']['recommendation']['interviews'])->toBe(1)
        ->and($report['channels']['apply']['applications'])->toBe(1)
        ->and($report['totals']['converted'])->toBe(0);
});

test('a changed job or invalid source cannot take credit for a recommendation', function (bool $tamper) {
    $origin = ($this->origin)($this->suggestions);
    $other = JobListing::factory()->remote()->published()->for($this->company)->create();
    $invite = ($this->send)($tamper ? 'fake' : $origin, $tamper ? $this->job : $other);
    expect($invite->sourcing_channel)->toBeNull();
    $report = $this->get($this->url.'?listing='.$this->job->id)->assertOk()->viewData('report');
    expect($report['engagement']['engaged'])->toBe(0)->and($report['totals']['sent'])->toBe((int) $tamper);
})->with([true, false]);

test('a company owner must have advanced analytics and cannot access another company through a hiring seat', function () {
    ($this->send)(null);
    $other = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $other->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->actingAs($other)->get($this->url)->assertOk()->assertDontSee('Summit Motors');
    $this->get($this->url.'?company='.$this->company->id)->assertNotFound();
    $this->get($this->url.'?listing='.$this->job->id)->assertNotFound();
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    $second = Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner)->get($this->url.'?company='.$second->id.'&listing='.$this->job->id)->assertNotFound();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['enforce_plans' => true]])->save();
    $url = $this->url.'?company='.$this->company->id;
    $this->get($url)->assertOk()->assertSee('Compare plans')->assertViewHas('report', null)->assertDontSee('Results by channel');
    $this->company->planGrants()->forceCreate(['subscription_plan_id' => SubscriptionPlan::whereName('Pro')->sole()->id,
        'starts_at' => now(), 'ends_at' => now()->addDay()]);
    $this->get($url)->assertOk()->assertSee('Results by channel');
});
