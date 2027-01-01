<?php

use App\Enums\NoticeTopic;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\EventInvitation;
use App\Models\EventRegistration;
use App\Models\GeneralApplication;
use App\Models\HiringEvent;
use App\Models\User;
use App\Notifications\PortalNotice;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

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
    $this->promote = route('employer.events.promote', $this->event);
    $this->invite = route('employer.events.invite', $this->event);
    $this->member = GeneralApplication::forceCreate(['employer_id' => $this->company->id, 'owner_id' => $this->owner->id,
        'user_id' => $this->candidate->id, 'company_name' => $this->company->name, 'department' => 'Parts', 'consented_at' => now(), 'community_at' => now(), 'applicant' => ['name' => 'Private name']]);
    $this->input = ['revision' => 2, 'audience' => 'community', 'recipients' => [$this->member->id], 'message' => 'Come see our new service bays.'];
    $this->url = route('candidate.events.update', $this->event);
    $this->slots = route('employer.events.slots', $this->event);
    $this->batch = ['revision' => 2, 'duration' => 30, 'count' => 3, 'start' => '2027-01-20T10:00'];
    $this->act = function (User $user, string $action = 'join', array $overrides = []) {
        $entry = $this->event->registrations()->where('user_id', $user->id)->first();

        return $this->actingAs($user)->post($this->url, $overrides + ['entry' => $entry?->id ?? 0, 'version' => $entry?->version ?? 0,
            'revision' => $this->event->fresh()->revision, 'action' => $action, 'consent' => '1']);
    };
});

test('only the host can promote a live event and attributed visits carry over to confirmed RSVPs', function () {
    $this->get($this->promote)->assertOk()->assertSee('Standalone QR code')->assertSee('data:image/png;base64,')->assertDontSee('Private name');
    $url = $this->event->shareUrl('qr');
    $this->get($url)->assertRedirect($this->event->publicUrl());
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->promote)->assertNotFound();
    $this->post($this->invite, $this->input)->assertNotFound();
    $this->actingAs($this->candidate)->get($url, ['User-Agent' => 'Googlebot'])->assertRedirect();
    expect(DB::table('event_share_totals')->count())->toBe(0);
    $this->get($url)->assertRedirect($this->event->publicUrl());
    $this->get($url)->assertRedirect();
    expect((int) DB::table('event_share_totals')->value('visits'))->toBe(1);
    ($this->act)($this->candidate)->assertSessionHasNoErrors();
    expect(EventRegistration::sole()->source)->toBe('qr');
    $this->actingAs($this->owner)->get($this->promote)->assertViewHas('signups', fn ($s) => $s['qr'] == 1);
    $this->post($this->invite, $this->input)->assertSessionHasErrors('recipients');
    $this->event->forceFill(['cancelled_at' => now()])->save();
    $this->get($this->promote)->assertNotFound();
    $this->post($this->invite, $this->input)->assertNotFound();
    $this->get($url)->assertRedirect($this->event->publicUrl());
    $this->event->forceFill(['cancelled_at' => null, 'published_at' => null])->save();
    $this->get($url)->assertRedirect(route('events.index'));
});

test('invitations are private, optional, unique and dismissible without registering', function () {
    $this->get($this->promote.'?audience=community')->assertOk()->assertSee('Private name')->assertDontSee($this->candidate->email);
    $this->post($this->invite, ['message' => 'Visit us at https://invalid.example/'] + $this->input)->assertSessionHasErrors('message');
    $this->post($this->invite, $this->input)->assertSessionHasNoErrors()->assertSessionHas('notice');
    $this->post($this->invite, $this->input)->assertSessionHasErrors('recipients');
    $invitation = EventInvitation::sole();
    expect(EventRegistration::count())->toBe(0)
        ->and($invitation->getRawOriginal('message'))->not->toBe($this->input['message']);
    $notice = new PortalNotice(NoticeTopic::EventInvitations, $this->candidate->notifications()->sole()->data);
    expect($notice->isActionable($this->candidate, true))->toBeTrue();
    $url = route('candidate.events.dismiss', $invitation);
    $this->actingAs($this->second)->delete($url)->assertNotFound();
    $this->actingAs($this->candidate)->get(route('candidate.events.index'))->assertOk()->assertSee($this->input['message'])->assertSee('Review RSVP');
    $this->delete($url)->assertSessionHasNoErrors();
    expect($notice->isActionable($this->candidate, true))->toBeFalse();
});

test('all recipients must still belong to the host community and leaving revokes pending delivery', function () {
    $other = Employer::factory()->active()->for($this->owner)->create();
    $outOfScope = $this->member->replicate()->forceFill(['employer_id' => $other->id, 'user_id' => $this->second->id]);
    $outOfScope->save();
    $this->post($this->invite, ['recipients' => [$this->member->id, $outOfScope->id]] + $this->input)->assertSessionHasErrors('recipients');
    $this->post($this->invite, ['revision' => 1] + $this->input)->assertSessionHasErrors('event');
    config(['recruiting.hourly_limit' => 0]);
    $this->post($this->invite, $this->input)->assertSessionHasErrors('limit');
    expect(EventInvitation::count())->toBe(0);
    config(['recruiting.hourly_limit' => 5]);
    $this->post($this->invite, $this->input)->assertSessionHasNoErrors();
    $this->member->forceFill(['left_at' => now()])->save();
    $notice = new PortalNotice(NoticeTopic::EventInvitations, $this->candidate->notifications()->sole()->data);
    expect($notice->isActionable($this->candidate, true))->toBeFalse();
    $this->actingAs($this->candidate)->get(route('candidate.events.index'))->assertDontSee($this->input['message']);
});

test('muted invitations remain in My events and disappear after registration', function () {
    $this->candidate->forceFill(['notification_preferences' => ['job_invitations' => ['mail' => false, 'inbox' => false]]])->save();
    $this->post($this->invite, $this->input)->assertSessionHasNoErrors();
    expect($this->candidate->notifications()->count())->toBe(0)
        ->and(EventInvitation::pendingFor($this->candidate)->count())->toBe(1);
    ($this->act)($this->candidate)->assertSessionHasNoErrors();
    expect(EventInvitation::pendingFor($this->candidate)->count())->toBe(0);
});

test('accepted contacts can be invited and blocking removes access', function () {
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'handle' => 'sam-hill', 'display_name' => 'Sam Hill', 'headline' => 'Mechanic',
        'accepts_contact' => true, 'skills' => 'Diesel', 'visibility' => 'employers', 'intro' => 'Experienced mechanic',
    ]);
    $this->contact = ContactRequest::forceCreate([
        'candidate_profile_id' => $this->profile->id, 'employer_id' => $this->company->id, 'sender_id' => $this->owner->id,
        'status' => 'accepted', 'responded_at' => now(), 'introduction' => 'Introduction',
    ]);

    $this->get($this->promote)->assertOk()->assertSee('Sam Hill');
    $this->post($this->invite, ['audience' => 'contacts', 'recipients' => [$this->contact->id]] + $this->input)->assertSessionHasNoErrors();
    expect(EventInvitation::pendingFor($this->candidate)->count())->toBe(1);
    $this->contact->forceFill(['status' => 'blocked'])->save();
    expect(EventInvitation::pendingFor($this->candidate)->count())->toBe(0);
});

test('only hosts and confirmed attendees receive timely reminders, with their own interview time', function () {
    $this->post($this->slots, $this->batch)->assertSessionHasNoErrors();
    ($this->act)($this->candidate)->assertSessionHasNoErrors();
    ($this->act)($this->candidate, 'book', ['slot' => $this->event->slots()->first()->id])->assertSessionHasNoErrors();
    ($this->act)($this->second)->assertSessionHasNoErrors();
    $this->artisan('events:remind')->expectsOutput('0 new reminders.');
    $this->travelTo($this->event->starts_at->subDay());
    $this->artisan('events:remind --dry-run')->expectsOutput('2 due records.');
    $this->artisan('events:remind')->expectsOutput('2 new reminders.');
    $this->artisan('events:remind')->expectsOutput('0 new reminders.');
    $this->artisan('events:remind --dry-run')->expectsOutput('0 due records.');
    $notices = fn (User $user) => $user->notifications()->where('topic', 'event_reminders');
    expect($notices($this->owner)->sole()->data['route'])->toBe('employer.events.show')
        ->and($notices($this->second)->count())->toBe(0);
    $day = new PortalNotice(NoticeTopic::EventReminders, $notices($this->candidate)->sole()->data);
    expect($day->details['message'])->toContain('Your interview')->and($day->isActionable($this->candidate, true))->toBeTrue();
    $this->travelTo($this->event->starts_at->subHour());
    $this->artisan('events:remind')->expectsOutput('1 new reminders.');
    expect($day->isActionable($this->candidate, true))->toBeFalse();
    $hour = new PortalNotice(NoticeTopic::EventReminders, $notices($this->candidate)->first()->data);
    expect($hour->isActionable($this->candidate, true))->toBeTrue();
    ($this->act)($this->candidate, 'cancel')->assertSessionHasNoErrors();
    expect($hour->isActionable($this->candidate, true))->toBeFalse();
});

test('reminders honor preferences and event cancellations', function () {
    ($this->act)($this->candidate)->assertSessionHasNoErrors();
    $this->candidate->forceFill(['notification_preferences' => ['event_reminders' => ['inbox' => false, 'mail' => false]]])->save();
    $this->travelTo($this->event->starts_at->subDay());
    $this->artisan('events:remind')->expectsOutput('1 new reminders.');
    $notice = new PortalNotice(NoticeTopic::EventReminders, $this->owner->notifications()->where('topic', 'event_reminders')->sole()->data);
    $this->event->forceFill(['cancelled_at' => now()])->save();
    expect($notice->isActionable($this->owner, true))->toBeFalse();
    $this->travelTo($this->event->starts_at->subHour());
    $this->artisan('events:remind')->expectsOutput('0 new reminders.');
});
