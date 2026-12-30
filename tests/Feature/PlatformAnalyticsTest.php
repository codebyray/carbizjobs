<?php

use App\Enums\EmployerStatus;
use App\Livewire\JobBoard;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-21 16:30:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->url = route('admin.analytics');
    $this->remote = ['workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null];
    $this->company = Employer::factory()->active()->create();
    $this->source = JobSource::factory()->create(['is_enabled' => true]);
    $this->direct = fn (array $fields = []) => JobListing::factory()->published()->for($this->company)->create($fields + $this->remote);
    $this->import = fn (array $fields = []) => ExternalJob::factory()->for($this->source, 'source')->create($fields + $this->remote);
    $this->record = function ($job, string $event, $when, ?string $visitor = null) {
        $direct = $job instanceof JobListing;
        DB::table($direct ? 'listing_events' : 'external_job_events')->insert([
            ($direct ? 'job_listing_id' : 'external_job_id') => $job->id,
            'event' => $event, 'visitor_id' => $visitor ?? (string) Str::uuid(), 'created_at' => $when, 'source' => 'search',
        ]);
    };
});

test('only verified administrators with report access can open platform analytics', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    foreach (['candidate', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get($this->url)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($this->url)->assertRedirect();
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk()->assertSee('Review queue')->assertSee($this->url);
    $this->get($this->url)->assertOk()->assertSee('Platform analytics')->assertSee('Live job board')
        ->assertViewHas('days', 30)->assertViewHas('activity', fn ($data) => $data['view']['total'] === 0);
    $this->getJson($this->url.'?days=365')->assertJsonValidationErrors('days');
    $this->admin->roles()->first()->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
    $this->get(route('admin.dashboard'))->assertOk()->assertDontSee($this->url);
});

test('the live board applies source priority, visibility and duplicate checks and excludes local demos', function () {
    $job = ($this->direct)();
    ($this->direct)(['expires_at' => now()->subSecond(), 'published_at' => now()->subDays(31)]);
    $sample = ($this->direct)(['apply_url' => 'https://carbizjobs.invalid/123']);
    ($this->import)(['deduplication_key' => $job->deduplication_key]);
    ($this->import)(['deduplication_key' => 'open']);
    ($this->import)(['deduplication_key' => 'open']);
    ($this->import)(['hidden_at' => now()]);
    ($this->import)(['withdrawn_at' => now()]);
    ($this->import)(['apply_url' => 'https://carbizjobs.invalid/456']);
    Employer::factory()->create();
    Employer::factory()->active()->for(User::factory()->create(['email' => 'preview@carbizjobs.invalid']))->create();
    ($this->record)($sample, 'view', now());
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk();
    expect($response->viewData('inventory'))->toBe(['companies' => 1, 'direct' => 1, 'imported' => 1])
        ->and($response->viewData('activity')['view']['total'])->toBe(0);
    $this->source->forceFill(['is_enabled' => false])->save();
    $this->company->forceFill(['status' => EmployerStatus::Suspended])->save();
    $this->get($this->url.'?days=7')->assertViewHas('inventory', ['companies' => 0, 'direct' => 0, 'imported' => 0]);
});

test('UTC periods count current and prior activity separately and zero-fill days without exposing identities', function (int $days) {
    $direct = ($this->direct)(['title' => 'Confidential opportunity']);
    $partner = ($this->import)();
    $start = now()->startOfDay()->subDays($days - 1);
    $prior = $start->subDays($days);
    $visitor = (string) Str::uuid();
    foreach ([$prior->subSecond(), $prior, $start->subSecond(), $start, now(), now()->addDay()] as $at) {
        ($this->record)($direct, 'view', $at, $visitor);
    }
    ($this->record)($partner, 'view', $start, $visitor);
    ($this->record)($partner, 'click', now());
    ($this->record)($direct, 'impression', $start);
    ($this->record)($partner, 'save', now());
    $response = $this->actingAs($this->admin)->get($this->url.'?days='.$days)->assertOk()
        ->assertDontSee($visitor)->assertDontSee($direct->title)->assertDontSee($this->company->user->email);
    $activity = $response->viewData('activity');
    expect($activity['view']['points'])->toHaveCount($days)
        ->and($activity['view']['points'][0])->toBe([1, 1])
        ->and($activity['view']['points'][1])->toBe([0, 0])
        ->and($activity['view']['points'][$days - 1])->toBe([1, 0])
        ->and($activity['view']['total'])->toBe(3)->and($activity['view']['previous'])->toBe(2)
        ->and($activity['impression']['direct'])->toBe(1)->and($activity['click']['imported'])->toBe(1)
        ->and($activity['save']['total'])->toBe(1);
})->with([7, 30, 90]);

test('registration trends exclude staff and demos and publications count approved renewals once', function () {
    User::factory()->create(['created_at' => now()->subDays(6)])->assignRole('candidate');
    User::factory()->create(['created_at' => now()->subDays(13)])->assignRole('candidate');
    User::factory()->create()->assignRole(['admin', 'candidate']);
    User::factory()->create()->assignRole('employer');
    User::factory()->create(['email' => 'candidate@carbizjobs.invalid'])->assignRole('candidate');
    $job = ($this->direct)();
    foreach ([now()->subDays(7), now()] as $date) {
        DB::table('moderation_reviews')->insert([
            'job_listing_id' => $job->id, 'employer_id' => $this->company->id, 'previous_status' => 'pending',
            'status' => 'published', 'created_at' => $date,
        ]);
    }
    ($this->direct)();
    ($this->import)(['published_at' => now()->subDays(15)]);
    ($this->import)(['created_at' => now()->subDays(9)]);
    $growth = $this->actingAs($this->admin)->get($this->url.'?days=7')->assertOk()->viewData('growth');
    expect($growth['candidates']['points'][0])->toBe([1, 1])
        ->and($growth['candidates']['total'])->toBe(1)->and($growth['employers']['total'])->toBe(1)
        ->and($growth['published']['total'])->toBe(2)->and($growth['published']['previous'])->toBe(1)
        ->and($growth['imports']['total'])->toBe(1)->and($growth['imports']['previous'])->toBe(1);
});

test('partner impressions, modal and page views, clicks and saves remain separate from direct events', function () {
    $direct = ($this->direct)();
    // Force an ID collision even when MySQL's two sequences have advanced independently.
    $partner = ($this->import)(['id' => $direct->id]);
    expect($partner->id)->toBe($direct->id);
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $this->get(route('home'))->assertOk()->assertSee('data-impression="search:'.$partner->id.':partner"', false);
    $payload = ['kind' => 'partner', 'source' => 'search', 'ids' => [$partner->id]];
    $url = route('home').'/listing-impressions';
    $this->postJson($url, $payload)->assertNoContent();
    $this->postJson($url, $payload)->assertNoContent();
    $this->postJson($url, ['kind' => 'unknown'] + $payload)->assertJsonValidationErrors('kind');
    $this->postJson($url, ['source' => 'company'] + $payload)->assertStatus(422);
    Livewire::test(JobBoard::class)->call('recordView', $partner->id, 'partner')->assertOk();
    $this->assertDatabaseHas('external_job_events', ['event' => 'view']);
    $this->get($partner->publicUrl())->assertOk();
    $this->put(route('candidate.bookmark', ['partner', $partner->id]))->assertRedirect();
    $this->put(route('candidate.bookmark', ['partner', $partner->id]))->assertRedirect();
    $out = route('jobs.out', ['partner', $partner->id]);
    $this->get($out)->assertRedirect($partner->apply_url);
    $this->get($out)->assertRedirect($partner->apply_url);
    $this->assertDatabaseCount('external_job_events', 5);
    $this->assertDatabaseCount('listing_events', 0);
    $this->assertDatabaseCount('listing_views', 0);
    $this->travel(1)->day();
    $this->get($partner->publicUrl())->assertOk();
    $this->assertDatabaseCount('external_job_events', 6);
    $partner->delete();
    $this->assertDatabaseCount('external_job_events', 0);
});

test('imported tracking ignores bots, administrators and unavailable listings', function () {
    $partner = ($this->import)();
    $url = route('home').'/listing-impressions';
    $payload = ['kind' => 'partner', 'source' => 'search', 'ids' => [$partner->id]];
    $this->postJson($url, $payload, ['User-Agent' => 'Googlebot'])->assertNoContent();
    $this->get($partner->publicUrl(), ['Purpose' => 'prefetch'])->assertOk();
    $this->actingAs($this->admin)->get($partner->publicUrl())->assertOk();
    $this->get(route('jobs.out', ['partner', $partner->id]))->assertRedirect();
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $partner->forceFill(['hidden_at' => now()])->save();
    $this->postJson($url, $payload)->assertNoContent();
    Livewire::test(JobBoard::class)->call('recordView', $partner->id, 'partner')->assertOk();
    $this->assertDatabaseCount('external_job_events', 0);
});

test('the daily prune keeps both complete comparison periods for direct and imported activity', function () {
    $this->travelTo('2026-12-21 03:40:00 UTC');
    $cutoff = now()->startOfDay()->subDays(179);
    foreach ([($this->direct)(), ($this->import)()] as $job) {
        ($this->record)($job, 'view', $cutoff->copy()->subSecond());
        ($this->record)($job, 'click', $cutoff);
    }

    $this->runScheduledCallbacks();

    foreach (['listing_events', 'external_job_events'] as $table) {
        $this->assertDatabaseCount($table, 1);
        $this->assertDatabaseHas($table, ['event' => 'click', 'created_at' => $cutoff]);
    }
});
