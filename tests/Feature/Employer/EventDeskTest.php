<?php

use App\Enums\HiringStage;
use App\Enums\NoticeTopic;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\EventVisit;
use App\Models\HiringEvent;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\User;
use App\Notifications\PortalNotice;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-20 18:15 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->event = HiringEvent::forceCreate(['title' => 'Service open house', 'slug' => 'service-open-house', 'employer_id' => $this->company->id,
        'owner_id' => $this->owner->id, 'format' => 'virtual', 'description' => 'Meet our team', 'instructions' => 'Register online',
        'timezone' => 'America/Chicago', 'starts_at' => now()->subMinutes(15), 'ends_at' => now()->addHour(),
        'published_at' => now()->subDay(), 'accept_rsvps' => true, 'capacity' => 1])->refresh();
    $this->entry = $this->event->registrations()->forceCreate(['user_id' => $this->candidate->id, 'status' => 'confirmed']);
    $this->desk = route('employer.events.desk', $this->event);
    $this->attendance = route('employer.events.attendance', $this->event);
    $this->walk = route('employer.events.walk-in', $this->event);
    $this->guest = ['revision' => 1, 'name' => 'Guest Smith', 'key' => (string) Str::uuid(), 'consent' => 1];
    $this->check = ['revision' => 1, 'version' => 1, 'entry' => $this->entry->id, 'action' => 'check'];
    $this->arrive = function () {
        $this->post($this->attendance, $this->check)->assertSessionHasNoErrors();

        return EventVisit::sole();
    };
    $this->job = JobListing::factory()->remote()->published()->for($this->company)->create();
    $this->event->jobs()->attach($this->job);
    $this->link = ['revision' => 1, 'version' => 1, 'job' => $this->job->id, 'stage' => 'interviewing'];
    $this->application = fn () => ApplicationSubmission::forceCreate([
        'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => $this->job->title, 'company_name' => $this->company->name, 'applicant' => ['name' => 'Private Name', 'email' => $this->candidate->email],
    ]);
    $this->actingAs($this->owner);
});

test('the host can check in and correct a guest but stale actions, other employers and cancelled events cannot change attendance', function () {
    $this->get($this->desk)->assertOk()->assertSee($this->candidate->name)->assertDontSee($this->candidate->email);
    $this->post($this->attendance, ['revision' => 9] + $this->check)->assertSessionHasErrors('event');
    $visit = ($this->arrive)();
    $this->post($this->attendance, $this->check)->assertSessionHasErrors('entry');
    $this->get($this->desk.'?tab=here')->assertSee($this->candidate->name);
    $url = route('employer.events.visit', [$this->event, $visit]);
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($url)->assertNotFound();
    $this->post($this->attendance, $this->check)->assertNotFound();
    $this->actingAs($this->owner)->patch($url, ['action' => 'undo'] + $this->check)->assertSessionHasNoErrors();
    expect(EventVisit::count())->toBe(0);
    $this->post($this->attendance, $this->check)->assertSessionHasErrors('entry');
    $this->event->forceFill(['cancelled_at' => now()])->save();
    $this->get($this->desk)->assertNotFound();
    $this->post($this->walk, $this->guest)->assertNotFound();
    $this->event->forceFill(['published_at' => null, 'cancelled_at' => null])->save();
    $this->get($this->desk)->assertNotFound();
});

test('early check-in protects the seat and booked slot and locks event edits until corrected', function () {
    $this->travelTo($this->event->starts_at->subMinutes(61));
    $this->post($this->attendance, $this->check)->assertSessionHasErrors('event');
    $this->travelTo($this->event->starts_at->subMinutes(30));
    $this->post($this->attendance, ['action' => 'absent'] + $this->check)->assertSessionHasErrors('event');
    ($this->arrive)();
    expect($this->event->editable())->toBeFalse();
    $this->actingAs($this->candidate)->get(route('candidate.events.show', $this->event))->assertOk()->assertSee('Checked in')->assertDontSee('Cancel RSVP');
    $this->post(route('candidate.events.update', $this->event), ['action' => 'cancel', 'version' => 2] + $this->check)->assertSessionHasErrors('event');
    expect($this->entry->fresh()->status)->toBe('confirmed');
});

test('a no-show frees exactly one seat and undo cannot overbook it', function () {
    $wait = $this->event->registrations()->forceCreate(['user_id' => User::factory()->create()->assignRole('candidate')->id, 'status' => 'waiting']);
    $admit = ['action' => 'admit', 'entry' => $wait->id] + $this->check;
    $this->post($this->attendance, $admit)->assertSessionHasErrors('capacity');
    $this->post($this->walk, $this->guest)->assertSessionHasErrors('capacity');
    $this->post($this->attendance, ['action' => 'absent'] + $this->check)->assertSessionHasNoErrors();
    $this->post($this->attendance, $admit)->assertSessionHasNoErrors();
    expect($this->event->seatsUsed())->toBe(1)->and($wait->fresh()->status)->toBe('confirmed');
    $this->patch(route('employer.events.visit', [$this->event, $this->entry->visit]), ['action' => 'undo'] + $this->check)->assertSessionHasErrors('capacity');
    $this->patch(route('employer.events.visit', [$this->event, $wait->visit]), ['action' => 'undo'] + $this->check)->assertSessionHasNoErrors();
    expect($wait->fresh()->status)->toBe('waiting')->and($this->event->seatsUsed())->toBe(0);
});

test('walk-ins need permission, are encrypted and never matched to a candidate account by email', function () {
    $this->event->forceFill(['capacity' => 2])->save();
    $data = ['email' => $this->candidate->email] + $this->guest;
    $this->post($this->walk, ['consent' => 0] + $data)->assertSessionHasErrors('consent');
    $this->post($this->walk, $data)->assertSessionHasErrors('permission');
    $this->post($this->walk, ['permission' => 1] + $data)->assertSessionHasNoErrors();
    $this->post($this->walk, ['permission' => 1] + $data)->assertSessionHasErrors('key');
    $visit = EventVisit::sole();
    expect($visit->event_registration_id)->toBeNull()->and($visit->getRawOriginal('guest_email'))->not->toBe($data['email'])
        ->and($visit->getRawOriginal('guest_name'))->not->toBe($data['name']);
    $this->get($this->desk.'?tab=here&q=smith')->assertOk()->assertSee('Guest Smith')->assertDontSee($data['email']);
    $this->get(route('employer.events.visit', [$this->event, $visit]))->assertSee('Email guest')->assertDontSee('Link to pipeline');
    $this->post(route('employer.events.visit.pipeline', [$this->event, $visit]), $this->link)->assertNotFound();
    $this->travelTo($this->event->ends_at->addDay());
    $this->post($this->walk, $this->guest)->assertSessionHasErrors('event');
});

test('scheduled interviews retain the slot, keep notes private and suppress stale follow-up reminders', function () {
    $slot = $this->event->slots()->forceCreate(['starts_at' => $this->event->starts_at, 'ends_at' => now()]);
    $this->entry->forceFill(['slot_id' => $slot->id])->save();
    $visit = ($this->arrive)();
    $url = route('employer.events.visit', [$this->event, $visit]);
    $this->get($url)->assertOk()->assertSee('Booked');
    $this->get($this->desk.'?tab=queue')->assertSee($this->candidate->name);
    $data = ['action' => 'interview', 'interview' => 'completed', 'notes' => 'Owner feedback only'] + $this->check;
    $this->patch($url, $data)->assertSessionHasNoErrors();
    $this->patch($url, $data)->assertSessionHasErrors('version');
    $this->get($this->desk.'?tab=queue')->assertDontSee($this->candidate->name);
    expect($visit->refresh()->getRawOriginal('notes'))->not->toBe($data['notes'])->and($visit->interviewed_at)->not->toBeNull();
    $this->actingAs($this->candidate)->get(route('candidate.events.show', $this->event))->assertDontSee('Owner feedback only');
    $this->actingAs($this->owner)->patch($url, ['action' => 'schedule', 'version' => 2, 'date' => '2027-01-21'] + $this->check)->assertSessionHasNoErrors();
    $this->travelTo(CarbonImmutable::parse('2027-01-21 13:55 UTC'));
    $this->artisan('events:remind')->expectsOutput('0 new reminders.');
    $this->travel(5)->minutes();
    $this->artisan('events:remind --dry-run')->expectsOutput('1 due records.');
    $this->artisan('events:remind')->expectsOutput('1 new reminders.');
    $this->artisan('events:remind')->expectsOutput('0 new reminders.');
    $notice = new PortalNotice(NoticeTopic::EventReminders, $this->owner->notifications()->sole()->data);
    expect($notice->isActionable($this->owner, true))->toBeTrue()->and($this->candidate->notifications()->count())->toBe(0);
    $this->get($this->desk.'?tab=follow')->assertSee($this->candidate->name);
    $this->patch($url, ['action' => 'complete', 'version' => 3] + $this->check)->assertSessionHasNoErrors();
    expect($notice->isActionable($this->owner, true))->toBeFalse();
    $this->get($this->desk.'?tab=follow')->assertDontSee($this->candidate->name);
});

test('only event openings with eligible sources can enter recruiting, and existing stages and notes are preserved', function () {
    $visit = ($this->arrive)();
    $url = route('employer.events.visit.pipeline', [$this->event, $visit]);
    $this->post($url, $this->link)->assertNotFound();
    $application = ($this->application)();
    $this->post($url, ['job' => JobListing::factory()->remote()->published()->for($this->company)->create()->id] + $this->link)->assertNotFound();
    $this->get(route('employer.events.visit', [$this->event, $visit]))->assertOk()->assertSee('Link to pipeline');
    $entry = PipelineEntry::forceCreate(['user_id' => $this->owner->id, 'application_submission_id' => $application->id, 'job_listing_id' => $this->job->id,
        'employer_id' => $this->company->id, 'stage' => HiringStage::Offer]);
    $entry->record(note: 'Keep original feedback');
    $this->post($url, $this->link)->assertSessionHasNoErrors();
    expect($visit->fresh()->pipeline_entry_id)->toBe($entry->id)->and(PipelineEntry::sole()->stage)->toBe(HiringStage::Offer)
        ->and($entry->activities()->count())->toBe(1);
    $this->get(route('employer.events.visit', [$this->event, $visit]))->assertSee('Open pipeline card');
});

test('a fresh application can be linked without a public profile and withdrawal removes eligibility', function () {
    $visit = ($this->arrive)();
    $url = route('employer.events.visit.pipeline', [$this->event, $visit]);
    $application = ($this->application)();
    $application->forceFill(['withdrawn_at' => now()])->save();
    $this->post($url, $this->link)->assertNotFound();
    $application->forceFill(['withdrawn_at' => null])->save();
    $this->post($url, $this->link)->assertSessionHasNoErrors();
    expect(PipelineEntry::sole()->application_submission_id)->toBe($application->id);
});

test('unscheduled interviews can join the queue, start and finish without double booking a slot', function () {
    $visit = ($this->arrive)();
    $url = route('employer.events.visit', [$this->event, $visit]);
    $this->patch($url, ['action' => 'interview', 'interview' => 'missed'] + $this->check)->assertSessionHasErrors('interview');
    foreach (['queued', 'interviewing', 'completed'] as $index => $status) {
        $this->patch($url, ['version' => $index + 1, 'action' => 'interview', 'interview' => $status] + $this->check)->assertSessionHasNoErrors();
        expect(EventVisit::interviewQueue()->count())->toBe($index === 2 ? 0 : 1);
    }
    expect($this->entry->fresh()->slot_id)->toBeNull();
});

test('accepted contacts have messaging and profile recruiting options and a block removes the guest', function () {
    $visit = ($this->arrive)();
    $profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'sam-hill', 'display_name' => 'Sam Hill', 'headline' => 'Mechanic',
        'skills' => 'Diesel', 'visibility' => 'employers', 'intro' => 'Experienced mechanic']);
    $contact = ContactRequest::forceCreate(['candidate_profile_id' => $profile->id, 'employer_id' => $this->company->id, 'sender_id' => $this->owner->id,
        'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Welcome']);
    $url = route('employer.events.visit', [$this->event, $visit]);
    $this->get($url)->assertSee('Message candidate')->assertSee('Link to pipeline');
    $this->post(route('employer.events.visit.pipeline', [$this->event, $visit]), $this->link)->assertSessionHasNoErrors();
    expect(PipelineEntry::sole()->candidate_profile_id)->toBe($profile->id)->and(PipelineEntry::sole()->stage)->toBe(HiringStage::Interviewing);
    $contact->forceFill(['status' => 'blocked'])->save();
    $this->get($url)->assertNotFound();
    $this->get($this->desk.'?tab=here')->assertDontSee($this->candidate->name);
});
