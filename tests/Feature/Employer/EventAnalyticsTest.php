<?php

use App\Enums\HiringStage;
use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\HiringEvent;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-20 18:15 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Oakland Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->createEvent = fn (int $days, array $fields = []) => HiringEvent::forceCreate($fields + [
        'title' => 'Service day '.$days, 'slug' => 'service-day', 'employer_id' => $this->company->id,
        'owner_id' => $this->owner->id, 'format' => 'virtual', 'description' => 'Meet our team', 'instructions' => 'Register online',
        'timezone' => 'America/Chicago', 'starts_at' => now()->subDays($days), 'ends_at' => now()->subDays($days)->addHour(),
        'published_at' => now()->subDays($days + 5), 'accept_rsvps' => true,
    ]);
    $this->event = ($this->createEvent)(9);
    $this->url = route('employer.analytics.events');
    $this->report = fn ($filters = []) => $this->get(route('employer.analytics.events', $filters))->assertOk()->viewData('report');
    $this->register = fn ($event, $user = null, $fields = []) => $event->registrations()->forceCreate($fields + [
        'user_id' => ($user ?? User::factory()->create()->assignRole('candidate'))->id, 'status' => 'confirmed', 'created_at' => $event->starts_at->subDay(),
    ]);
    $this->visit = fn ($event, $entry, $fields = []) => $event->visits()->forceCreate($fields + [
        'event_registration_id' => $entry->id, 'checked_in_at' => $event->starts_at, 'notes' => 'Private interview notes',
    ]);
    $this->actingAs($this->owner);
});

test('attendance reconciles confirmed guests with explicit no-shows, walk-ins, waitlist admissions and overdue work', function () {
    $event = $this->event;
    $slot = $event->slots()->forceCreate(['starts_at' => $event->starts_at, 'ends_at' => $event->ends_at]);
    $entry = ($this->register)($event, $this->candidate, ['source' => 'flyer', 'slot_id' => $slot->id]);
    ($this->visit)($event, $entry, ['interview' => 'completed', 'follow_up_on' => now()->subDay(), 'completed_at' => now()]);
    ($this->visit)($event, ($this->register)($event), ['checked_in_at' => null]);
    ($this->register)($event);
    ($this->register)($event, null, ['status' => 'waiting']);
    ($this->register)($event, null, ['status' => 'cancelled']);
    ($this->visit)($event, ($this->register)($event), ['from_waitlist' => true, 'interview' => 'queued']);
    $event->visits()->forceCreate(['walk_in_key' => (string) Str::uuid(), 'guest_name' => 'Private guest', 'guest_email' => 'private@example.test',
        'checked_in_at' => $event->starts_at, 'follow_up_on' => now()->subDay(), 'interview' => 'completed']);
    $event->invitations()->forceCreate(['sender_id' => $this->owner->id, 'user_id' => $this->candidate->id, 'created_at' => $event->starts_at->subDays(2), 'message' => 'Private invite']);
    DB::table('event_share_totals')->insert(['hiring_event_id' => $event->id, 'channel' => 'flyer', 'visits' => 8]);
    $report = $this->get($this->url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('50%')->assertSee('Flyer QR')->assertDontSee('Private guest')->assertDontSee('Private interview notes')
        ->assertDontSee('Private invite')->assertDontSee('private@example.test')->assertDontSee($this->candidate->email)->viewData('report');
    expect($report['totals'])->toMatchArray(['confirmed' => 4, 'registeredHere' => 2, 'attended' => 3, 'walkIns' => 1, 'waiting' => 1, 'admitted' => 1,
        'unmarked' => 1, 'cancelled' => 1, 'absent' => 1, 'slots' => 1, 'booked' => 1, 'interviews' => 2, 'scheduledCompleted' => 1, 'queued' => 1,
        'followed' => 1, 'pending' => 1, 'overdue' => 1, 'invited' => 1, 'inviteSignups' => 1, 'inviteAttendance' => 1])
        ->and($report['channels']['flyer'])->toBe(['visits' => 8, 'confirmed' => 1, 'attended' => 1]);
    $entry->visit->delete();
    expect(($this->report)()['totals'])->toMatchArray(['attended' => 2, 'unmarked' => 2, 'scheduledCompleted' => 0]);
});

test('periods use event starts and a single published event can be reviewed outside the selected range', function () {
    $future = ($this->createEvent)(-2);
    $past = ($this->createEvent)(44, ['accept_rsvps' => false]);
    $cancelled = ($this->createEvent)(2, ['cancelled_at' => now()]);
    $draft = ($this->createEvent)(3, ['published_at' => null]);
    ($this->register)($future);
    expect(($this->report)(['days' => 7])['rows'])->toBeEmpty()
        ->and(array_keys(($this->report)()['rows']))->toBe([$this->event->id])
        ->and(count(($this->report)(['days' => 90])['rows']))->toBe(2)
        ->and(($this->report)(['event' => $future->id])['totals']['confirmed'])->toBe(1);
    $this->get($this->url.'?event='.$future->id)->assertOk()->assertSee('Pending');
    $this->get($this->url.'?days=7')->assertSee('No events started');
    $this->get($this->url.'?event='.$past->id)->assertOk()->assertSee('Full event history');
    foreach ([$cancelled, $draft] as $event) {
        $this->get($this->url.'?event='.$event->id)->assertNotFound();
    }
    $this->getJson($this->url.'?days=180')->assertUnprocessable();
});

test('only the approved owner with advanced analytics can see the report', function () {
    $other = Employer::factory()->active()->for($this->owner)->create();
    $this->get($this->url.'?company='.$other->id.'&event='.$this->event->id)->assertNotFound();
    $outsider = User::factory()->create()->assignRole('employer');
    $this->actingAs($outsider)->get($this->url.'?event='.$this->event->id)->assertNotFound();
    $this->get($this->url.'?company='.$this->company->id)->assertNotFound();
    $this->get($this->url)->assertSee('Company approval required');
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['enforce_plans' => true]])->save();
    $url = $this->url.'?company='.$this->company->id;
    $this->actingAs($this->owner)->get($url)->assertSee('Compare plans')->assertViewHas('report', null)->assertDontSee('RSVP attendance');
    $this->company->planGrants()->forceCreate(['subscription_plan_id' => SubscriptionPlan::whereName('Pro')->sole()->id,
        'starts_at' => now(), 'ends_at' => now()->addDay()]);
    $this->get($url)->assertOk()->assertSee('RSVP attendance');
});

test('repeat visits and revised offers credit just the last eligible visit before the original offer', function () {
    $job = JobListing::factory()->published()->remote()->for($this->company)->create(['link_type' => LinkType::OnSite, 'apply_url' => null]);
    $application = ApplicationSubmission::forceCreate(['job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => $job->title, 'company_name' => $this->company->name, 'applicant' => ['name' => 'Private name', 'email' => $this->candidate->email]]);
    $card = PipelineEntry::forceCreate(['user_id' => $this->owner->id, 'application_submission_id' => $application->id, 'job_listing_id' => $job->id,
        'employer_id' => $this->company->id, 'stage' => HiringStage::Hired]);
    $winner = ($this->createEvent)(5);
    $late = ($this->createEvent)(2);
    foreach ([$this->event, $winner, $late] as $event) {
        $event->jobs()->attach($job);
        ($this->visit)($event, ($this->register)($event, $this->candidate), ['pipeline_entry_id' => $card->id]);
    }
    expect(($this->report)()['totals'])->toMatchArray(['links' => 3, 'hires' => 0]);
    $fields = ['owner_id' => $this->owner->id, 'candidate_id' => $this->candidate->id, 'employer_id' => $this->company->id,
        'job_listing_id' => $job->id, 'application_submission_id' => $application->id, 'terms' => ['fields' => ['start' => '2027-01-20', 'zone' => 'America/Chicago', 'location' => 'Private terms']], 'expires_at' => now()->addDay()];
    JobOffer::forceCreate($fields + ['created_at' => now()->subDays(4), 'superseded_at' => now()->subDay()]);
    $offer = JobOffer::forceCreate($fields + ['revision' => 2, 'created_at' => now()->subDay(), 'status' => 'accepted', 'hired_at' => now(),
        'pipeline_entry_id' => $card->id, 'hiring_started_at' => now()->subDays(5)]);
    $hire = $offer->newHire()->forceCreate(['stage' => 'ready']);
    $hire->forceFill(['employer_confirmed_at' => now()])->save();
    expect(($this->report)()['totals']['starts'])->toBe(0);
    $hire->forceFill(['candidate_confirmed_at' => now()])->save();
    $report = $this->get($this->url)->assertOk()->assertDontSee('Private terms')->assertDontSee('Private name')->viewData('report');
    expect($report['totals'])->toMatchArray(['links' => 3, 'offers' => 1, 'accepted' => 1, 'hires' => 1, 'starts' => 1])
        ->and($report['jobs'][$job->id]['hires'])->toBe(1)
        ->and($report['rows'][$winner->id]['hires'])->toBe(1)
        ->and(($this->report)(['event' => $winner->id])['totals']['hires'])->toBe(1)
        ->and(($this->report)(['event' => $this->event->id])['totals']['hires'])->toBe(0)
        ->and(($this->report)(['event' => $late->id])['totals']['offers'])->toBe(0);
    $application->forceFill(['withdrawn_at' => now()])->save();
    expect(($this->report)()['totals'])->toMatchArray(['links' => 0, 'hires' => 0]);
});

test('blocked registrants are not included in attendance or interview counts', function () {
    ($this->visit)($this->event, ($this->register)($this->event, $this->candidate), ['interview' => 'completed']);
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'private-guest', 'display_name' => 'Private guest', 'headline' => 'Technician', 'visibility' => 'employers']);
    ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id, 'sender_id' => $this->owner->id,
        'status' => 'blocked', 'introduction' => 'Hello']);
    expect(($this->report)()['totals'])->toMatchArray(['confirmed' => 0, 'attended' => 0, 'interviews' => 0]);
});
