<?php

use App\Jobs\NotifyEventAttendees;
use App\Models\CalendarConnection;
use App\Models\Employer;
use App\Models\EventRegistration;
use App\Models\HiringEvent;
use App\Models\Interview;
use App\Models\JobListing;
use App\Models\User;
use App\Services\InterviewScheduling;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Blue Motors']);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->second = User::factory()->create()->assignRole('candidate');
    $this->data = ['title' => 'Technician open house', 'description' => 'See the shop', 'instructions' => 'Join online',
        'format' => 'virtual', 'timezone' => 'America/Los_Angeles', 'starts_at' => '2027-01-20T10:00', 'ends_at' => '2027-01-20T13:00',
        'registration_closes_at' => '2027-01-19T10:00', 'capacity' => 1, 'registration' => 'native'];
    $this->actingAs($this->owner)->post(route('employer.events.store', $this->company), $this->data)->assertSessionHasNoErrors();
    $this->event = HiringEvent::sole();
    $this->patch(route('employer.events.change', $this->event), ['revision' => 1, 'action' => 'publish'])->assertSessionHasNoErrors();
    $this->event->refresh();
    $this->show = route('candidate.events.show', $this->event);
    $this->url = route('candidate.events.update', $this->event);
    $this->edit = route('employer.events.update', [$this->company, $this->event]);
    $this->slots = route('employer.events.slots', $this->event);
    $this->batch = ['revision' => 2, 'duration' => 30, 'count' => 3, 'start' => '2027-01-20T10:00'];
    $this->act = function (User $user, string $action = 'join', array $overrides = []) {
        $entry = $this->event->registrations()->where('user_id', $user->id)->first();

        return $this->actingAs($user)->post($this->url, $overrides + ['entry' => $entry?->id ?? 0, 'version' => $entry?->version ?? 0,
            'revision' => $this->event->fresh()->revision, 'action' => $action, 'consent' => '1']);
    };
});

test('discovery searches live events, hosts and eligible job titles without exposing guests or confidential jobs', function () {
    $event = $this->event;
    foreach (['Diesel mechanic' => false, 'Secret advisor' => true] as $title => $private) {
        $job = JobListing::factory()->published()->remote()->for($this->company)->create(['title' => $title, 'is_confidential' => $private]);
        $event->jobs()->attach($job);
    }
    ($this->act)($this->candidate)->assertSessionHasNoErrors();
    auth()->logout();
    foreach ([[], ['q' => 'Blue Motors'], ['q' => 'Diesel'], ['format' => 'virtual', 'days' => 30]] as $filter) {
        $this->get(route('events.index', $filter))->assertOk()->assertSee($event->title)->assertDontSee($this->candidate->name);
    }
    foreach ([['q' => 'Secret advisor'], ['format' => 'in_person'], ['days' => 7], ['location' => 'CA']] as $filter) {
        $this->get(route('events.index', $filter))->assertOk()->assertDontSee($event->title);
    }
    $this->get($event->publicUrl())->assertOk()->assertSee('Sign in to join waitlist')->assertDontSee($this->candidate->name);
    $this->get($this->show)->assertRedirect();
    $this->actingAs($this->candidate)->get(route('candidate.events.index'))->assertOk()->assertSee('Confirmed');
    $this->actingAs($this->owner)->get(route('employer.events.show', $event))->assertOk()->assertSee($this->candidate->name)->assertDontSee($this->candidate->email);
    $this->post($this->url)->assertForbidden();
    $this->patch(route('employer.events.change', $event), ['revision' => 2, 'action' => 'cancel'])->assertSessionHasNoErrors();
    $this->get(route('events.index'))->assertDontSee($event->title);
    $this->actingAs($this->candidate)->get($this->show)->assertSee('Event cancelled');
    $this->get(route('events.calendar', [$event, 'event']))->assertNotFound();
    $this->post($this->url, ['action' => 'join', 'consent' => 1, 'entry' => 0, 'version' => 0, 'revision' => 3])->assertNotFound();
});

test('a single seat requires consent, promotes FIFO and rejects duplicate or stale actions', function () {
    Queue::fake([NotifyEventAttendees::class]);
    $third = User::factory()->create()->assignRole('candidate');
    ($this->act)($this->candidate, 'join', ['consent' => '0'])->assertSessionHasErrors('consent');
    ($this->act)($this->candidate)->assertSessionHasNoErrors()->assertRedirect($this->show);
    ($this->act)($this->candidate, 'join', ['entry' => 0, 'version' => 0])->assertSessionHasErrors('event');
    ($this->act)($this->second)->assertSessionHasNoErrors();
    ($this->act)($third)->assertSessionHasNoErrors();
    $this->get($this->show)->assertSee('Waitlisted · #2')->assertDontSee($this->second->name);
    $this->get(route('events.calendar', [$this->event, 'event']))->assertNotFound();
    ($this->act)($this->candidate, 'cancel')->assertSessionHasNoErrors();
    expect($this->event->confirmed()->sole()->user_id)->toBe($this->second->id);
    Queue::assertPushed(NotifyEventAttendees::class, function ($job) {
        $job->handle();
        $job->handle();

        return $job->action === 'promoted';
    });
    expect($this->second->notifications()->where('topic', 'hiring_events')->count())->toBe(2);
    ($this->act)($this->second, 'cancel', ['version' => 1])->assertSessionHasErrors('event');
    ($this->act)($this->candidate)->assertSessionHasNoErrors();
    $this->get($this->show)->assertSee('Waitlisted · #2');
    $this->actingAs($this->owner)->put($this->edit, ['capacity' => 2, 'revision' => 2] + $this->data)->assertSessionHasNoErrors();
    expect($this->event->waiting()->sole()->user_id)->toBe($this->candidate->id);
    $this->put($this->edit, ['revision' => 3] + $this->data)->assertSessionHasErrors('capacity');
    $this->put($this->edit, ['revision' => 3, 'starts_at' => '2027-01-20T09:00'] + $this->data)->assertSessionHasErrors('schedule');
    $this->put($this->edit, ['revision' => 3, 'registration' => 'instructions'] + $this->data)->assertSessionHasErrors('schedule');
});

test('interview slots are exclusive, replaceable and released with the RSVP and calendars are private', function () {
    $this->post($this->slots, $this->batch)->assertSessionHasNoErrors();
    [$first,$second,$last] = $this->event->slots()->get();
    $this->post($this->slots, $this->batch)->assertSessionHasErrors('start');
    $this->post($this->slots, ['start' => '2027-01-20T12:00'] + $this->batch)->assertSessionHasErrors('start');
    $this->post($this->slots, ['revision' => 2, 'remove' => $last->id])->assertSessionHasNoErrors();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->post($this->slots, $this->batch)->assertNotFound();
    ($this->act)($this->candidate)->assertSessionHasNoErrors();
    $this->get($this->show)->assertOk()->assertSee('Book interview');
    ($this->act)($this->candidate, 'book', ['slot' => $first->id])->assertSessionHasNoErrors();
    $this->get(route('events.calendar', [$this->event, 'interview']))->assertOk()->assertSee('DTSTART:20270120T180000Z')->assertSee('DTEND:20270120T183000Z');
    $this->get(route('events.calendar', [$this->event, 'event']))->assertOk()->assertSee('DTEND:20270120T210000Z')->assertSee('CLASS:PRIVATE');
    $this->actingAs($this->owner)->get(route('employer.events.show', $this->event))->assertOk()->assertSee($this->candidate->name);
    $hostFile = route('events.calendar', [$this->event, 'interview', 'booking' => $first->booking()->sole()->id]);
    $this->get($hostFile)->assertOk()->assertSee('DTSTART:20270120T180000Z');
    $this->actingAs($this->second)->get($hostFile)->assertNotFound();
    $this->actingAs($this->owner)->post($this->slots, ['revision' => 2, 'remove' => $first->id])->assertSessionHasErrors('slot');
    ($this->act)($this->second)->assertSessionHasNoErrors();
    ($this->act)($this->second, 'book', ['slot' => $second->id])->assertForbidden();
    $this->actingAs($this->owner)->put($this->edit, ['revision' => 2, 'capacity' => 2] + $this->data)->assertSessionHasNoErrors();
    ($this->act)($this->second, 'book', ['slot' => $first->id])->assertSessionHasErrors('slot');
    ($this->act)($this->candidate, 'book', ['slot' => $second->id])->assertSessionHasNoErrors();
    ($this->act)($this->second, 'book', ['slot' => $first->id])->assertSessionHasNoErrors();
    ($this->act)($this->candidate, 'book', ['slot' => $first->id])->assertSessionHasErrors('slot');
    expect($second->booking()->sole()->user_id)->toBe($this->candidate->id);
    ($this->act)($this->candidate, 'release')->assertSessionHasNoErrors();
    $this->get(route('events.calendar', [$this->event, 'interview']))->assertNotFound();
    ($this->act)($this->second, 'cancel')->assertSessionHasNoErrors();
    expect(EventRegistration::whereNotNull('slot_id')->count())->toBe(0)->and($this->event->confirmed()->count())->toBe(1);
});

test('calendar conflicts reject replacement bookings without releasing the original time', function () {
    $this->post($this->slots, $this->batch);
    [$first,$second] = $this->event->slots()->get();
    ($this->act)($this->candidate);
    ($this->act)($this->candidate, 'book', ['slot' => $first->id])->assertSessionHasNoErrors();
    config(['services.calendars.google' => ['client_id' => 'id', 'client_secret' => 'test']]);
    CalendarConnection::forceCreate(['user_id' => $this->owner->id, 'provider' => 'google', 'access_token' => 'fake',
        'refresh_token' => 'fake', 'expires_at' => now()->addHour()]);
    Http::fake(['https://www.googleapis.com/*' => Http::response(['calendars' => ['primary' => ['busy' => [
        ['start' => '2027-01-20T18:30:00Z', 'end' => '2027-01-20T19:00:00Z'],
    ]]]])]);
    ($this->act)($this->candidate, 'book', ['slot' => $second->id])->assertSessionHasErrors('calendar');
    expect($first->booking()->sole()->user_id)->toBe($this->candidate->id);
    Http::assertSentCount(1);
});

test('a confirmed event interview blocks conflicting interview scheduling for both participants until cancellation', function () {
    $this->post($this->slots, $this->batch);
    $slot = $this->event->slots()->first();
    ($this->act)($this->candidate);
    ($this->act)($this->candidate, 'book', ['slot' => $slot->id])->assertSessionHasNoErrors();
    $meeting = new Interview;
    $meeting->duration = 30;
    foreach ([$this->candidate, $this->owner] as $user) {
        expect(InterviewScheduling::conflicts($meeting, $user, $slot->starts_at))->toBeTrue();
        expect(InterviewScheduling::conflicts($meeting, $user, $slot->ends_at))->toBeFalse();
    }
    expect(InterviewScheduling::conflicts($meeting, $this->second, $slot->starts_at))->toBeFalse();
    $this->actingAs($this->owner)->patch(route('employer.events.change', $this->event), ['revision' => 2, 'action' => 'cancel']);
    expect(InterviewScheduling::conflicts($meeting, $this->candidate, $slot->starts_at))->toBeFalse();
});

test('the cutoff stops new registrations and promotions while confirmed guests can still withdraw', function () {
    ($this->act)($this->candidate);
    ($this->act)($this->second);
    $this->travelTo(CarbonImmutable::parse('2027-01-19 18:00 UTC'));
    ($this->act)($this->candidate, 'cancel')->assertSessionHasNoErrors();
    ($this->act)($this->candidate)->assertSessionHasErrors('event');
    expect($this->event->waiting()->count())->toBe(1)->and($this->event->confirmed()->count())->toBe(0);
});

test('external signup and instructions-only events never collect native registrations', function () {
    foreach (['external', 'instructions'] as $i => $mode) {
        $this->actingAs($this->owner)->put($this->edit, ['revision' => $i + 2, 'registration' => $mode, 'registration_url' => 'https://example.org/register'] + $this->data)->assertSessionHasNoErrors();
        ($this->act)($this->candidate)->assertNotFound();
        $this->get($this->show)->assertNotFound();
        expect($this->event->fresh()->registration_url)->toBe($i ? null : 'https://example.org/register');
    }
});
