<?php

use App\Models\CandidateProfile;
use App\Models\CertificationReview;
use App\Models\Employer;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Schema;

beforeEach(function () {
    $this->travelTo('2027-03-15 12:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    DB::table('platform_signals')->where('name', 'verification:tracking')->update(['first_seen_at' => now()->subDays(180)]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->candidate->id, 'display_name' => 'Private Name', 'handle' => 'auto-tech',
        'visibility' => 'public', 'discoverable' => true, 'accepts_contact' => true,
    ]);
    $this->credential = fn (User $user) => $user->certifications()->forceCreate([
        'kind' => 'ase', 'name' => 'A5', 'shared_label' => 'ASE A5', 'visibility' => 'employers',
        'path' => 'secret/credential', 'filename' => 'proof.pdf', 'expires_on' => today(),
    ]);
    $this->item = ($this->credential)($this->candidate);
    $this->review = fn (array $values = []) => $this->item->reviews()->forceCreate($values + [
        'status' => 'approved', 'consented_at' => now()->subHour(), 'reviewed_at' => now(),
        'submitted_revision' => $this->item->reviews()->count() + 1, 'badge_visible' => true,
        'consent_version' => CertificationReview::CONSENT_VERSION, 'evidence_digest' => str_repeat('a', 64),
        'internal_note' => 'Private note', 'feedback' => 'Private feedback',
    ]);
    $this->url = route('admin.analytics.verification', ['days' => 7]);
    $this->activity = DB::table('verification_activity_days');
});

test('report access is independent of evidence access and empty rates stay undefined', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs($this->owner)->get($this->url)->assertForbidden();
    $this->actingAs($this->admin)->get(route('admin.analytics.verification'))->assertOk()
        ->assertViewHas('days', 30)->assertSee('Review queue')->assertSee('0.0% of eligible candidates')
        ->assertSeeInOrder(['Approval rate', '<strong>—</strong>', 'Decline rate', '<strong>—</strong>'], false)
        ->assertViewHas('current', fn ($p) => $p['seconds'] === null && $p['final'] === 0);
    $this->get(route('admin.analytics.verification', ['days' => 90]))->assertViewHas('dates', fn ($dates) => count($dates) === 180);
    $this->getJson(route('admin.analytics.verification', ['days' => 8]))->assertJsonValidationErrors('days');
    $this->get(route('admin.analytics', ['days' => 7]))->assertSee($this->url);
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo('certifications.review');
    ($this->review)();
    $this->actingAs($this->admin->fresh())->get($this->url)->assertOk()->assertDontSee('Review queue')
        ->assertDontSee('Private Name')->assertDontSee('ASE A5')->assertDontSee('proof.pdf')
        ->assertDontSee('secret/credential')->assertDontSee('Private note')->assertDontSee('Private feedback')
        ->assertDontSee($this->candidate->email)->assertDontSee($this->profile->handle);
    $role->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
});

test('request and decision dates have separate UTC windows and a weighted turnaround', function () {
    $start = today()->subDays(6);
    ($this->review)(['consented_at' => $start->copy()->subHours(2), 'reviewed_at' => $start, 'superseded_at' => now()]);
    ($this->review)(['consented_at' => $start, 'reviewed_at' => $start->copy()->addHours(4), 'status' => 'declined']);
    ($this->review)(['request_type' => 'appeal', 'status' => 'needs_info', 'consented_at' => now()->subHours(5)]);
    ($this->review)(['request_type' => 'resubmission']);
    ($this->review)(['status' => 'withdrawn', 'reviewed_at' => null]);
    ($this->review)(['status' => 'expired', 'reviewed_at' => null]);
    ($this->review)(['request_type' => 'renewal', 'status' => 'pending', 'reviewed_at' => null]);
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('66.7%')->assertSee('33.3%');
    $period = $response->viewData('current');
    expect($period)->toMatchArray(['requests' => 6, 'decisions' => 4, 'candidates' => 1, 'final' => 3, 'seconds' => 10800])
        ->and($period['types']['initial'])->toMatchArray(['decisions' => 2, 'seconds' => 10800])
        ->and($period['types']['renewal']['seconds'])->toBeNull()
        ->and($period['types']['appeal']['seconds'])->toBe(18000)
        ->and($response->viewData('previous'))->toMatchArray(['requests' => 1, 'decisions' => 0])
        ->and($response->viewData('series')['requests']['points'][6])->toBe([5, 1])
        ->and($response->viewData('series')['decisions']['points'][0])->toBe([2, 0])
        ->and($response->viewData('snapshot'))->toMatchArray(['pending' => 1, 'age' => 3600]);
});

test('current participation counts people once and honours badge visibility, supersession and expiration', function () {
    ($this->credential)($this->candidate);
    ($this->credential)(User::factory()->create()->assignRole('candidate'));
    $decision = ($this->review)();
    $this->actingAs($this->admin);
    $snapshot = fn () => $this->get($this->url)->assertOk()->viewData('snapshot');
    expect($snapshot())->toMatchArray(['eligible' => 2, 'participating' => 1, 'sharing' => 1]);
    $this->profile->forceFill(['visibility' => 'private'])->save();
    expect($snapshot()['sharing'])->toBe(0);
    $decision->forceFill(['superseded_at' => now()])->save();
    expect($snapshot()['participating'])->toBe(0);
    ($this->review)(['status' => 'pending', 'reviewed_at' => null]);
    $this->travel(1)->day();
    expect($snapshot())->toMatchArray(['eligible' => 0, 'pending' => 0, 'sharing' => 0]);
    $this->get($this->url)->assertViewHas('current', fn ($period) => $period['decisions'] === 1);
});

test('distinct employer actions include both search surfaces, profile visits, saves and successful introductions', function () {
    ($this->review)();
    $this->actingAs($this->owner);
    $this->get(route('employer.search.index', ['reviewed' => 1]))->assertOk();
    expect($this->activity->pluck('action')->all())->toBe(['filter']);
    $this->get($this->profile->url())->assertOk()->assertSee('Document reviewed');
    $this->get($this->profile->url())->assertOk();
    $this->putJson(route('candidates.save', $this->profile->handle))->assertOk();
    $contact = route('candidates.contact', $this->profile->handle);
    $this->postJson($contact, [])->assertUnprocessable();
    expect($this->activity->count())->toBe(3);
    $this->postJson($contact, ['employer_id' => $this->company->id,
        'introduction' => 'Your diesel experience is a great match for our service team.'])->assertCreated();
    expect(Schema::getColumnListing('verification_activity_days'))->toBe(['user_id', 'active_on', 'action'])
        ->and($this->activity->count())->toBe(4);

    $this->travel(1)->day();
    $this->get(route('candidates.index', ['reviewed' => 1]))->assertOk();
    $this->get($this->profile->url())->assertOk()->assertDontSee('Document reviewed');
    expect($this->activity->count())->toBe(5);
    $this->actingAs($this->admin)->get($this->url)->assertOk()->assertViewHas('current',
        fn ($data) => $data['employers'] == ['filter' => 1, 'view' => 1, 'save' => 1, 'contact' => 1]);
});

test('hidden badges, unapproved viewers, bots and prefetches leave no profile activity', function () {
    $decision = ($this->review)(['badge_visible' => false]);
    $url = $this->profile->url();
    $this->actingAs($this->owner)->get($url)->assertOk();
    $this->putJson(route('candidates.save', $this->profile->handle))->assertOk();
    $decision->forceFill(['badge_visible' => true])->save();
    $this->putJson(route('candidates.save', $this->profile->handle))->assertOk();
    $this->call('HEAD', $url)->assertOk();
    $this->get($url, ['User-Agent' => 'ExampleBot'])->assertOk();
    $this->get($url, ['Purpose' => 'prefetch'])->assertOk();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get(route('candidates.index', ['reviewed' => 1]))->assertOk();
    expect($this->activity->count())->toBe(0);
});

test('bulk shortlisting counts a newly saved candidate with a visible badge', function () {
    ($this->review)();
    $this->actingAs($this->owner)->post(route('employer.shortlists.bulk'), [
        'source' => 'search', 'operation' => 'save', 'company' => $this->company->id, 'picked' => [$this->profile->id],
    ])->assertSessionHasNoErrors()->assertSessionHas('notice');
    expect($this->activity->pluck('action')->all())->toBe(['save']);
});

test('tracking coverage, the retention boundary and account deletion are respected', function () {
    DB::table('platform_signals')->where('name', 'verification:tracking')->update(['first_seen_at' => now()->subDay()]);
    $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('partial coverage')
        ->assertViewHas('previous', fn ($period) => $period['employers'] === null)
        ->assertViewHas('current', fn ($period) => $period['employers']['view'] === 0);
    foreach ([179, 180] as $age) {
        $this->activity->insert(['user_id' => $this->owner->id, 'active_on' => today()->subDays($age), 'action' => 'view']);
    }
    collect(Schedule::events())->firstWhere('description', 'listing-events:prune')->run(app());
    expect($this->activity->count())->toBe(1);
    $this->owner->delete();
    expect($this->activity->count())->toBe(0);
});
