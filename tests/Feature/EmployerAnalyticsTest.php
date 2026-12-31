<?php

use App\Livewire\JobBoard;
use App\Models\Employer;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\User;
use App\Services\CandidateDigest;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-20 17:15:00');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->company = Employer::factory()->for($this->owner)->active()->create();
    $this->remote = ['workplace' => 'remote', 'state_code' => null, 'zip_code' => null, 'city' => null];
    $this->job = JobListing::factory()->for($this->company)->published()->create($this->remote + ['title' => 'Fleet advisor']);
    $this->index = route('employer.analytics');
    $this->impressions = route('home').'/listing-impressions';
    $this->out = route('jobs.out', ['direct', $this->job->id]);
    $this->record = function (JobListing $job, string $event, string $visitor, $when, string $source = 'search') {
        DB::table('listing_events')->insert([
            'job_listing_id' => $job->id, 'event' => $event, 'visitor_id' => $visitor, 'source' => $source, 'created_at' => $when,
        ]);
    };
});

test('impressions are batched, visibility checked and deduplicated across sources per UTC day', function () {
    $other = JobListing::factory()->published()->create($this->remote);
    $draft = JobListing::factory()->create($this->remote);
    $ids = [$this->job->id, $other->id, $draft->id, 9999];
    $this->get(route('home'))->assertOk()->assertSee('data-impression="search:'.$this->job->id.'"', false);
    $this->assertDatabaseCount('listing_events', 0);
    $this->postJson($this->impressions, ['source' => 'search', 'ids' => $ids])->assertNoContent();
    $this->postJson($this->impressions, ['source' => 'company', 'ids' => $ids])->assertNoContent();
    $this->assertDatabaseCount('listing_events', 2);
    $this->assertDatabaseMissing('listing_events', ['job_listing_id' => $draft->id]);
    $this->assertDatabaseMissing('listing_events', ['source' => 'company']);
    $this->travelTo('2026-12-21 00:00:00');
    $this->postJson($this->impressions, ['source' => 'company', 'ids' => $ids])->assertNoContent();
    $this->assertDatabaseCount('listing_events', 4);
    $this->postJson($this->impressions, ['source' => 'legacy', 'ids' => range(1, 31)])->assertJsonValidationErrors(['source', 'ids']);
    $this->postJson($this->impressions, ['source' => 'recommendations', 'ids' => $ids])->assertForbidden();
    $this->assertDatabaseCount('listing_views', 0);
});

test('analytics ignore bot traffic, prefetches, owners, staff, and external partner activity', function () {
    $payload = ['source' => 'search', 'ids' => [$this->job->id]];
    foreach ([['User-Agent' => 'Googlebot'], ['Purpose' => 'prefetch']] as $headers) {
        $this->postJson($this->impressions, $payload, $headers)->assertNoContent();
        $this->get($this->job->publicUrl(), $headers)->assertOk();
        $this->get($this->out, $headers)->assertRedirect();
    }
    $this->head($this->out)->assertRedirect();
    foreach ([$this->owner, User::factory()->create()->assignRole('admin')] as $user) {
        $this->actingAs($user)->postJson($this->impressions, $payload)->assertNoContent();
        $this->get($this->job->publicUrl())->assertOk();
        $this->get($this->out)->assertRedirect();
    }
    $this->assertDatabaseCount('job_clicks', 0);
    $external = ExternalJob::factory()->for(JobSource::factory()->create(['is_enabled' => true]), 'source')->create($this->remote);
    $this->actingAs($this->candidate)->get($external->publicUrl())->assertOk();
    $this->put(route('candidate.bookmark', ['partner', $external->id]))->assertRedirect();
    $this->get(route('jobs.out', ['partner', $external->id]))->assertRedirect($external->apply_url);
    $this->assertDatabaseCount('job_clicks', 1);
    $this->assertDatabaseCount('listing_events', 0);
});

test('a modal and full page share one daily view, while repeat outbound clicks remain distinct', function () {
    $this->actingAs($this->candidate);
    Livewire::test(JobBoard::class)->call('recordView', $this->job->id)->assertOk();
    $this->get($this->job->publicUrl('company'))->assertOk()->assertSee($this->out.'?via=company');
    $this->get($this->out.'?via=company')->assertRedirect($this->job->apply_url);
    $this->get($this->out.'?via=company')->assertRedirect();
    $this->assertDatabaseCount('listing_events', 3);
    $this->assertDatabaseHas('listing_events', ['source' => 'search', 'event' => 'view']);
    $this->assertDatabaseHas('listing_events', ['source' => 'company', 'event' => 'click']);
    $this->travel(1)->day();
    $this->get(CandidateDigest::describe($this->job)['url'])->assertOk()->assertSee($this->out.'?via=alerts');
    $this->assertDatabaseHas('listing_events', ['source' => 'alerts', 'event' => 'view']);
    $this->assertDatabaseCount('listing_views', 1);
    $this->assertDatabaseCount('listing_events', 4);
    $this->actingAs($this->owner)->get($this->index)->assertOk()->assertSee('100%')
        ->assertViewHas('totals', fn ($totals) => $totals->viewers === 1 && $totals->clicks === 2);
});

test('saving records only successful additions and preserves historical activity on removal', function () {
    $url = route('candidate.bookmark', ['direct', $this->job->id]);
    $this->actingAs($this->candidate)->get(route('candidate.recommendations.index'))
        ->assertSee($this->job->publicUrl('recommendations'));
    $this->postJson('https://app.carbizjobs.test/listing-impressions', ['source' => 'recommendations', 'ids' => [$this->job->id]])->assertNoContent();
    $this->put($url, ['via' => 'recommendations'])->assertRedirect();
    $this->put($url, ['via' => 'recommendations'])->assertRedirect();
    $this->delete($url)->assertRedirect();
    $this->assertDatabaseCount('saved_jobs', 0);
    $this->assertDatabaseCount('listing_events', 2);
    $this->assertDatabaseHas('listing_events', ['event' => 'save', 'source' => 'recommendations', 'visitor_id' => null]);
    Livewire::test(JobBoard::class)->call('setSaved', 'direct', $this->job->id, true);
    $this->assertDatabaseHas('listing_events', ['event' => 'save', 'source' => 'search']);
    $this->actingAs($this->owner)->get($this->index)->assertViewHas('totals', fn ($stats) => $stats->saves === 2);
});

test('unknown attribution is discarded and public board links stay canonical', function () {
    $this->get($this->job->publicUrl(), ['Referer' => route('jobs.index', ['q' => 'private-search'])])
        ->assertOk()->assertSee($this->out.'?via=search');
    $this->get($this->job->publicUrl(), ['Referer' => route('jobs.category', 'automotive-technician')])
        ->assertOk()->assertSee($this->out.'?via=search');
    $this->get($this->job->publicUrl(), ['Referer' => route('jobs.place', ['california', 'moreno-valley'])])
        ->assertOk()->assertSee($this->out.'?via=search');
    $this->get($this->out.'?via=private-search')->assertRedirect();
    $this->assertDatabaseHas('listing_events', ['event' => 'click', 'source' => 'direct']);
    $this->assertDatabaseHas('listing_events', ['event' => 'view', 'source' => 'search']);
    $this->assertDatabaseMissing('listing_events', ['source' => 'private-search']);
});

test('reports scope sessions, comparisons, followers and drill-downs to the employer and company', function () {
    $other = Employer::factory()->for($this->owner)->active()->create();
    $second = JobListing::factory()->published()->for($other)->create($this->remote + ['title' => 'Other hiring team']);
    $stranger = JobListing::factory()->published()->create($this->remote + ['title' => 'Not my listing']);
    $this->actingAs($this->candidate)->put(route('candidate.following.store', $this->company->id))->assertRedirect();
    $one = (string) Str::uuid();
    $two = (string) Str::uuid();
    ($this->record)($this->job, 'view', $one, now()->subDay());
    ($this->record)($this->job, 'view', $one, now());
    ($this->record)($this->job, 'view', $two, now());
    ($this->record)($this->job, 'click', $two, now()->subMinute());
    ($this->record)($second, 'view', $one, now()->subHour(), 'company');
    ($this->record)($second, 'click', $one, now());
    ($this->record)($second, 'click', $two, now());
    ($this->record)($stranger, 'view', (string) Str::uuid(), now(), 'alerts');

    $this->actingAs($this->owner)->get($this->index)->assertOk()->assertSee('50%')
        ->assertSee($second->title)->assertDontSee($stranger->title)->assertDontSee('Email alerts')
        ->assertDontSee($one)->assertDontSee($this->candidate->email)->assertViewHas('followers', 1)
        ->assertViewHas('totals', fn ($row) => $row->viewers === 2 && $row->converted === 1 && $row->clicks === 3)
        ->assertViewHas('comparison', fn ($jobs) => $jobs->total() === 2 && $jobs->first()->id === $this->job->id && $jobs->first()->converted === 0);
    $this->get($this->index.'?company='.$other->id)->assertOk()->assertViewHas('followers', 0)
        ->assertDontSee($this->job->title)->assertSee($second->title)->assertSee('100%');
    $this->get($this->index.'?listing='.$this->job->id)->assertOk()->assertSee('Manage listing')
        ->assertDontSee($second->title)->assertViewHas('totals', fn ($row) => $row->clicks === 1 && $row->converted === 0);
    $this->get($this->index.'?company='.$other->id.'&listing='.$this->job->id)->assertNotFound();
    $this->get($this->index.'?listing='.$stranger->id)->assertNotFound();
    $this->get($this->index.'?company='.$stranger->employer_id)->assertNotFound();
});

test('reports use complete UTC date boundaries and compare the prior range without overlap', function (int $days) {
    $start = now()->startOfDay()->subDays($days - 1);
    $id = (string) Str::uuid();
    foreach ([$start->copy()->subDays($days)->subSecond(), $start->copy()->subDays($days), $start->copy()->subSecond(), $start, now(), now()->addDay()] as $date) {
        ($this->record)($this->job, 'click', $id, $date);
    }
    ($this->record)($this->job, 'view', $id, $start->copy()->subSecond());
    $this->actingAs($this->owner)->get($this->index.'?days='.$days)->assertOk()
        ->assertViewHas('series', fn ($rows) => count($rows) === $days && $rows[0]['clicks'] === 1 && $rows[$days - 1]['clicks'] === 1)
        ->assertViewHas('totals', fn ($row) => $row->clicks === 2 && $row->viewers === 0 && $row->converted === 0)
        ->assertViewHas('previous', fn ($row) => $row->clicks === 2 && $row->viewers === 1);
})->with([7, 30, 90]);

test('analytics require verified employers with listing permission and handle empty accounts', function () {
    $this->get($this->index)->assertRedirect(route('login'));
    $this->actingAs($this->candidate)->get($this->index)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get($this->index)->assertForbidden();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('employer'))->get($this->index)->assertRedirect();
    $employer = User::factory()->create()->assignRole('employer');
    $this->actingAs($employer)->get($this->index)->assertOk()->assertSee('No published listings yet')->assertSee('No unique viewers');
    $this->getJson($this->index.'?days=365')->assertJsonValidationErrors('days');
    $employer->roles()->first()->revokePermissionTo('jobs.own.view');
    $this->actingAs($employer->fresh())->get($this->index)->assertForbidden();
});
