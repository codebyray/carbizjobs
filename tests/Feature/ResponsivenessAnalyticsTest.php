<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PipelineEntry;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-14 14:00:00', 'UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->position = fn ($company) => JobListing::factory()->published()->for($company)->create([
        'title' => 'Diesel technician', 'workplace' => 'remote', 'city' => null, 'zip_code' => null, 'state_code' => null, 'link_type' => LinkType::OnSite,
    ]);
    $this->job = ($this->position)($this->company);
    $this->apply = function (array $extra = [], ?JobListing $job = null) {
        $job ??= $this->job;

        return ApplicationSubmission::forceCreate($extra + [
            'user_id' => User::factory()->create()->assignRole('candidate')->id,
            'job_listing_id' => $job->id, 'owner_id' => $job->employer->user_id,
            'applicant' => ['name' => 'Private Applicant', 'email' => 'secret@example.org'],
            'job_title' => $job->title, 'company_name' => 'Confidential', 'created_at' => now()->subDays(2),
        ]);
    };
    $this->url = route('employer.analytics.responsiveness');
    $this->oversight = route('admin.analytics.responsiveness');
});

test('reports are private and distinguish no evidence from zero replies', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->url)->assertForbidden();
    $this->actingAs($this->owner)->get($this->oversight)->assertForbidden();
    $this->get(route('employer.analytics'))->assertOk()->assertSee($this->url);
    $this->get($this->url)->assertOk()->assertViewHas('days', 30)->assertSee('No Quick Apply activity')
        ->assertViewHas('current', fn ($c) => $c['eligible'] === 0 && $c['median'] === null && $c['average'] === null);
    $this->getJson($this->url.'?days=31')->assertJsonValidationErrors('days');
    $entry = ($this->apply)(['reviewed_at' => now()->subDay()]);
    $card = PipelineEntry::forceCreate(['application_submission_id' => $entry->id, 'job_listing_id' => $this->job->id,
        'employer_id' => $this->company->id, 'user_id' => $this->owner->id, 'stage' => 'contacted']);
    $card->record(note: 'Confidential hiring note', actor: $this->owner->id);
    $this->get($this->url)->assertOk()->assertSee('0%')->assertDontSee('Confidential hiring note')
        ->assertViewHas('current', fn ($p) => $p['average'] === 86400 && $p['responded'] === 0 && $p['median'] === null);
    $this->owner->roles()->first()->revokePermissionTo('applications.own.view');
    $this->actingAs($this->owner->fresh())->get($this->url)->assertForbidden();
});

test('first meaningful responses count once across communications, invitations, offers and decisions', function () {
    $at = now()->subDays(2);
    $one = ($this->apply)(['reviewed_at' => $at->addHour(), 'invited_at' => $at->addHours(10), 'invitation' => 'phone']);
    $one->communications()->forceCreate(['kind' => 'question', 'created_at' => $at->addHours(2), 'body' => 'Private question',
        'answer' => 'Private answer', 'answered_at' => $at->addHours(3)]);
    $one->communications()->forceCreate(['kind' => 'consideration', 'created_at' => $at->addHours(6), 'body' => 'Private message']);
    ($this->apply)(['reviewed_at' => $at->addHours(3), 'invited_at' => $at->addHours(4), 'invitation' => 'video']);
    ($this->apply)(['rejected_at' => $at->addHours(8)]);
    $offer = ($this->apply)(['hired_at' => $at->addHours(45)]);
    JobOffer::forceCreate([
        'owner_id' => $this->owner->id, 'candidate_id' => $offer->user_id, 'job_listing_id' => $offer->job_listing_id,
        'employer_id' => $this->company->id, 'application_submission_id' => $offer->id, 'created_at' => $at->addHours(40),
        'expires_at' => now()->addWeek(), 'terms' => ['salary' => 'Private offer'],
    ]);
    ($this->apply)();
    foreach ([[$this->owner, $this->url], [$this->admin, $this->oversight]] as [$viewer, $url]) {
        $page = $this->actingAs($viewer)->get($url)->assertOk()->assertSee('80%')->assertSee('6 hr')
            ->assertDontSee('Private Applicant')->assertDontSee('Private question')->assertDontSee('Private answer')
            ->assertDontSee('Private offer')->assertDontSee('Private message')->assertDontSee('secret@example.org');
        expect($page->viewData('current'))->toMatchArray(['eligible' => 5, 'responded' => 4,
            'reviewed' => 2, 'average' => 7200, 'median' => 21600])
            ->and($page->viewData('series')['waiting']['total'])->toBe(1);
    }
});

test('unanswered trends carry older applications forward and use the correct UTC cutoff for each period', function () {
    $start = CarbonImmutable::parse('2027-01-08 00:00 UTC');
    ($this->apply)(['created_at' => $start->subDays(90)]);
    ($this->apply)(['created_at' => $start->subDays(40), 'rejected_at' => $start->subDays(9)]);
    ($this->apply)(['created_at' => $start->subSecond(), 'reviewed_at' => $start, 'invited_at' => $start, 'invitation' => 'phone']);
    ($this->apply)(['created_at' => $start, 'withdrawn_at' => $start->addDay()]);
    ($this->apply)(['created_at' => now()->subDays(3)]);
    ($this->apply)(['created_at' => now()->subDay()]);
    ($this->apply)(['created_at' => now()->subHour()]);
    ($this->apply)(['created_at' => now()->addMinute()]);
    $page = $this->actingAs($this->owner)->get($this->url.'?days=7')->assertOk();
    $series = $page->viewData('series');
    expect($page->viewData('previous'))->toMatchArray(['eligible' => 1, 'responded' => 0, 'reviewed' => 0])
        ->and($page->viewData('current'))->toMatchArray(['received' => 4, 'eligible' => 3, 'withdrawn' => 1, 'responded' => 0])
        ->and($series['waiting']['total'])->toBe(4)
        ->and($series['waiting']['previous'])->toBe(2)
        ->and(array_column($series['waiting']['points'], 0))->toBe([2, 1, 1, 2, 2, 3, 4])
        ->and($series['answered']['total'])->toBe(1)
        ->and(array_values($page->viewData('ages')))->toBe([1, 1, 1, 1]);
});

test('a withdrawal ends the wait without erasing an earlier reply or crediting a later one', function () {
    ($this->apply)(['withdrawn_at' => now()->subHours(12), 'invited_at' => now()->subDay(), 'invitation' => 'phone']);
    ($this->apply)(['withdrawn_at' => now()->subHours(12), 'reviewed_at' => now()->subDay(), 'rejected_at' => now()->subHour()]);
    ($this->apply)(['withdrawn_at' => now()->addDay(), 'invited_at' => now()->addHour(), 'invitation' => 'phone']);
    $page = $this->actingAs($this->owner)->get($this->url)->assertOk();
    expect($page->viewData('current'))->toMatchArray(['eligible' => 2, 'withdrawn' => 1, 'reviewed' => 0, 'responded' => 1, 'median' => 86400])
        ->and($page->viewData('series')['waiting']['total'])->toBe(1)
        ->and($page->viewData('comparison')->first())->toMatchArray(['eligible' => 2, 'responded' => 1, 'waiting' => 1]);
});

test('a first response to an older submission shows up even with no new submissions', function () {
    ($this->apply)(['created_at' => now()->subDays(80), 'hired_at' => now()->subHour()]);
    $page = $this->actingAs($this->owner)->get($this->url)->assertOk()->assertSee('First responses sent');
    expect($page->viewData('series')['answered']['total'])->toBe(1)
        ->and($page->viewData('series')['waiting']['total'])->toBe(0)
        ->and($page->viewData('current')['eligible'])->toBe(0);
});

test('company comparison pagination preserves company keys and the selected period', function () {
    foreach (range(1, 11) as $n) {
        $company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Motor Group '.$n]);
        ($this->apply)([], ($this->position)($company));
    }
    $page = $this->actingAs($this->admin)->get($this->oversight.'?days=7&page=2')->assertOk();
    $comparison = $page->viewData('comparison');
    expect($comparison->total())->toBe(11)
        ->and($comparison->count())->toBe(1);
    $page->assertSee(route('admin.analytics.responsiveness', ['days' => 7, 'company' => $comparison->keys()->first()]));
});

test('only current owners can inspect their company and positions even when another employer has a recruiting seat', function () {
    ($this->apply)();
    $other = User::factory()->create()->assignRole('employer');
    $foreign = Employer::factory()->active()->for($other)->create(['name' => 'Another team']);
    $job = ($this->position)($foreign);
    ($this->apply)([], $job);
    $foreign->hiringMembers()->forceCreate(['owner_id' => $other->id, 'user_id' => $this->owner->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->actingAs($this->owner)->get($this->url)->assertOk()->assertDontSee('Another team')
        ->assertViewHas('current', fn ($p) => $p['received'] === 1);
    $this->get($this->url.'?company='.$foreign->id)->assertNotFound();
    $this->get($this->url.'?listing='.$job->id)->assertNotFound();
    $this->get($this->url.'?listing='.$this->job->id)->assertOk()->assertViewHas('company', fn ($c) => $c->is($this->company));
    $this->company->forceFill(['user_id' => $other->id])->save();
    $this->actingAs($other)->get($this->url)->assertViewHas('current', fn ($p) => $p['received'] === 1);
});

test('admin oversight prioritizes week-old waits and protects employer identities independently of totals', function () {
    ($this->apply)();
    $older = Employer::factory()->active()->for($this->owner)->create(['name' => 'Long Wait Auto']);
    ($this->apply)(['created_at' => now()->subDays(8)], ($this->position)($older));
    $this->actingAs($this->admin)->get(route('admin.analytics'))->assertSee($this->oversight);
    $this->get($this->oversight)->assertOk()->assertSeeInOrder(['Long Wait Auto', 'Summit Motors'])
        ->assertSee('1 waiting 7+ days');
    $this->get($this->oversight.'?company='.$older->id)->assertOk()->assertDontSee('Summit Motors')
        ->assertViewHas('current', fn ($p) => $p['received'] === 1);
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo('employers.view');
    $this->actingAs($this->admin->fresh())->get($this->oversight)->assertOk()
        ->assertDontSee('Long Wait Auto')->assertDontSee('Summit Motors')
        ->assertViewHas('current', fn ($p) => $p['received'] === 2);
    $this->get($this->oversight.'?company='.$older->id)->assertForbidden();
    $role->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->oversight)->assertForbidden();
});
