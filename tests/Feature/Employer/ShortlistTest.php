<?php

use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->other = User::factory()->create()->assignRole('employer');
    $this->member = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate([
        'user_id' => $this->member->id, 'handle' => 'alex-rivera', 'display_name' => 'Alex Rivera',
        'visibility' => 'public', 'discoverable' => true, 'headline' => 'Shop foreman',
        'city' => 'Oakland', 'state_code' => 'CA', 'availability' => 'open', 'workplace' => 'onsite',
        'skills' => 'Diagnostics, Diesel', 'experience' => [['title' => 'Secret job', 'visible' => false]],
    ]);
    $this->index = route('employer.shortlists.index');
    $this->save = route('candidates.save', $this->profile->handle);
    $this->createList = route('employer.shortlists.create');
    $this->bookmark = function () {
        $this->actingAs($this->owner)->putJson($this->save)->assertOk();

        return $this->owner->savedCandidates()->sole();
    };
});

test('recruiting timeline on a shortlist is private and respects profile visibility', function () {
    $saved = ($this->bookmark)();
    $url = route('employer.shortlists.record', $saved).'?tab=activity';
    $this->get($url)->assertOk()->assertSee('Candidate saved')->assertDontSee('Offers & decisions');
    $this->actingAs($this->other)->get($url)->assertNotFound();
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->actingAs($this->owner)->get($url)->assertNotFound();
});

test('verified employers save once from directory or direct link and see the saved state', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    $this->putJson($this->save)->assertUnauthorized();
    $this->get(route('candidates.index'))->assertOk()->assertDontSee('data-save-candidate');
    $this->actingAs($this->member)->get($this->profile->url())->assertDontSee('data-save-candidate');
    $this->putJson($this->save)->assertForbidden();
    $this->get($this->index)->assertForbidden();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('employer'))->putJson($this->save)->assertForbidden();
    $this->actingAs($this->owner)->get($this->index)->assertOk()->assertSee('No saved candidates');
    $this->get(route('candidates.index'))->assertOk()->assertSee($this->save)->assertSee('data-save-candidate');
    $this->get($this->profile->url())->assertOk()->assertSee($this->save);
    $this->put($this->save)->assertRedirect($this->profile->url())->assertSessionHas('notice');
    $this->putJson($this->save)->assertOk()->assertJsonPath('message', 'Candidate already saved.');
    $this->assertDatabaseCount('saved_candidates', 1);
    $this->get(route('candidates.index'))->assertSee('Manage Alex Rivera')->assertDontSee('data-save-candidate');
    $this->get($this->profile->url())->assertSee('Saved · Manage')->assertDontSee('data-save-candidate');
    $this->get($this->index)->assertOk()->assertSee('Alex Rivera')->assertSee('Lists &amp; note', false)->assertDontSee('Secret job')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->actingAs($this->other)->get($this->profile->url())->assertSee('data-save-candidate');
    $this->get($this->index)->assertDontSee('Alex Rivera');
});

test('custom lists keep one encrypted note per saved candidate, preserve filters and survive list deletion', function () {
    $saved = ($this->bookmark)();
    $this->post($this->createList, ['name' => 'Diesel techs'])->assertSessionHas('notice');
    $list = $this->owner->candidateShortlists()->sole();
    $this->post($this->createList, ['name' => '  DIESEL   techs  '])->assertSessionHasErrors('name');
    $this->patch(route('employer.shortlists.rename', $list), ['name' => 'Shop leads'])->assertSessionHas('notice');
    $update = route('employer.shortlists.update', [$saved, 'q' => 'Diesel']);
    $this->patch($update, ['revision' => 1, 'note' => 'Call next week', 'lists' => [$list->id], 'new_list' => 'Oakland team'])
        ->assertRedirect($this->index.'?q=Diesel')->assertSessionHas('notice');
    expect($saved->refresh()->note)->toBe('Call next week')->and($saved->shortlists)->toHaveCount(2)
        ->and(DB::table('saved_candidates')->value('note'))->not->toContain('Call next week');
    $this->get($this->index.'?list='.$list->id)->assertOk()->assertSee('Shop leads')->assertSee('Oakland team')->assertSee('Call next week')->assertSee('data-confirm', false);
    $this->get($this->index.'?list=unfiled')->assertDontSee('Alex Rivera');
    $this->get($this->profile->url())->assertDontSee('Call next week');
    $this->patch($update, ['revision' => 1, 'note' => 'Stale update'])->assertSessionHasErrors('revision');
    $this->delete(route('employer.shortlists.remove', $saved), ['revision' => 1])->assertSessionHasErrors('revision');
    $this->delete(route('employer.shortlists.delete', $list))->assertSessionHas('notice');
    expect($saved->refresh()->note)->toBe('Call next week')->and($saved->shortlists)->toHaveCount(1);
    $this->patch($update, ['revision' => 2, 'note' => ''])->assertSessionHas('notice');
    $this->get($this->index.'?list=unfiled')->assertSee('Alex Rivera')->assertDontSee('Call next week');
    $this->delete(route('employer.shortlists.remove', $saved), ['revision' => 3])->assertSessionHas('notice');
    $this->assertDatabaseCount('saved_candidates', 0);
    $this->assertDatabaseCount('candidate_shortlist_members', 0);
});

test('saved links target the exact candidate and the last removal returns to a populated page', function () {
    $saved = ($this->bookmark)();
    foreach (range(1, 12) as $id) {
        $candidate = User::factory()->create()->assignRole('candidate');
        $profile = CandidateProfile::forceCreate(['user_id' => $candidate->id, 'handle' => 'alex-rivera-'.$id,
            'display_name' => 'Other person '.$id, 'visibility' => 'public', 'discoverable' => false]);
        $this->putJson(route('candidates.save', $profile->handle))->assertOk();
    }
    $this->get($this->index.'?q=%40alex-rivera')->assertOk()->assertSee('Alex Rivera')->assertDontSee('Other person');
    $this->get($this->index.'?sort=oldest')->assertOk()->assertSee('Alex Rivera')->assertDontSee('Other person 12');
    $this->get($this->index.'?page=2')->assertOk()->assertSee('Alex Rivera');
    $this->followingRedirects()->delete(route('employer.shortlists.remove', [$saved, 'page' => 2]), ['revision' => 1])
        ->assertOk()->assertSee('Other person 12')->assertSee('Candidate removed from all shortlists.');
});

test('a second employer cannot use another account’s lists or change its private notes', function () {
    $saved = ($this->bookmark)();
    $this->patch(route('employer.shortlists.update', $saved), ['revision' => 1, 'new_list' => 'Private team', 'note' => 'Internal review'])->assertSessionHas('notice');
    $list = $this->owner->candidateShortlists()->sole();
    $this->actingAs($this->other)->putJson($this->save)->assertOk();
    $this->get($this->index)->assertOk()->assertSee('Alex Rivera')->assertDontSee('Private team')->assertDontSee('Internal review');
    $this->get($this->index.'?list='.$list->id)->assertNotFound();
    $this->patch(route('employer.shortlists.rename', $list), ['name' => 'Wrong owner'])->assertNotFound();
    $this->delete(route('employer.shortlists.delete', $list))->assertNotFound();
    $this->delete(route('employer.shortlists.remove', $saved), ['revision' => 2])->assertNotFound();
    $this->patch(route('employer.shortlists.update', $saved), ['revision' => 2, 'note' => 'X'])->assertNotFound();
    $mine = $this->other->savedCandidates()->sole();
    $this->patch(route('employer.shortlists.update', $mine), ['revision' => 1, 'note' => 'X', 'lists' => [$list->id]])->assertSessionHasErrors('lists');
    expect($saved->refresh()->note)->toBe('Internal review')->and($mine->refresh()->note)->toBeNull()->and($mine->shortlists)->toHaveCount(0);
    $this->post($this->createList, ['name' => 'Private team'])->assertSessionHas('notice');
});

test('search and list counts respect current visibility and approved employer status', function () {
    $this->profile->forceFill(['visibility' => 'employers'])->save();
    $this->actingAs($this->owner)->putJson($this->save)->assertNotFound();
    $company = Employer::factory()->active()->for($this->owner)->create();
    $saved = ($this->bookmark)();
    $update = route('employer.shortlists.update', $saved);
    $this->patch($update, ['revision' => 1, 'note' => 'Private message', 'new_list' => 'Hires'])->assertSessionHas('notice');
    $this->get($this->index.'?q=Diesel+Oakland&workplace=onsite&availability=open')->assertOk()->assertSee('Alex Rivera');
    foreach (['q=Secret', 'q=Private', 'workplace=remote', 'availability=available', 'q=%25'] as $filter) {
        $this->get($this->index.'?'.$filter)->assertOk()->assertDontSee('Alex Rivera');
    }
    $company->forceFill(['status' => 'suspended'])->save();
    $this->get($this->index)->assertOk()->assertDontSee('Alex Rivera')->assertDontSee('Private message')->assertViewHas('total', 0)
        ->assertViewHas('lists', fn ($lists) => $lists->first()->entries_count === 0);
    $this->patch($update, ['revision' => 2, 'note' => 'Changed'])->assertNotFound();
    $company->forceFill(['status' => 'active'])->save();
    $this->profile->forceFill(['visibility' => 'private', 'discoverable' => false])->save();
    $this->get($this->index)->assertDontSee('Alex Rivera')->assertDontSee('Private message');
    $this->putJson($this->save)->assertNotFound();
    $this->profile->forceFill(['visibility' => 'public'])->save();
    PlatformSetting::whereKey(1)->update(['options' => ['candidate_directory' => false]]);
    $this->get($this->index)->assertSee('Alex Rivera')->assertDontSee('Browse candidates');
    $this->member->removeRole('candidate');
    $this->get($this->index)->assertDontSee('Alex Rivera')->assertViewHas('total', 0);
    $this->profile->delete();
    $this->assertDatabaseCount('saved_candidates', 0);
    $this->assertDatabaseCount('candidate_shortlist_members', 0);
});
