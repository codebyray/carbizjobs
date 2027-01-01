<?php

use App\Jobs\CheckCandidateSearch;
use App\Jobs\DeliverNotice;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\CandidateSearch;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\CandidateSearchAlerts;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 14:00:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'NY', 'name' => 'New York']]);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => User::factory()->create()->assignRole('candidate')->id,
        'handle' => 'alex-rivera', 'display_name' => 'Alex Rivera', 'headline' => 'Shop foreman',
        'city' => 'Oakland', 'state_code' => 'CA', 'availability' => 'open', 'workplace' => 'onsite',
        'skills' => 'Diesel, Diagnostics', 'specialties' => 'Trucks', 'credentials' => 'ASE', 'target_roles' => 'Advisor',
        'visibility' => 'employers', 'discoverable' => true, 'accepts_contact' => true,
        'experience' => [['title' => 'Secret job', 'visible' => false]],
    ]);
    $this->grant = function (string $name) {
        $this->company->planGrants()->forceCreate([
            'subscription_plan_id' => SubscriptionPlan::whereName($name)->sole()->id,
            'starts_at' => now(), 'ends_at' => now()->addDay(),
        ]);
    };
    $this->settings = function (array $options) {
        PlatformSetting::findOrFail(1)->forceFill(compact('options'))->save();
        request()->attributes->remove(PlatformSetting::class);
    };
    $this->search = route('employer.search.index');
    $this->bulk = route('employer.shortlists.bulk');
    $this->pick = ['company' => $this->company->id, 'source' => 'search', 'operation' => 'save', 'picked' => [$this->profile->id]];
    $this->analytics = route('employer.analytics.recruiting', ['company' => $this->company->id]);
});

test('a block removes recommendations and alert matches and workers pick up directory shutdown', function () {
    JobListing::factory()->remote()->published()->for($this->company)->create(['title' => 'Shop foreman']);
    $this->actingAs($this->owner)->post($this->search, [
        'company' => $this->company->id, 'name' => 'Foremen', 'frequency' => 'instant',
    ])->assertSessionHasNoErrors();
    $saved = CandidateSearch::sole();
    $this->assertDatabaseCount('candidate_search_matches', 1);
    $this->postJson(route('candidates.contact', $this->profile->handle), [
        'employer_id' => $this->company->id, 'introduction' => 'We are looking for a shop foreman to lead our team.',
    ])->assertCreated();
    $contact = $this->profile->contactRequests()->sole();
    $this->actingAs($this->profile->user)->patch(route('candidate.contacts.respond', $contact), ['action' => 'block'])
        ->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get(route('employer.search.recommendations'))->assertOk()->assertDontSee('Alex Rivera');
    $this->travel(1)->minutes();
    $worker = new CheckCandidateSearch($saved->id);
    $worker->handle(app(CandidateSearchAlerts::class));
    $this->assertDatabaseCount('candidate_search_matches', 0);
    expect($saved->refresh()->frequency)->toBe('instant');
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['candidate_directory' => false]])->save();
    $this->travel(1)->minutes();
    $worker->handle(app(CandidateSearchAlerts::class));
    expect($saved->refresh()->frequency)->toBe('off');
});

test('search cards and saved alerts include practical skills and ignore edits to a private school', function () {
    $this->profile->forceFill([
        'career_stage' => 'student', 'training_program' => 'Automotive technology', 'school_name' => 'Private Academy',
        'practical_skills' => 'Wheel alignment', 'opportunity_types' => ['apprenticeship'],
        'certifications_in_progress' => 'ASE A4',
    ])->save();
    $filters = ['company' => $this->company->id, 'skills' => 'alignment'];
    $this->actingAs($this->owner)->get(route('employer.search.index', $filters))->assertOk()
        ->assertSee('Alex Rivera')->assertSee('Automotive technology')->assertSee('Wheel alignment')
        ->assertSee('Apprenticeship')->assertDontSee('Private Academy')->assertDontSee('ASE A4');
    $this->post($this->search, $filters + ['name' => 'Alignment', 'frequency' => 'instant'])->assertSessionHasNoErrors();
    $worker = new CheckCandidateSearch(CandidateSearch::sole()->id);
    $this->profile->forceFill(['school_name' => 'Different Academy'])->save();
    $this->travel(1)->minute();
    $worker->handle(app(CandidateSearchAlerts::class));
    expect($this->owner->notifications()->count())->toBe(0);
    $this->profile->forceFill(['practical_skills' => 'Wheel alignment, tire rotation'])->save();
    $this->travel(1)->minute();
    $worker->handle(app(CandidateSearchAlerts::class));
    expect($this->owner->notifications()->sole()->data['message'])->toContain('1 updated');
});

test('saved alerts start off and enabling them baselines existing matches without exposing private edits', function () {
    $this->actingAs($this->owner)->post($this->search, [
        'company' => $this->company->id, 'name' => 'Diesel techs', 'skills' => 'diesel',
    ])->assertSessionHasNoErrors();
    $saved = CandidateSearch::sole();
    expect($saved->frequency)->toBe('off')->and($saved->next_check_at)->toBeNull();
    $settings = route('employer.search.frequency', $saved);
    $this->patchJson($settings, ['frequency' => 'hourly'])->assertUnprocessable();
    $this->patch($settings, ['frequency' => 'instant'])->assertSessionHasNoErrors();
    expect($saved->refresh()->next_check_at->equalTo(now()->addMinute()))->toBeTrue();
    $this->assertDatabaseCount('candidate_search_matches', 1);
    $this->travel(1)->minutes();
    $this->profile->forceFill(['experience' => [['title' => 'Hidden role', 'visible' => false]]])->save();
    $worker = new CheckCandidateSearch($saved->id);
    $worker->handle(app(CandidateSearchAlerts::class));
    expect($this->owner->notifications()->count())->toBe(0);

    $this->profile->forceFill(['skills' => 'Diesel, Electrical'])->save();
    $second = $this->profile->replicate()->forceFill([
        'user_id' => User::factory()->create()->assignRole('candidate')->id,
        'handle' => 'second-tech', 'display_name' => 'Second Tech',
    ]);
    $second->save();
    $worker->handle(app(CandidateSearchAlerts::class));
    expect($this->owner->notifications()->count())->toBe(0);
    $this->travel(1)->minutes();
    $worker->handle(app(CandidateSearchAlerts::class));
    $worker->handle(app(CandidateSearchAlerts::class));
    $notice = $this->owner->notifications()->sole();
    expect($notice->mail_status)->toBe('pending')->and($notice->topic)->toBe('candidate_matches')
        ->and($notice->data['message'])->toContain('1 new and 1 updated')
        ->and(json_encode($notice->data))->not->toContain('Alex', 'Second Tech', 'Diesel', 'Electrical');
    $link = route($notice->data['route'], $notice->data['parameters']);
    $this->post(route('notifications.open', $notice->id))->assertRedirect($link);
    $this->get($link)->assertOk()->assertSee('Alex Rivera')->assertSee('Second Tech')->assertDontSee('Hidden role');
    $this->travel(1)->minutes();
    $worker->handle(app(CandidateSearchAlerts::class));
    expect($this->owner->notifications()->count())->toBe(1);
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $second->forceFill(['skills' => 'Brakes'])->save();
    $this->get($link)->assertOk()->assertDontSee('Alex Rivera')->assertDontSee('Second Tech');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $this->travel(1)->minutes();
    $worker->handle(app(CandidateSearchAlerts::class));
    $this->assertDatabaseCount('candidate_search_matches', 0);
});

test('only due enabled searches queue and delivery honors channel choices and deletion', function (string $frequency, int $days) {
    Queue::fake();
    $this->owner->forceFill(['notification_preferences' => ['candidate_matches' => ['mail' => false, 'inbox' => true]]])->save();
    $this->actingAs($this->owner)->post($this->search, [
        'company' => $this->company->id, 'name' => 'New people', 'frequency' => $frequency, 'skills' => 'Welding',
    ])->assertSessionHasNoErrors();
    $saved = CandidateSearch::sole();
    expect($saved->next_check_at->equalTo(now()->addDays($days)))->toBeTrue();
    $this->profile->forceFill(['skills' => 'Welding'])->save();
    $this->artisan('candidates:search-alerts')->assertSuccessful();
    Queue::assertNotPushed(CheckCandidateSearch::class);
    $this->travel($days)->days();
    $this->artisan('candidates:search-alerts --dry-run')->expectsOutput('1 searches due.')->assertSuccessful();
    Queue::assertNotPushed(CheckCandidateSearch::class);
    $this->artisan('candidates:search-alerts')->assertSuccessful();
    Queue::assertPushed(CheckCandidateSearch::class, fn ($job) => $job->searchId === $saved->id);
    $worker = new CheckCandidateSearch($saved->id);
    $worker->handle(app(CandidateSearchAlerts::class));
    $notice = $this->owner->notifications()->sole();
    expect($notice->mail_status)->toBeNull()->and($notice->data['message'])->toContain('1 new and 0 updated');
    $this->delete(route('employer.search.destroy', $saved))->assertSessionHasNoErrors();
    $this->assertDatabaseCount('candidate_search_matches', 0);
    $this->get(route($notice->data['route'], $notice->data['parameters']))->assertNotFound();
    $worker->handle(app(CandidateSearchAlerts::class));
})->with([['daily', 1], ['weekly', 7]]);

test('candidate alerts stay owner-only and recheck plan and privacy before sending', function () {
    ($this->settings)(['enforce_plans' => true]);
    ($this->grant)('Pro');
    $this->actingAs($this->owner)->post($this->search, [
        'company' => $this->company->id, 'name' => 'Mechanics', 'frequency' => 'instant',
    ])->assertSessionHasNoErrors();
    $saved = CandidateSearch::sole();
    $settings = route('employer.search.frequency', $saved);
    $this->profile->forceFill(['headline' => 'New headline'])->save();
    $this->travel(1)->minutes();
    $worker = new CheckCandidateSearch($saved->id);
    $worker->handle(app(CandidateSearchAlerts::class));
    $notice = $this->owner->notifications()->sole();
    $url = route($notice->data['route'], $notice->data['parameters']);
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->patch($settings, ['frequency' => 'off'])->assertNotFound();
    $this->get($url)->assertNotFound();
    $this->actingAs($this->owner)->get($url)->assertOk();
    $this->travel(2)->days();
    $this->get($url)->assertNotFound();
    $this->patch($settings, ['frequency' => 'weekly'])->assertForbidden();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->refresh()->mail_status)->toBe('skipped');
    $worker->handle(app(CandidateSearchAlerts::class));
    expect($saved->refresh()->frequency)->toBe('off')->and($saved->next_check_at)->toBeNull();
    $this->assertDatabaseCount('candidate_search_matches', 0);
});

test('only current shared credentials trigger suggestions and candidate alerts', function () {
    JobListing::factory()->remote()->published()->for($this->company)->create([
        'title' => 'Mechanic', 'ase_certifications' => ['A1'],
    ]);
    $cert = $this->profile->user->certifications()->forceCreate([
        'kind' => 'ase', 'name' => 'A1', 'shared_label' => 'ASE A1', 'visibility' => 'private',
        'use_for_matching' => true, 'expires_on' => today()->addDay(),
    ]);
    $url = route('employer.search.recommendations');
    $this->actingAs($this->owner)->get($url)->assertOk()->assertDontSee('Alex Rivera');
    $this->post($this->search, ['company' => $this->company->id, 'name' => 'ASE', 'frequency' => 'instant']);
    $saved = CandidateSearch::sole();
    $cert->forceFill(['visibility' => 'employers'])->save();
    $this->get($url)->assertOk()->assertSee('Alex Rivera')->assertSee('Listed credential · A1');
    $this->travel(1)->minutes();
    (new CheckCandidateSearch($saved->id))->handle(app(CandidateSearchAlerts::class));
    $notice = $this->owner->notifications()->sole();
    expect($notice->data['message'])->toContain('0 new and 1 updated');
    $this->travel(2)->days();
    $this->get($url)->assertOk()->assertDontSee('Alex Rivera');
    $this->patch(route('employer.search.frequency', $saved), ['frequency' => 'off'])->assertSessionHasNoErrors();
    $this->assertDatabaseCount('candidate_search_matches', 0);
    $this->get(route($notice->data['route'], $notice->data['parameters']))->assertNotFound();
});

test('listing suggestions rank visible professional matches and only explain shared evidence', function () {
    $job = JobListing::factory()->published()->for($this->company)->create([
        'title' => 'Diesel Technician', 'city' => 'Oakland', 'specialties' => ['Trucks'], 'ase_certifications' => ['A1'],
    ]);
    $this->profile->forceFill(['experience' => [
        ['title' => 'Diesel tech', 'visible' => true, 'company' => 'Private shop'],
        ['title' => 'Secret job', 'visible' => false],
    ], 'credentials' => 'ASE A1'])->save();
    $other = $this->profile->replicate()->forceFill([
        'user_id' => User::factory()->create()->assignRole('candidate')->id,
        'handle' => 'second-tech', 'display_name' => 'Another Tech', 'credentials' => 'ASE A10',
        'experience' => [], 'availability' => 'exploring', 'city' => 'Fresno',
    ]);
    $other->save();
    $url = route('employer.search.recommendations', ['job' => $job->id]);
    $this->actingAs($this->owner)->get($url)->assertOk()->assertSeeInOrder(['Alex Rivera', 'Another Tech'])
        ->assertSee('Experience · diesel, technician')->assertSee('Specialty · Trucks')
        ->assertSee('Same city')->assertDontSee('Private shop')->assertDontSee('Secret job')
        ->assertViewHas('profiles', fn ($rows) => in_array('Listed credential · A1', $rows[0]->match_reasons)
            && ! in_array('Listed credential · A1', $rows[1]->match_reasons));
    $job->update(['title' => 'Secret job', 'specialties' => [], 'ase_certifications' => []]);
    $this->get($url)->assertOk()->assertSee('No suggestions yet');
});

test('suggestions require an active owned listing and current search and discovery permission', function () {
    ($this->settings)(['enforce_plans' => true]);
    $url = route('employer.search.recommendations');
    $this->actingAs($this->profile->user)->get($url)->assertForbidden();
    $this->actingAs($this->owner)->get($url)->assertOk()->assertSee('Compare plans');
    ($this->grant)('Pro');
    $this->get($url)->assertOk()->assertSee('No active listings');
    $this->get($url.'?job='.JobListing::factory()->published()->create()->id)->assertNotFound();
    $this->get($url.'?job='.JobListing::factory()->for($this->company)->create()->id)->assertNotFound();
    $job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'title' => 'Service Advisor', 'eligible_states' => ['NY'],
    ]);
    $this->get($url)->assertDontSee('Alex Rivera');
    $this->get(route('employer.listings.show', $job))->assertOk()
        ->assertSee(route('employer.search.recommendations', ['company' => $this->company->id, 'job' => $job->id]));
    $job->update(['eligible_states' => ['CA']]);
    $this->get($url)->assertSee('Alex Rivera');
    foreach (['visibility' => 'private', 'discoverable' => false, 'accepts_contact' => false] as $field => $value) {
        $original = $this->profile->$field;
        $this->profile->forceFill([$field => $value])->save();
        $this->get($url)->assertOk()->assertDontSee('Alex Rivera');
        $this->profile->forceFill([$field => $original])->save();
    }
    ApplicationSubmission::forceCreate([
        'user_id' => $this->profile->user_id, 'job_listing_id' => $job->id, 'owner_id' => $this->owner->id,
        'applicant' => ['name' => 'Private applicant'], 'job_title' => $job->title, 'company_name' => $this->company->name,
    ]);
    $this->get($url)->assertOk()->assertDontSee('Alex Rivera');
    ($this->settings)(['candidate_directory' => false]);
    $this->get($url)->assertNotFound();
});

test('company entitlements protect search and reports without removing the free directory or basic analytics', function () {
    ($this->settings)(['enforce_plans' => true]);
    $this->get($this->search)->assertRedirect(route('login'));
    $this->actingAs($this->profile->user)->get($this->search)->assertForbidden();
    $this->actingAs($this->owner)->get($this->search)->assertOk()->assertSee('Compare plans')->assertDontSee('Alex Rivera');
    $this->get(route('candidates.index'))->assertSee('Alex Rivera');
    $this->get($this->analytics)->assertOk()->assertViewHas('insights', fn ($insights) => is_null($insights));
    $this->post($this->search, ['company' => $this->company->id, 'name' => 'Denied'])->assertForbidden();
    ($this->grant)('Pro');
    $this->get($this->search)->assertOk()->assertSee('Alex Rivera')->assertDontSee('Select page');
    $this->get($this->analytics)->assertOk()->assertSee('Candidate sources');
    $this->post($this->bulk, $this->pick)->assertForbidden();
    $this->travel(2)->days();
    $this->get($this->search)->assertDontSee('Alex Rivera');
});

test('search combines shared fields, literal terms, recent updates and contact preferences', function () {
    $this->actingAs($this->owner);
    $filters = [
        'skills' => 'diagnostics, Diesel', 'city' => 'Oak', 'state' => 'ca', 'workplace' => 'onsite',
        'availability' => 'open', 'credentials' => 'ASE', 'target_roles' => 'Advisor', 'specialties' => 'Trucks',
        'contactable' => 1, 'updated' => 7, 'unsaved' => 1,
    ];
    $this->get(route('employer.search.index', $filters))->assertOk()->assertSee('Alex Rivera')->assertDontSee('Secret job');
    foreach (['skills=Diesel,Electrical', 'q=Secret', 'credentials=%25', 'city=_laska'] as $query) {
        $this->get($this->search.'?'.$query)->assertOk()->assertSee('No matching candidates');
    }
    $this->getJson($this->search.'?skills=a,b,c,d,e,f')->assertUnprocessable();
    $this->profile->forceFill(['accepts_contact' => false])->save();
    $this->get($this->search.'?contactable=1')->assertSee('No matching candidates');
    $this->putJson(route('employer.search.save', ['handle' => $this->profile->handle, 'company' => $this->company->id]))->assertOk();
    $this->get($this->search.'?unsaved=1')->assertSee('No matching candidates');
    $this->travel(8)->days();
    $this->get($this->search.'?updated=7')->assertSee('No matching candidates');
    ($this->settings)(['candidate_directory' => false]);
    $this->get($this->search)->assertNotFound();
    $this->post($this->bulk, $this->pick)->assertNotFound();
});

test('saved filters are private to their owner and company and rerun against live visibility', function () {
    $params = ['company' => $this->company->id, 'skills' => 'Diesel'];
    $this->actingAs($this->owner)->post($this->search, $params + ['name' => 'Truck techs'])
        ->assertRedirect(route('employer.search.index', $params));
    $saved = CandidateSearch::sole();
    expect($saved->filters)->toEqual(['skills' => 'Diesel'])
        ->and($saved->getRawOriginal('filters'))->not->toContain('Diesel');
    $this->post($this->search, $params + ['name' => 'Truck techs'])->assertSessionHasErrors('name');
    $this->profile->forceFill(['discoverable' => false])->save();
    $this->get(route('employer.search.index', $params))->assertOk()->assertSee('Truck techs')->assertDontSee('Alex Rivera');
    $this->post($this->bulk, $this->pick)->assertNotFound();
    $this->putJson(route('employer.search.save', ['handle' => $this->profile->handle, 'company' => $this->company->id]))->assertNotFound();
    $otherCompany = Employer::factory()->active()->for($this->owner)->create();
    $this->get($this->search.'?company='.$otherCompany->id)->assertOk()->assertDontSee('Truck techs');
    $delete = route('employer.search.destroy', $saved);
    $this->actingAs(User::factory()->create()->assignRole('employer'))->delete($delete)->assertNotFound();
    $this->get(route('employer.search.index', $params))->assertNotFound();
    $this->post($this->bulk, $this->pick)->assertNotFound();
    $this->actingAs($this->owner)->delete($delete)->assertRedirect();
    expect(CandidateSearch::count())->toBe(0);
});

test('bulk actions recheck visibility, list ownership and revisions atomically and preserve notes', function () {
    ($this->settings)(['enforce_plans' => true]);
    ($this->grant)('Premium');
    $this->actingAs($this->owner);
    $list = $this->owner->candidateShortlists()->forceCreate(['name' => 'Diesel', 'name_key' => 'diesel']);
    $foreign = User::factory()->create()->candidateShortlists()->forceCreate(['name' => 'Other', 'name_key' => 'other']);
    $this->get($this->search)->assertOk()->assertSee('Select page');
    $second = $this->profile->replicate()->forceFill([
        'user_id' => User::factory()->create()->assignRole('candidate')->id,
        'handle' => 'casey-hill', 'visibility' => 'private',
    ]);
    $second->save();
    $data = ['picked' => [$this->profile->id, $second->id]] + $this->pick;
    $this->post($this->bulk, $data)->assertNotFound();
    $second->forceFill(['visibility' => 'public'])->save();
    $this->post($this->bulk, ['target' => $foreign->id, 'operation' => 'add'] + $data)->assertNotFound();
    $this->post($this->bulk, ['picked' => range(1, 13)] + $data)->assertSessionHasErrors('picked');
    expect($this->owner->savedCandidates()->count())->toBe(0);
    $this->post($this->bulk, $data)->assertSessionHas('notice', '2 candidates saved.');
    $this->post($this->bulk, $data)->assertRedirect();
    $this->post($this->bulk, ['operation' => 'add', 'target' => $list->id] + $data)->assertRedirect();
    $entries = $list->entries()->get();
    expect($entries)->toHaveCount(2);
    $this->get(route('employer.shortlists.index'))->assertOk()->assertSee('Remove from list');
    $remove = [
        'source' => 'shortlist', 'operation' => 'remove', 'target' => $list->id,
        'picked' => $entries->modelKeys(), 'versions' => $entries->pluck('revision', 'id')->all(),
    ] + $data;
    $last = $entries->last();
    $last->forceFill(['note' => 'Preserve this', 'revision' => $last->revision + 1])->save();
    $this->post($this->bulk, $remove)->assertSessionHasErrors('picked');
    expect($list->entries()->count())->toBe(2);
    $remove['versions'][$last->id] = $last->revision;
    $this->post($this->bulk, $remove)->assertRedirect();
    expect($list->entries()->count())->toBe(0)->and($this->owner->savedCandidates()->count())->toBe(2)
        ->and($last->fresh()->note)->toBe('Preserve this');
});

test('advanced analytics isolate listings, compare periods and ignore notes for stage aging', function () {
    $add = function (int $days, string $stage) {
        $job = JobListing::factory()->published()->for($this->company)->create([
            'title' => 'Service Advisor', 'workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null,
        ]);

        return PipelineEntry::forceCreate([
            'job_listing_id' => $job->id, 'employer_id' => $this->company->id, 'user_id' => $this->owner->id,
            'candidate_profile_id' => $this->profile->id, 'stage' => $stage, 'created_at' => now()->subDays($days),
            'follow_up_on' => now()->subDay(),
        ]);
    };
    $card = $add(12, 'interviewing');
    $card->activities()->forceCreate(['stage' => 'interviewing', 'created_at' => now()->subDays(9)]);
    $card->record(note: 'Private note');
    $add(39, 'rejected');
    $add(6, 'hired');
    $this->actingAs($this->owner)->get(route('employer.analytics.recruiting'))->assertOk()->assertDontSee('Open pipeline today');
    $result = $this->get($this->analytics)->assertOk()->assertSee('Open pipeline today')->assertDontSee('Private note')->viewData('insights');
    expect($result['sources']['sourced'])->toBe(['current' => 2, 'prior' => 1, 'hired' => 1])
        ->and($result['stages'])->toHaveCount(1)
        ->and($result['stages']['interviewing']->waiting)->toBe(1)
        ->and($result['stages']['interviewing']->overdue)->toBe(1);
    $scope = $this->get($this->analytics.'&listing='.$card->job_listing_id)->assertOk()->viewData('insights');
    expect($scope['sources']['sourced'])->toBe(['current' => 1, 'prior' => 0, 'hired' => 0]);
});

test('team analytics honor Quick Apply assignment and withdrawal without granting owner search access', function () {
    ($this->settings)(['enforce_plans' => true]);
    ($this->grant)('Pro');
    $recruiter = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate([
        'owner_id' => $this->owner->id, 'user_id' => $recruiter->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay(),
    ]);
    $job = JobListing::factory()->published()->for($this->company)->create([
        'title' => 'Service Advisor', 'workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null,
    ]);
    $submission = ApplicationSubmission::forceCreate([
        'user_id' => $this->profile->user_id, 'job_listing_id' => $job->id, 'owner_id' => $this->owner->id,
        'applicant' => ['name' => 'Private applicant'], 'job_title' => $job->title, 'company_name' => $this->company->name,
        'share_with_recruiter' => true,
    ]);
    $entry = PipelineEntry::forceCreate([
        'user_id' => $this->owner->id, 'employer_id' => $this->company->id, 'job_listing_id' => $job->id,
        'application_submission_id' => $submission->id, 'stage' => 'interested',
    ]);
    $counts = fn () => $this->get($this->analytics)->assertOk()->assertDontSee('Private applicant')
        ->viewData('insights')['sources']['applied']['current'];
    $this->actingAs($this->owner);
    expect($counts())->toBe(1);
    $this->actingAs($recruiter)->get($this->search.'?company='.$this->company->id)->assertNotFound();
    expect($counts())->toBe(0);
    $entry->forceFill(['assigned_to' => $recruiter->id])->save();
    expect($counts())->toBe(1);
    $submission->forceFill(['withdrawn_at' => now()])->save();
    expect($counts())->toBe(0);
});

test('linking a later application preserves the original sourced profile in comparisons', function () {
    $job = JobListing::factory()->published()->for($this->company)->create([
        'title' => 'Service Advisor', 'workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null,
    ]);
    $submission = ApplicationSubmission::forceCreate([
        'user_id' => $this->profile->user_id, 'job_listing_id' => $job->id, 'owner_id' => $this->owner->id,
        'applicant' => ['name' => 'Alex Rivera'], 'job_title' => $job->title, 'company_name' => $this->company->name,
    ]);
    PipelineEntry::forceCreate([
        'user_id' => $this->owner->id, 'employer_id' => $this->company->id, 'job_listing_id' => $job->id,
        'candidate_profile_id' => $this->profile->id, 'application_submission_id' => $submission->id,
        'stage' => 'hired', 'created_at' => now()->subDays(12),
    ]);
    $sources = $this->actingAs($this->owner)->get($this->analytics)->assertOk()->viewData('insights')['sources'];
    expect($sources['sourced']['hired'])->toBe(1)->and($sources['applied']['current'])->toBe(0);
});
