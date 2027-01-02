<?php

use App\Jobs\NotifyEventAttendees;
use App\Models\Employer;
use App\Models\EventVisit;
use App\Models\HiringEvent;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->host = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->host)->create(['keep_careers_live' => true]);
    $this->first = User::factory()->create()->assignRole('candidate');
    $this->second = User::factory()->create()->assignRole('candidate');
    $this->store = route('employer.events.store', $this->company);
    $this->data = [
        'title' => 'Explore the service bays', 'description' => 'Meet the shop foreman.', 'instructions' => 'Use the front entrance.',
        'visit_type' => 'shop_tour', 'visitor_requirements' => 'Wear closed shoes.',
        'format' => 'in_person', 'venue' => 'Summit Garage', 'address' => '100 Main Street', 'zip_code' => '92555',
        'timezone' => 'America/Los_Angeles', 'starts_at' => '2027-01-20T10:00', 'ends_at' => '2027-01-20T11:00',
        'capacity' => 1, 'registration' => 'native',
    ];
    $this->actingAs($this->host);
    $this->publish = function (array $changes = []) {
        $this->post($this->store, $changes + $this->data)->assertSessionHasNoErrors();
        $event = HiringEvent::sole();
        $this->patch(route('employer.events.change', $event), ['revision' => 1, 'action' => 'publish'])->assertSessionHasNoErrors();
        $this->event = $event->refresh();
        $this->edit = route('employer.events.update', [$this->company, $event]);
        $this->calendar = route('events.calendar', [$event, 'event']);
    };
    $this->reserve = function (User $user, array $changes = []) {
        $entry = $this->event->registrations()->where('user_id', $user->id)->first();

        return $this->actingAs($user)->post(route('candidate.events.update', $this->event), $changes + [
            'entry' => $entry?->id ?? 0, 'version' => $entry?->version ?? 0, 'revision' => 2, 'action' => 'join', 'consent' => 1,
        ]);
    };
});

test('visits require a physical workplace, visitor requirements and limited native reservations', function () {
    $this->post($this->store, [
        'format' => 'virtual', 'registration' => 'instructions', 'capacity' => null, 'visitor_requirements' => null,
    ] + $this->data)->assertSessionHasErrors(['format', 'registration', 'capacity', 'visitor_requirements']);
    $this->post($this->store, ['visit_type' => 'unknown'] + $this->data)->assertSessionHasErrors('visit_type');
    $this->post($this->store, ['registration' => 'external'] + $this->data)->assertSessionHasErrors('registration');
    expect(HiringEvent::count())->toBe(0);
    ($this->publish)();
    $this->get($this->company->publicUrl())->assertOk()->assertSee('Shop tours and workplace visits')->assertSee('One-on-one');
    $this->get(route('events.index', ['format' => 'visits']))->assertSee($this->event->title);
    $this->get(route('events.index', ['format' => 'workplace_visit']))->assertDontSee($this->event->title);
    $this->get(route('employer.events.show', $this->event))->assertDontSee('Interview slots');
    $this->post(route('employer.events.slots', $this->event), [
        'revision' => 2, 'duration' => 30, 'count' => 1, 'start' => $this->data['starts_at'],
    ])->assertNotFound();
    $this->put($this->edit, ['revision' => 2, 'visit_type' => null, 'visitor_requirements' => null] + $this->data)->assertSessionHasErrors('visit_type');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get(route('employer.events.show', $this->event))->assertNotFound();
});

test('one-on-one tours promote the next visitor on cancellation and keep calendar access private', function () {
    Queue::fake([NotifyEventAttendees::class]);
    ($this->publish)();
    $this->get($this->calendar)->assertOk()->assertSee('Wear closed shoes.')->assertSee('DTSTART:20270120T180000Z');
    ($this->reserve)($this->first, ['consent' => 0])->assertSessionHasErrors('consent');
    ($this->reserve)($this->first)->assertSessionHasNoErrors();
    $this->get($this->calendar)->assertOk()->assertDontSee($this->first->email);
    ($this->reserve)($this->second)->assertSessionHasNoErrors();
    $this->get($this->calendar)->assertNotFound();
    $this->get($this->event->publicUrl())->assertSee('Wear closed shoes.')->assertDontSee($this->first->name);
    expect($this->event->waiting()->sole()->user_id)->toBe($this->second->id);
    $this->actingAs($this->host)->put($this->edit, ['revision' => 2, 'capacity' => 4] + $this->data)->assertSessionHasErrors('capacity');
    ($this->reserve)($this->first, ['action' => 'cancel'])->assertSessionHasNoErrors();
    $this->get($this->calendar)->assertNotFound();
    $this->actingAs($this->second)->get($this->calendar)->assertOk();
    expect($this->event->confirmed()->sole()->user_id)->toBe($this->second->id);
    Queue::assertPushed(NotifyEventAttendees::class, fn ($job) => $job->action === 'promoted');
});

test('group visits remind only the host and confirmed visitors and stop on host cancellation', function () {
    Queue::fake([NotifyEventAttendees::class]);
    ($this->publish)(['visit_type' => 'workplace_visit', 'capacity' => 2]);
    ($this->reserve)($this->first)->assertSessionHasNoErrors();
    ($this->reserve)($this->second)->assertSessionHasNoErrors();
    $waiting = User::factory()->create()->assignRole('candidate');
    ($this->reserve)($waiting)->assertSessionHasNoErrors();
    $this->travelTo($this->event->starts_at->subDay());
    $this->artisan('events:remind')->expectsOutput('3 new reminders.');
    $this->artisan('events:remind')->expectsOutput('0 new reminders.');
    expect($waiting->notifications()->where('topic', 'event_reminders')->count())->toBe(0)
        ->and($this->first->notifications()->where('topic', 'event_reminders')->sole()->data['title'])->toBe('Workplace visit in 24 hours');
    $this->actingAs($this->host)->patch(route('employer.events.change', $this->event), ['action' => 'cancel', 'revision' => 2])->assertSessionHasNoErrors();
    Queue::assertPushed(NotifyEventAttendees::class, fn ($job) => $job->action === 'cancelled');
    $this->travelTo($this->event->starts_at->subHour());
    $this->artisan('events:remind')->expectsOutput('0 new reminders.');
    $this->get($this->company->publicUrl())->assertDontSee($this->event->title);
    $this->actingAs($this->first)->get($this->calendar)->assertNotFound();
});

test('hosts can record or correct attendance without converting visitors into recruits', function () {
    ($this->publish)(['capacity' => 2]);
    ($this->reserve)($this->first)->assertSessionHasNoErrors();
    ($this->reserve)($this->second)->assertSessionHasNoErrors();
    $this->travelTo($this->event->starts_at);
    $this->actingAs($this->host)->get(route('employer.events.desk', $this->event))
        ->assertOk()->assertSee($this->first->name)->assertDontSee('Add walk-in')->assertDontSee('Interview queue');
    $this->post(route('employer.events.walk-in', $this->event), ['revision' => 2, 'name' => 'Visitor', 'key' => (string) Str::uuid(), 'consent' => 1])->assertForbidden();
    foreach ($this->event->confirmed()->get() as $entry) {
        $this->post(route('employer.events.attendance', $this->event), [
            'revision' => 2, 'entry' => $entry->id, 'version' => 1, 'action' => $entry->user_id === $this->first->id ? 'check' : 'absent',
        ])->assertSessionHasNoErrors();
    }
    expect(EventVisit::whereNull('checked_in_at')->count())->toBe(1);
    $visit = EventVisit::whereNotNull('checked_in_at')->sole();
    $url = route('employer.events.visit', [$this->event, $visit]);
    $pipeline = route('employer.events.visit.pipeline', [$this->event, $visit]);
    $this->get($url)->assertOk()->assertDontSee('Event interview')->assertDontSee('Link to pipeline')->assertDontSee($pipeline);
    $this->post($pipeline, ['job' => 1, 'stage' => 'interviewing', 'revision' => 2, 'version' => 1])->assertForbidden();
    $this->patch($url, ['action' => 'interview', 'revision' => 2, 'version' => 1])->assertForbidden();
    $this->patch($url, ['action' => 'undo', 'revision' => 2, 'version' => 1])->assertSessionHasNoErrors();
    expect(EventVisit::count())->toBe(1);
});
