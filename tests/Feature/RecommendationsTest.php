<?php

use App\Livewire\JobBoard;
use App\Models\ExternalJob;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'CO', 'name' => 'Colorado']]);
    ZipCode::insert([
        ['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]', 'latitude' => 33.91, 'longitude' => -117.18],
        ['code' => '92557', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]', 'latitude' => 33.98, 'longitude' => -117.24],
    ]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->index = route('candidate.recommendations.index');
    $this->prefs = route('candidate.recommendations.preferences');
    $this->partner = ExternalJob::factory()->for(JobSource::factory()->create(['is_enabled' => true, 'attribution' => 'Test feed']), 'source');
    Http::preventStrayRequests();
    Notification::fake();
});

test('a new candidate sees recent public jobs with the correct links and source, without side effects', function () {
    $direct = JobListing::factory()->published()->create(['title' => 'Quiet hiring', 'is_confidential' => true]);
    $partner = $this->partner->create(['title' => 'Partner opportunity']);
    $duplicate = $this->partner->create(['title' => 'Duplicate listing', 'deduplication_key' => $direct->deduplication_key]);
    $hidden = $this->partner->create(['title' => 'Withdrawn listing', 'withdrawn_at' => now()]);
    $draft = JobListing::factory()->create(['title' => 'Draft opening']);
    $expired = JobListing::factory()->published()->create(['published_at' => now()->subDays(40), 'title' => 'Expired opening']);
    $this->actingAs($this->candidate)->get($this->index)->assertOk()
        ->assertSeeInOrder(['Latest openings', 'Direct listings', $direct->publicUrl(), 'Confidential', 'Partner listings', $partner->publicUrl(), 'via Test feed'])
        ->assertDontSee($direct->employer->name)->assertDontSee($direct->apply_url)
        ->assertDontSee($duplicate->title)->assertDontSee($hidden->title)->assertDontSee($draft->title)->assertDontSee($expired->title);
    $this->get(route('dashboard'))->assertOk()->assertSee($this->index)->assertSee($direct->publicUrl())->assertSee($partner->publicUrl());
    $this->assertDatabaseCount('job_clicks', 0);
    $this->assertDatabaseCount('job_applications', 0);
    Notification::assertNothingSent();
    Http::assertNothingSent();
});

test('follows rank older public jobs before newer matches and cannot identify confidential openings', function () {
    $first = JobListing::factory()->published()->create(['title' => 'Priority role', 'published_at' => now()->subDays(10)]);
    $secret = JobListing::factory()->for($first->employer)->published()->create(['title' => 'Private opening', 'is_confidential' => true]);
    $this->actingAs($this->candidate)->put(route('candidate.following.store', $first->employer_id))->assertRedirect();
    $this->get($this->index)->assertOk()->assertSee($first->title)->assertSee('Employer you follow')->assertDontSee($secret->title);
    $saved = JobListing::factory()->published()->create(['title' => 'Bookmarked role']);
    $this->put(route('candidate.bookmark', ['direct', $saved->id]))->assertRedirect();
    $tracked = $this->partner->create(['title' => 'Already applied']);
    $this->candidate->applications()->create(['external_job_id' => $tracked->id, 'status' => 'applied', 'notes' => 'Personal contact']);
    $other = $this->partner->create(['title' => 'Related partner role']);
    JobListing::factory()->published()->count(14)->create();
    $this->get($this->index)->assertOk()->assertViewHas('direct', fn ($jobs) => $jobs->count() === 12 && $jobs->first()->is($first))
        ->assertSee('Same category as a saved job')->assertSee('Same ZIP as a saved job')->assertDontSee($saved->title)
        ->assertDontSee($tracked->title)->assertDontSee('Personal contact')->assertSee($other->title);
    $this->get(route('dashboard'))->assertOk()->assertViewHas('preview', fn ($jobs) => $jobs->count() === 3 && $jobs->first()->is($first));
});

test('saved partner signals respect visibility and never recommend the existing bookmark', function () {
    $saved = $this->partner->create(['title' => 'Original partner job']);
    $related = JobListing::factory()->published()->create(['title' => 'Similar local role']);
    $this->actingAs($this->candidate)->put(route('candidate.bookmark', ['partner', $saved->id]))->assertRedirect();
    $this->get($this->index)->assertOk()->assertSee($related->title)->assertSee('Same category as a saved job')->assertDontSee($saved->title);
    $saved->source->forceFill(['is_enabled' => false])->save();
    $this->get($this->index)->assertOk()->assertSee('Latest openings')->assertDontSee('Same category as a saved job');
});

test('category, radius and work preferences narrow both sources and can be reset', function () {
    $near = JobListing::factory()->published()->create(['title' => 'Nearby position', 'zip_code' => '92557']);
    $alternative = JobCategory::where('slug', '!=', 'automotive-technician')->firstOrFail();
    $wrong = JobListing::factory()->published()->create(['title' => 'Unrelated position', 'job_category_id' => $alternative->id]);
    $hybrid = $this->partner->create(['title' => 'Hybrid position', 'workplace' => 'hybrid']);
    $same = $this->partner->create(['title' => 'Same area', 'zip_code' => '92555']);
    $data = ['location' => '92555', 'categories' => ['automotive-technician'], 'workplace' => 'onsite'];
    $this->actingAs($this->candidate)->put($this->prefs, $data + ['radius' => '25'])->assertRedirect($this->index);
    $this->candidate->refresh();
    $this->get($this->index)->assertOk()->assertSee($near->title)->assertSee($same->title)
        ->assertSee('Matches your preferences')->assertDontSee($hybrid->title)->assertDontSee($wrong->title);
    $this->get($this->prefs)->assertOk()->assertSee('92555');
    $this->put($this->prefs, $data + ['radius' => '0'])->assertRedirect();
    $this->candidate->refresh();
    $this->get($this->index)->assertDontSee($near->title)->assertSee($same->title);
    $this->put($this->prefs, ['location' => 'CO'])->assertRedirect();
    $this->candidate->refresh();
    $this->get($this->index)->assertSee('No new matches right now')->assertDontSee($near->title);
    $this->put($this->prefs, ['categories' => ['bogus'], 'radius' => '300', 'workplace' => 'no'])->assertSessionHasErrors(['categories.0', 'radius', 'workplace']);
    $this->put($this->prefs, [])->assertRedirect();
    $this->candidate->refresh();
    $this->get($this->index)->assertSee('Latest openings')->assertSee($wrong->title)->assertSee($hybrid->title);
});

test('remote roles respect the candidate state and disclose eligibility', function () {
    $remote = ['workplace' => 'remote', 'zip_code' => null, 'state_code' => null, 'city' => null];
    JobListing::factory()->published()->create($remote + ['title' => 'National support', 'eligible_states' => null]);
    $this->partner->create($remote + ['title' => 'West coast advisor', 'eligible_states' => ['CA']]);
    $this->partner->create($remote + ['title' => 'Mountain sales', 'eligible_states' => ['CO']]);
    $this->actingAs($this->candidate)->put($this->prefs, ['location' => 'California', 'workplace' => 'remote'])->assertRedirect();
    $this->candidate->refresh();
    $this->get($this->index)->assertOk()->assertSee('National support')->assertSee('Remote · US')
        ->assertSee('West coast advisor')->assertSee('Remote · CA')->assertDontSee('Mountain sales');
});

test('dismissals are reversible, source specific, idempotent and isolated to the signed-in candidate', function () {
    $direct = JobListing::factory()->published()->create(['title' => 'First role']);
    $partner = $this->partner->create(['title' => 'Second role']);
    $other = User::factory()->create()->assignRole('candidate');
    $url = route('candidate.recommendations.dismiss', ['direct', $direct->id]);
    $this->actingAs($this->candidate)->from($this->index)->put($url, ['user_id' => $other->id])->assertRedirect($this->index);
    $this->put($url)->assertRedirect();
    $this->assertDatabaseCount('dismissed_jobs', 1);
    $this->get($this->index)->assertOk()->assertSee('Undo')->assertDontSee($direct->title)->assertSee($partner->title);
    $this->actingAs($other)->delete($url)->assertRedirect();
    $this->get($this->index)->assertSee($direct->title);
    $this->actingAs($this->candidate)->get(route('dashboard'))->assertDontSee($direct->title);
    $this->delete($url)->assertRedirect();
    $this->get($this->index)->assertSee($direct->title);
    $this->put(route('candidate.recommendations.dismiss', ['partner', $partner->id]))->assertRedirect();
    $this->get($this->index)->assertDontSee($partner->title);
    $this->get($this->prefs)->assertSee('Restore hidden jobs (1)');
    $this->delete(route('candidate.recommendations.restore'))->assertRedirect();
    $this->assertDatabaseCount('dismissed_jobs', 0);
    $this->put(route('candidate.recommendations.dismiss', ['direct', JobListing::factory()->create()->id]))->assertNotFound();
});

test('only opted-in submissions influence results and search history is private, bounded and removable', function () {
    $match = JobListing::factory()->published()->create(['title' => 'Transmission expert']);
    $miss = JobListing::factory()->published()->create(['title' => 'Detail team lead']);
    $this->actingAs($this->candidate);
    Livewire::test(JobBoard::class)->set('keywords', 'prior')->call('search');
    expect($this->candidate->fresh()->recommendation_searches)->toBeNull();
    $this->put($this->prefs, ['use_history' => 1])->assertRedirect();
    $this->candidate->refresh();
    $search = route('candidate.recommendations.search');
    $this->get(route('dashboard'))->assertSee($search);
    $this->get(route('jobs.index', ['q' => 'passive']))->assertOk();
    expect($this->candidate->fresh()->recommendation_searches)->toBeNull();
    foreach (['earliest', 'tires', 'detail', 'tires'] as $term) {
        $this->post($search, ['q' => $term])->assertRedirect(route('jobs.index', ['q' => $term]));
    }
    Livewire::test(JobBoard::class, ['allJobs' => true, 'categorySlug' => 'automotive-technician'])
        ->set('keywords', 'Transmission')->set('location', '92555')->call('search');
    $user = $this->candidate->fresh();
    expect(array_column($user->recommendation_searches, 'q'))->toBe(['Transmission', 'tires', 'detail']);
    expect($user->toArray())->not->toHaveKeys(['recommendation_preferences', 'recommendation_searches']);
    expect(DB::table('users')->where('id', $user->id)->value('recommendation_searches'))->not->toContain('Transmission');
    $this->actingAs($user)->get($this->prefs)->assertOk()->assertSee('Transmission')->assertDontSee('earliest');
    $this->get($this->index)->assertOk()->assertSee('Matches a recent search')->assertSee($match->title);
    $this->delete(route('candidate.recommendations.clear-history'))->assertRedirect();
    expect($user->fresh()->recommendation_searches)->toBeNull();
    $this->post($search, ['q' => 'Transmission'])->assertRedirect();
    $this->actingAs($user->fresh())->get($this->index)->assertSee($match->title)->assertDontSee($miss->title);
    $this->put($this->prefs, [])->assertRedirect();
    $this->actingAs($user->fresh())->get(route('dashboard'))->assertDontSee($search);
    $this->post($search, ['q' => 'private'])->assertRedirect();
    expect($user->fresh()->recommendation_searches)->toBeNull();
});

test('only active candidate alerts contribute and salary and location filters are respected', function () {
    $match = $this->partner->create(['title' => 'Fleet mechanic', 'pay_basis' => 'hourly', 'pay_min_cents' => 3500]);
    $miss = JobListing::factory()->published()->create(['title' => 'Fleet helper']);
    $this->candidate->jobAlerts()->create(['name' => 'Personal alert name', 'frequency' => 'daily', 'is_enabled' => true,
        'filters' => ['q' => 'Fleet', 'pay' => 'hourly-30', 'location' => '92557', 'radius' => '25']]);
    $this->candidate->jobAlerts()->create(['name' => 'Paused', 'frequency' => 'daily', 'is_enabled' => false, 'filters' => ['q' => 'helper']]);
    $this->actingAs($this->candidate)->get($this->index)->assertOk()->assertSee('Matches a job alert')
        ->assertSee($match->title)->assertDontSee($miss->title)->assertDontSee('Personal alert name');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->index)
        ->assertSee('Latest openings')->assertSee($miss->title)->assertDontSee('Matches a job alert');
});

test('recommendation pages and writes require a verified candidate', function () {
    $this->get($this->index)->assertRedirect();
    foreach (['employer', 'admin'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get($this->index)->assertForbidden();
        $this->get($this->prefs)->assertForbidden();
        $this->put($this->prefs, ['use_history' => 1])->assertForbidden();
        $this->post(route('candidate.recommendations.search'), ['q' => 'car'])->assertForbidden();
        $this->put(route('candidate.recommendations.dismiss', ['partner', 1]))->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->get($this->index)->assertRedirect();
});
