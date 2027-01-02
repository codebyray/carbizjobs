<?php

use App\Enums\BusinessType;
use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\JobListing;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->shop = Employer::factory()->active()->create(['name' => 'Valley Auto Works', 'business_type' => BusinessType::Repair]);
    $this->job = JobListing::factory()->published()->remote()->for($this->shop)->create(['title' => 'Service advisor']);
    $this->matches = route('candidate.employers.index');
    $this->saved = route('candidate.employers.saved');
    $this->save = route('candidate.employers.save', $this->shop);
    $this->actingAs($this->candidate);
});

test('one eligible opening per public company with explanations, no private or processed jobs', function () {
    JobListing::factory()->published()->remote()->for($this->shop)->create(['title' => 'Confidential listing', 'is_confidential' => true]);
    $newer = JobListing::factory()->published()->remote()->for($this->shop)->create(['title' => 'Parts manager', 'published_at' => now()]);
    $this->get($this->matches)->assertOk()->assertSee('Recently hiring')->assertSee('Parts manager')
        ->assertDontSee('Confidential listing')->assertDontSee('Service advisor')->assertViewHas('jobs', fn ($jobs) => $jobs->count() === 1);
    $this->put(route('candidate.recommendations.dismiss', ['direct', $newer]))->assertRedirect();
    $this->get($this->matches)->assertDontSee('Parts manager')->assertSee('Service advisor');
    $this->put(route('candidate.following.store', $this->shop), ['from' => 'matches'])->assertRedirect($this->matches);
    $this->get($this->matches)->assertSee('Employer you follow')->assertSee('Following · Weekly');
    $this->job->update(['is_confidential' => true]);
    $this->get($this->matches)->assertSee('No new employer matches')->assertDontSee('Valley Auto Works');
});

test('the strongest eligible opening wins over newer jobs from the same employer', function () {
    $this->job->forceFill(['vehicle_brands' => ['Ford'], 'published_at' => now()->subDay()])->save();
    JobListing::factory()->published()->remote()->for($this->shop)->create(['title' => 'Newer listing', 'published_at' => now()]);
    $this->put(route('candidate.recommendations.update'), ['vehicle_brands' => 'Ford', 'workplace' => 'remote'])->assertSessionHasNoErrors();
    $this->get($this->matches)->assertOk()->assertSee('Service advisor')->assertSee('Your job match')->assertSee('Ford')->assertDontSee('Newer listing');
});

test('employer preferences use published scores and a single facility and survive job preference edits', function () {
    $this->shop->forceFill([
        'workplace_profile' => ['features' => ['lifts']],
        'career_locations' => [['name' => 'Valley Annex', 'workplace' => ['climate' => 'both', 'features' => ['ase_support']]]],
    ])->save();
    EmployerReputation::forceCreate([
        'employer_id' => $this->shop->id, 'owner_id' => $this->shop->user_id, 'business_name' => $this->shop->name,
        'version' => Str::uuid()->toString(), 'totals' => [],
        'published' => ['categories' => ['overall' => ['count' => 10, 'average' => 4.3]]],
    ]);
    $url = route('candidate.employers.preferences');
    $this->put($url, ['features' => ['unknown']])->assertSessionHasErrors('features.0');
    $this->put($url, ['climate' => 'both', 'features' => ['lifts']])->assertRedirect($this->matches);
    $this->candidate->refresh();
    $this->get($this->matches)->assertOk()->assertSee('No new employer matches');
    $this->put($url, ['climate' => 'both', 'features' => ['ase_support'], 'rating' => '4'])->assertSessionHasNoErrors();
    $this->put(route('candidate.recommendations.update'), ['workplace' => 'remote'])->assertSessionHasNoErrors();
    $this->candidate->refresh();
    $this->get($this->matches)->assertOk()->assertSee('Valley Annex')->assertSee('Matches your employer preferences')->assertSee('Overall · 4.0+');
    $this->put($url, ['rating' => '4.5'])->assertSessionHasNoErrors();
    $this->candidate->refresh();
    $this->get($this->matches)->assertSee('No new employer matches');
    $this->put($url, ['verified' => '1'])->assertSessionHasNoErrors();
    $this->candidate->refresh();
    $this->get($this->matches)->assertSee('No new employer matches');
    $this->put($url)->assertSessionHasNoErrors();
    expect($this->candidate->refresh()->recommendation_preferences['workplace'])->toBe('remote');
    $this->get($this->matches)->assertSee('Valley Auto Works');
});

test('a save is idempotent, suggests similar employers and leaves alerts independent', function () {
    $other = Employer::factory()->active()->create(['name' => 'Another Repair Co', 'business_type' => BusinessType::Repair]);
    JobListing::factory()->published()->remote()->for($other)->create();
    $this->get($this->shop->publicUrl())->assertSee('Save Valley Auto Works privately');
    $this->put($this->save, ['from' => 'profile'])->assertRedirect($this->shop->publicUrl());
    $this->put($this->save, ['from' => 'matches'])->assertRedirect($this->matches);
    expect($this->candidate->savedEmployers()->count())->toBe(1)->and($this->candidate->employerFollows()->count())->toBe(0);
    $this->get($this->matches)->assertOk()->assertDontSee('Valley Auto Works')->assertSee('Another Repair Co')->assertSee('Same business type as a saved employer');
    $this->get(route('companies.index'))->assertSee('Edit private note for Valley Auto Works');
    $this->put(route('candidate.following.store', $this->shop), ['from' => 'shortlist'])->assertRedirect(route('candidate.employers.saved', ['company' => $this->shop->id]));
    $this->get($this->saved)->assertOk()->assertSee('Following · Weekly');
    $this->delete($this->save)->assertRedirect($this->saved);
    expect($this->candidate->employerFollows()->count())->toBe(1)->and($this->candidate->savedEmployers()->count())->toBe(0);
});

test('shortlists and notes are private, encrypted and scoped to the owner even on forged requests', function () {
    $this->put($this->save);
    $note = 'Private <strong>question</strong>';
    $this->patch($this->save, ['note' => $note, 'new_list' => 'My prospects'])->assertSessionHasNoErrors();
    $list = $this->candidate->employerShortlists()->sole();
    $entry = $this->candidate->savedEmployers()->sole();
    expect($entry->getRawOriginal('note'))->not->toContain('Private')
        ->and($list->getRawOriginal('name'))->not->toContain('prospects')
        ->and($entry->toArray())->not->toHaveKey('note')->and($list->toArray())->not->toHaveKey('name');
    $url = route('candidate.employers.lists.rename', $list);
    $filter = $this->saved.'?list='.$list->id;
    $this->get($filter)->assertOk()->assertSee($note)->assertSee('My prospects (1)')->assertHeaderContains('Cache-Control', 'no-store');
    $this->get($this->shop->publicUrl())->assertDontSee('My prospects')->assertDontSee($note);
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $this->get($filter)->assertNotFound();
    $this->delete($this->save)->assertNotFound();
    $this->patch($url, ['name' => 'Intrusion'])->assertNotFound();
    $this->delete($url)->assertNotFound();
    $this->put($this->save);
    $this->patch($this->save, ['note' => 'Intrusion', 'lists' => [$list->id]])->assertNotFound();
    $this->get($this->saved)->assertOk()->assertDontSee($note)->assertDontSee('My prospects')->assertDontSee('Intrusion');
    expect($entry->fresh()->note)->toBe($note);
    $this->actingAs($this->shop->user->assignRole('employer'))->get($this->saved)->assertForbidden();
    $this->get($this->matches)->assertForbidden();
    $this->put($this->save)->assertForbidden();
});

test('editing multiple shortlists, deleting a list and losing public visibility preserve private notes', function () {
    $create = route('candidate.employers.lists.create');
    $this->post($create, ['name' => 'Local'])->assertSessionHasNoErrors();
    $this->post($create, ['name' => 'local'])->assertSessionHasErrors('name');
    $list = $this->candidate->employerShortlists()->sole();
    $url = route('candidate.employers.lists.rename', $list);
    $this->patch($url, ['name' => 'Nearby'])->assertSessionHasNoErrors();
    $this->put($this->save);
    $this->patch($this->save, ['note' => 'Ask about benefits', 'lists' => [$list->id], 'new_list' => 'Top choices'])->assertSessionHasNoErrors();
    $this->get($this->saved)->assertSee('Nearby (1)')->assertSee('Top choices (1)');
    $this->patch($this->save, ['note' => str_repeat('x', 2001)])->assertSessionHasErrors('note');
    $this->delete($url)->assertRedirect($this->saved);
    $this->job->delete();
    $this->get($this->saved)->assertSee('Ask about benefits')->assertSee('Top choices (1)')->assertDontSee('Nearby')
        ->assertSee('Employer no longer available')->assertDontSee('Valley Auto Works');
    $this->put($this->save)->assertNotFound();
    $this->delete($this->save)->assertRedirect($this->saved);
    $this->assertDatabaseCount('employer_shortlist_members', 0);
});
