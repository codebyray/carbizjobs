<?php

use App\Models\Employer;
use App\Models\HiringEvent;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 12:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create(['title' => 'Service Advisor']);
    $this->store = route('employer.events.store', $this->company);
    $this->input = [
        'title' => 'Open interview day', 'description' => 'Meet our service team.', 'instructions' => 'Check in at the service desk.',
        'format' => 'in_person', 'venue' => 'Summit showroom', 'address' => '100 Main Street', 'zip_code' => '92555',
        'timezone' => 'America/Los_Angeles', 'starts_at' => '2027-01-20T10:00', 'ends_at' => '2027-01-20T13:00',
        'registration_closes_at' => '2027-01-19T15:30', 'capacity' => 40, 'registration_url' => 'https://example.org/signup',
        'jobs' => [$this->job->id],
    ];
    $this->draft = function (array $changes = []) {
        $this->post($this->store, $changes + $this->input)->assertSessionHasNoErrors()->assertRedirect();

        return HiringEvent::sole();
    };
    $this->publish = function () {
        $event = ($this->draft)();
        $this->patch(route('employer.events.change', $event), ['revision' => 1, 'action' => 'publish'])->assertSessionHasNoErrors();

        return $event->refresh();
    };
    $this->actingAs($this->owner);
});

test('a draft previews privately before publication with multiple live openings, local time and structured event data', function () {
    config(['app.public_indexing' => true]);
    $this->get(route('employer.events.index'))->assertOk()->assertSee('New event');
    $this->get(route('employer.events.create', $this->company))->assertOk()->assertSee('Service Advisor');
    $second = JobListing::factory()->published()->remote()->for($this->company)->create(['title' => 'Parts Manager']);
    $event = ($this->draft)(['jobs' => [$this->job->id, $second->id]]);
    $url = $event->publicUrl();
    expect($url)->toContain('/hiring-events/open-interview-day-summit-motors-moreno-valley-ca-')
        ->and($event->starts_at->format('H:i'))->toBe('18:00');
    $this->get($url)->assertNotFound();
    $this->get(route('employer.events.index', ['tab' => 'drafts']))->assertSee($event->title);
    $this->get(route('employer.events.edit', $event))->assertOk()->assertSee('2027-01-20T10:00');
    $this->get(route('employer.events.show', $event))->assertOk()->assertSee('Publish event');
    $this->get(route('employer.events.preview', $event))->assertOk()->assertSee('noindex, follow')->assertSee('Parts Manager')->assertDontSee('application/ld+json');
    $this->get(route('sitemap'))->assertDontSee($url);
    $this->patch(route('employer.events.change', $event), ['revision' => 1, 'action' => 'publish'])->assertRedirect(route('employer.events.show', $event));
    auth()->logout();
    $this->get(route('employer.events.preview', $event))->assertRedirect();
    $this->get($this->company->publicUrl())->assertOk()->assertSee($url);
    $this->get(route('sitemap'))->assertOk()->assertSee($url);
    $this->get(route('events.show', ['wrong', $event->id]))->assertRedirect($url)->assertStatus(301);
    $page = $this->get($url)->assertOk()->assertSee('Service Advisor')->assertSee('Parts Manager')
        ->assertSee('Moreno Valley, CA')->assertSee('10:00 AM')->assertSee('Register with employer')->assertSee('Capacity of 40')
        ->assertSee('rel="canonical" href="'.$url.'"', false)->assertDontSee('noindex, follow');
    preg_match('~<script type="application/ld\+json">(.*?)</script>~s', $page->getContent(), $matches);
    $data = json_decode($matches[1], true, flags: JSON_THROW_ON_ERROR);
    expect($data['@type'])->toBe('Event')->and($data['startDate'])->toBe('2027-01-20T10:00:00-08:00')
        ->and($data['location']['address']['postalCode'])->toBe('92555');
    $this->get($this->job->publicUrl('event'))->assertOk();
    $this->assertDatabaseHas('listing_events', ['job_listing_id' => $this->job->id, 'source' => 'event', 'event' => 'view']);
    $unlinked = JobListing::factory()->published()->remote()->for($this->company)->create();
    $this->get($unlinked->publicUrl('event'))->assertOk();
    $this->assertDatabaseHas('listing_events', ['job_listing_id' => $unlinked->id, 'source' => 'direct', 'event' => 'view']);
    $second->forceFill(['is_confidential' => true])->save();
    $this->job->forceFill(['expires_at' => now()->addMinute()])->save();
    $this->travel(2)->minutes();
    $this->get($url)->assertOk()->assertDontSee('Parts Manager')->assertDontSee('Service Advisor');
});

test('public edits keep the same link, clear old venue data and enforce stale edit and cancellation protection', function () {
    config(['app.public_indexing' => true]);
    $event = ($this->publish)();
    $url = $event->publicUrl();
    $update = route('employer.events.update', [$this->company, $event]);
    $this->put($update, ['revision' => 2, 'format' => 'virtual', 'title' => 'Online hiring', 'jobs' => []] + $this->input)
        ->assertSessionHasNoErrors();
    expect($event->refresh()->address)->toBeNull()->and($event->city)->toBeNull()->and($event->publicUrl())->toBe($url);
    $this->get($url)->assertOk()->assertSee('Online hiring')->assertSee('VirtualLocation')->assertDontSee('100 Main Street')->assertDontSee('Service Advisor');
    $this->put($update, ['revision' => 2] + $this->input)->assertSessionHasErrors('revision');
    $this->patch(route('employer.events.change', $event), ['revision' => 3, 'action' => 'discard'])->assertNotFound();
    $this->travelTo(CarbonImmutable::parse('2027-01-19 23:30 UTC'));
    $this->get($url)->assertSee('Registration closed')->assertDontSee('https://example.org/signup');
    $this->patch(route('employer.events.change', $event), ['revision' => 3, 'action' => 'cancel'])->assertRedirect();
    $this->get($url)->assertOk()->assertSee('has been cancelled')->assertSee('noindex, follow')->assertDontSee('service desk');
    $this->get(route('sitemap'))->assertDontSee($url);
    $this->get($this->company->publicUrl())->assertDontSee($url);
    $this->get(route('employer.events.index', ['tab' => 'history']))->assertSee('Online hiring');
    $this->put($update, ['revision' => 4] + $this->input)->assertNotFound();
    $this->travelTo(CarbonImmutable::parse('2027-01-20 21:00 UTC'));
    $this->get($url)->assertNotFound();
});

test('event actions require approved company ownership and publishing follows account eligibility', function () {
    $event = ($this->publish)();
    $other = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $other->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->actingAs($other)->get(route('employer.events.index'))->assertDontSee($event->title);
    foreach (['preview', 'show', 'edit'] as $action) {
        $this->get(route('employer.events.'.$action, $event))->assertNotFound();
    }
    $this->post($this->store, $this->input)->assertNotFound();
    $this->patch(route('employer.events.change', $event), ['revision' => 2, 'action' => 'cancel'])->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get(route('employer.events.index'))->assertForbidden();
    $this->owner->forceFill(['status' => 'suspended'])->save();
    $this->get($event->publicUrl())->assertNotFound();
    $this->owner->forceFill(['status' => 'active'])->save();
    $this->company->forceFill(['user_id' => $other->id])->save();
    $this->get($event->publicUrl())->assertNotFound();
    $this->actingAs($other)->get(route('employer.events.show', $event))->assertNotFound();
});

test('only available public jobs belonging to the host may be attached', function () {
    $other = Employer::factory()->active()->for($this->owner)->create();
    $this->get(route('employer.events.index'))->assertOk()->assertSee('Which company is hosting?');
    foreach ([JobListing::factory()->remote()->published()->for($other)->create(),
        JobListing::factory()->remote()->for($this->company)->create(),
        JobListing::factory()->remote()->published()->for($this->company)->create(['is_confidential' => true])] as $invalid) {
        $this->post($this->store, ['jobs' => [$this->job->id, $invalid->id]] + $this->input)->assertSessionHasErrors('jobs');
    }
    $this->assertDatabaseCount('hiring_events', 0);
});

test('drafts may be discarded and cannot be published with closed registration or paused posting', function () {
    $event = ($this->draft)();
    $url = route('employer.events.change', $event);
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['posting' => false]])->save();
    $this->patch($url, ['revision' => 1, 'action' => 'publish'])->assertForbidden();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['posting' => true]])->save();
    $this->travel(10)->days();
    $this->patch($url, ['revision' => 1, 'action' => 'publish'])->assertSessionHasErrors('starts_at');
    $this->patch($url, ['revision' => 1, 'action' => 'discard'])->assertRedirect();
    $this->assertModelMissing($event);
    $this->assertDatabaseCount('hiring_event_job_listing', 0);
});

test('event data must be safe, unambiguous and correctly ordered', function () {
    foreach ([
        ['starts_at', '2027-01-01T13:00'], ['ends_at', '2027-01-20T09:00'],
        ['registration_closes_at', '2027-01-21T15:00'], ['capacity', 0], ['timezone', 'Europe/Paris'],
        ['zip_code', '00000'], ['registration_url', 'http://example.com/signup'],
        ['starts_at', '2027-03-14T02:15'], ['starts_at', '2027-11-07T01:30'],
    ] as [$field, $value]) {
        $this->post($this->store, [$field => $value] + $this->input)->assertSessionHasErrors($field);
    }
    $this->assertDatabaseCount('hiring_events', 0);
});
