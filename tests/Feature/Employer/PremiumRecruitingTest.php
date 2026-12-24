<?php

use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\CandidateSearch;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 14:00:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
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
