<?php

use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PipelineEntry;
use App\Models\PlatformSetting;
use App\Models\TalentPool;
use App\Models\TalentPoolEntry;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->teammate = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->seat = $this->company->hiringMembers()->forceCreate([
        'owner_id' => $this->owner->id, 'user_id' => $this->teammate->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay(),
    ]);
    $this->person = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->person->id, 'handle' => 'alex-rivera', 'display_name' => 'Alex Rivera',
        'headline' => 'Service Advisor', 'visibility' => 'employers', 'discoverable' => true, 'intro' => 'Advisor',
    ]);
    $this->url = route('employer.pools.index', ['company' => $this->company->id]);
    $this->add = route('employer.pools.add');
    $this->data = [
        'destination' => $this->company->id.':new', 'name' => 'Future hires',
        'source' => 'profile', 'id' => $this->profile->id, 'note' => 'Ask about diesel training',
        'tags' => 'Diesel, fleet, DIESEL',
    ];
    $this->actingAs($this->owner);
});

test('the team shares discoverable prospects and encrypted notes independently of private shortlists', function () {
    $saved = $this->owner->savedCandidates()->create(['candidate_profile_id' => $this->profile->id]);
    $saved->forceFill(['note' => 'Private reminder'])->save();
    $this->get(route('employer.shortlists.index'))->assertOk()->assertSee('Add to pool');
    $this->post($this->add, $this->data)->assertSessionHas('notice');
    $item = TalentPoolEntry::sole();
    expect($item->tags)->toBe(['diesel', 'fleet'])
        ->and(DB::table('talent_pool_entries')->value('note'))->not->toContain('Ask about')
        ->and($saved->refresh()->note)->toBe('Private reminder');
    $this->get($this->url.'&q=rivera&tag=Diesel&source=profile')->assertOk()->assertSee('Alex Rivera')
        ->assertSee('Ask about diesel training')->assertDontSee('Private reminder');
    $this->get($this->url.'&tag=sales')->assertOk()->assertDontSee('Alex Rivera');
    $this->get($this->url.'&source=application')->assertOk()->assertDontSee('Alex Rivera');
    $this->actingAs($this->teammate)->get($this->url)->assertOk()->assertSee('Alex Rivera')->assertDontSee('Private reminder');
    $this->get($this->profile->url())->assertOk();
    $this->get(route('candidates.index'))->assertDontSee('Alex Rivera');
    $edit = route('employer.pools.update', [$this->company, $item]);
    $this->patch($edit, ['note' => 'Updated note', 'revision' => 1, 'tags' => 'new'])->assertSessionHas('notice');
    $this->actingAs($this->owner)->patch($edit, ['note' => 'Stale', 'revision' => 1])->assertSessionHasErrors('revision');
    expect($item->refresh()->note)->toBe('Updated note')->and($item->updated_by)->toBe($this->teammate->id);
    $this->delete(route('employer.pools.remove', [$this->company, $item]), ['revision' => 2])->assertSessionHas('notice');
    $this->assertDatabaseCount('talent_pool_entries', 0);
    expect($saved->fresh()->note)->toBe('Private reminder');
    $this->actingAs($this->teammate)->get($this->profile->url())->assertNotFound();
});

test('only accepted members see matching company records and viewers cannot change them', function () {
    $this->post($this->add, $this->data)->assertSessionHas('notice');
    $item = TalentPoolEntry::sole();
    $this->seat->forceFill(['role' => 'viewer'])->save();
    $this->actingAs($this->teammate)->get($this->url)->assertOk()->assertSee('View only')
        ->assertSee('Ask about diesel training')->assertDontSee('New pool')->assertDontSee('Delete pool');
    $this->post(route('employer.pools.create', $this->company), ['name' => 'Seasonal'])->assertNotFound();
    $this->patch(route('employer.pools.update', [$this->company, $item]), ['revision' => 1])->assertNotFound();
    $this->delete(route('employer.pools.remove', [$this->company, $item]), ['revision' => 1])->assertNotFound();
    $this->seat->forceFill(['accepted_at' => null])->save();
    $this->get($this->url)->assertNotFound();
    $this->get($this->profile->url())->assertNotFound();
    $this->seat->delete();
    $this->get($this->url)->assertNotFound();
    $this->actingAs($this->person)->get($this->url)->assertForbidden();
    $this->company->forceFill(['user_id' => $this->teammate->id])->save();
    $this->actingAs($this->teammate)->get($this->url)->assertOk()->assertDontSee('Future hires');
    $this->get($this->url.'&pool='.$item->talent_pool_id)->assertNotFound();
});

test('lost discovery removes prospects from access, counts and mutations', function (string $change) {
    $this->post($this->add, $this->data)->assertSessionHas('notice');
    $item = TalentPoolEntry::sole();
    match ($change) {
        'private' => $this->profile->forceFill(['visibility' => 'private'])->save(),
        'unlisted' => $this->profile->forceFill(['discoverable' => false])->save(),
        'directory' => PlatformSetting::findOrFail(1)->forceFill(['options' => ['candidate_directory' => false]])->save(),
        'block' => $this->profile->contactRequests()->forceCreate([
            'sender_id' => $this->owner->id, 'employer_id' => $this->company->id, 'status' => 'blocked', 'introduction' => 'Introduction',
        ]),
    };
    request()->attributes->remove(PlatformSetting::class);
    $this->actingAs($this->teammate)->get($this->url)->assertOk()->assertDontSee('Alex Rivera')
        ->assertDontSee('Ask about diesel training')->assertViewHas('counts', fn ($counts) => $counts->isEmpty());
    $this->get($this->profile->url())->assertNotFound();
    $this->actingAs($this->owner)->patch(route('employer.pools.update', [$this->company, $item]), ['revision' => 1])->assertNotFound();
    $this->post($this->add, ['name' => 'No access'] + $this->data)->assertNotFound();
    $this->assertDatabaseCount('talent_pools', 1);
})->with(['private', 'unlisted', 'directory', 'block']);

test('past applications keep their exact assignment and consent restrictions without exposing a profile', function () {
    $job = JobListing::factory()->remote()->published()->for($this->company)->create();
    $submission = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'user_id' => $this->person->id, 'owner_id' => $this->owner->id,
        'job_title' => $job->title, 'company_name' => $this->company->name, 'rejected_at' => now(),
        'applicant' => ['name' => 'Past applicant', 'email' => 'secret@example.test', 'experience' => 'Private experience', 'responses' => []],
    ]);
    $this->get(route('employer.applicants.index'))->assertOk()->assertSee('Add to pool');
    $payload = ['source' => 'application', 'id' => $submission->id] + $this->data;
    $other = Employer::factory()->active()->for($this->owner)->create();
    $this->post($this->add, ['destination' => $other->id.':new'] + $payload)->assertNotFound();
    $this->post($this->add, $payload)->assertSessionHas('notice');
    $this->get($this->url.'&source=application&q=Past')->assertOk()->assertSee('Past applicant')
        ->assertDontSee('secret@example.test')->assertDontSee('Private experience')->assertDontSee('Alex Rivera');
    $this->actingAs($this->teammate)->get($this->url)->assertOk()->assertDontSee('Past applicant')->assertDontSee('Ask about diesel training');
    $this->post($this->add, ['name' => 'Unauthorized'] + $payload)->assertNotFound();
    $card = PipelineEntry::forceCreate([
        'user_id' => $this->owner->id, 'employer_id' => $this->company->id, 'job_listing_id' => $job->id,
        'assigned_to' => $this->teammate->id, 'application_submission_id' => $submission->id, 'stage' => 'interested',
    ]);
    $this->get($this->url)->assertOk()->assertDontSee('Past applicant');
    $submission->forceFill(['share_with_recruiter' => true])->save();
    $this->get($this->url)->assertOk()->assertSee('Past applicant')->assertSee('Ask about diesel training');
    $this->get($this->profile->url())->assertNotFound();
    $card->forceFill(['assigned_to' => null])->save();
    $this->get($this->url)->assertOk()->assertDontSee('Past applicant');
    $submission->forceFill(['withdrawn_at' => now()])->save();
    $this->actingAs($this->owner)->get($this->url)->assertOk()->assertDontSee('Past applicant');
});

test('company names and memberships are unique and only owners manage existing pools', function () {
    $create = route('employer.pools.create', $this->company);
    $this->actingAs($this->teammate)->post($create, ['name' => 'Service team'])->assertSessionHas('notice');
    $pool = TalentPool::sole();
    $this->post($create, ['name' => ' SERVICE   Team '])->assertSessionHasErrors('name');
    $rename = route('employer.pools.rename', [$this->company, $pool]);
    $delete = route('employer.pools.destroy', [$this->company, $pool]);
    $this->patch($rename, ['name' => 'Sales', 'revision' => 1])->assertNotFound();
    $this->delete($delete, ['revision' => 1])->assertNotFound();
    $this->actingAs($this->owner)->patch($rename, ['name' => 'Sales', 'revision' => 1])->assertSessionHas('notice');
    $payload = ['destination' => $this->company->id.':'.$pool->id] + $this->data;
    $this->post($this->add, ['tags' => str_repeat('a', 33)] + $payload)->assertSessionHasErrors('tags');
    $this->post($this->add, $payload)->assertSessionHas('notice');
    $this->post($this->add, $payload)->assertSessionHasErrors('destination');
    $this->delete($delete, ['revision' => 1])->assertSessionHasErrors('revision');
    $this->delete($delete, ['revision' => 2])->assertSessionHas('notice');
    $this->assertDatabaseCount('talent_pool_entries', 0);
    $this->assertDatabaseCount('candidate_profiles', 1);
});
