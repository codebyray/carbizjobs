<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PortfolioProject;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2027-03-15 12:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'display_name' => 'Alex Portfolio',
        'handle' => 'alex-portfolio', 'visibility' => 'public', 'discoverable' => true]);
    $this->project = PortfolioProject::forceCreate(['user_id' => $this->candidate->id, 'title' => 'Precision body repair',
        'details' => ['description' => 'Private repair notes', 'result' => null, 'skills' => [], 'tools' => [], 'completed' => null],
        'visibility' => 'profile', 'before_photo' => (string) Str::uuid()]);
    $this->events = DB::table('portfolio_activity_days');
    $this->activity = function (string $url) {
        $response = $this->get($url)->assertOk()->assertSee('data-portfolio-activity=', false);
        preg_match('/data-portfolio-activity="([^"]+)"/', $response->getContent(), $match);

        return parse_url($url, PHP_URL_SCHEME).'://'.parse_url($url, PHP_URL_HOST).html_entity_decode($match[1]);
    };
    $this->insights = route('candidate.portfolio.analytics');
    $this->platform = route('admin.analytics.portfolios');
});

test('daily project views deduplicate revisits and photo opens while preserving first attribution', function () {
    $this->actingAs($this->owner);
    $url = ($this->activity)($this->profile->url());
    expect($this->events->count())->toBe(0);
    $this->postJson($url)->assertNoContent();
    $this->postJson($url, ['photo' => true])->assertNoContent();
    $this->postJson($url)->assertNoContent();
    $this->putJson(route('candidates.save', $this->profile->handle))->assertOk();
    $saved = $this->owner->savedCandidates()->sole();
    $record = route('employer.shortlists.record', $saved);
    $this->postJson(($this->activity)($record))->assertNoContent();
    $first = $this->events->sole();
    expect($first->source)->toBe('profile')->and((bool) $first->employer)->toBeTrue()->and((bool) $first->photo)->toBeTrue();
    $this->travel(1)->day();
    $next = ($this->activity)($record);
    $this->postJson($next)->assertNoContent();
    $second = (clone $this->events)->where('source', 'record')->sole();
    expect($second->viewer_key)->not->toBe($first->viewer_key)->and((bool) $second->photo)->toBeFalse();
    $saved->delete();
    $this->postJson($next, ['photo' => true])->assertNoContent();
    expect((clone $this->events)->where('source', 'record')->value('photo'))->toBe(0);
});

test('signatures, current visibility and request exclusions prevent false views', function () {
    $url = ($this->activity)($this->profile->url());
    $this->postJson($url.'&source=application')->assertForbidden();
    foreach ([['DNT' => '1'], ['Sec-GPC' => '1'], ['User-Agent' => 'Googlebot'], ['Purpose' => 'prefetch']] as $headers) {
        $this->postJson($url, [], $headers)->assertNoContent();
    }
    $this->project->forceFill(['visibility' => 'employers'])->save();
    $this->postJson($url)->assertNoContent();
    $this->project->forceFill(['visibility' => 'profile'])->save();
    $this->profile->forceFill(['visibility' => 'private'])->save();
    $this->postJson($url)->assertNoContent();
    $this->profile->forceFill(['visibility' => 'public'])->save();
    $this->actingAs($this->admin)->postJson($url)->assertNoContent();
    $this->actingAs($this->candidate)->postJson($url)->assertNoContent();
    $this->get($this->profile->url())->assertOk()->assertDontSee('data-portfolio-activity=', false);
    $this->get(route('candidate.profile.preview'))->assertOk()->assertDontSee('data-portfolio-activity=', false);
    $this->project->increment('revision');
    $this->actingAs($this->owner)->postJson($url)->assertNoContent();
    $this->travel(2)->hours();
    $this->postJson($url)->assertForbidden();
    expect($this->events->count())->toBe(0);
});

test('a recruiting view requires a still linked sample and current application access', function () {
    $job = JobListing::factory()->published()->remote()->for($this->company)->create(['link_type' => LinkType::OnSite]);
    $entry = ApplicationSubmission::forceCreate([
        'job_listing_id' => $job->id, 'owner_id' => $this->owner->id, 'user_id' => $this->candidate->id,
        'job_title' => $job->title, 'company_name' => $this->company->name,
        'applicant' => ['name' => 'Alex', 'email' => $this->candidate->email, 'experience' => 'Service', 'responses' => []],
    ]);
    $entry->portfolioProjects()->attach($this->project);
    $this->actingAs($this->owner);
    $url = ($this->activity)(route('employer.applicants.record', $entry));
    $other = User::factory()->create()->assignRole('employer');
    Employer::factory()->active()->for($other)->create();
    $this->actingAs($other)->postJson($url)->assertNoContent();
    expect($this->events->count())->toBe(0);
    $this->actingAs($this->owner)->postJson($url)->assertNoContent();
    $this->actingAs($this->candidate)->get($this->insights)->assertOk()
        ->assertViewHas('applications', 1)->assertViewHas('sources', fn ($s) => $s['application'] === 1);
    $entry->portfolioProjects()->detach();
    $this->actingAs($this->owner)->postJson($url, ['photo' => true])->assertNoContent();
    expect((bool) $this->events->sole()->photo)->toBeFalse();
});

test('only owners see their projects and authorized administrators see aggregate measures', function () {
    $this->get($this->insights)->assertRedirect(route('login'));
    $this->postJson(($this->activity)($this->profile->url()))->assertNoContent();
    $this->actingAs($this->owner)->get($this->insights)->assertForbidden();
    $this->get($this->platform)->assertForbidden();
    $this->postJson(($this->activity)($this->profile->url()), ['photo' => true])->assertNoContent();
    $this->actingAs($this->candidate)->get($this->insights)->assertOk()->assertViewHas('days', 30)
        ->assertSee('Precision body repair')->assertDontSee('Private repair notes')
        ->assertDontSee($this->owner->email)->assertDontSee($this->company->name)
        ->assertViewHas('series', fn ($s) => $s['views']['total'] === 2 && $s['employers']['total'] === 1 && $s['photos']['total'] === 1);
    $this->getJson($this->insights.'?days=365')->assertJsonValidationErrors('days');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->insights.'?user='.$this->candidate->id)
        ->assertOk()->assertSee('Start with a project')->assertDontSee('Precision body repair')
        ->assertViewHas('series', fn ($s) => $s['views']['total'] === 0);
    $this->actingAs($this->admin)->get($this->platform.'?days=90')->assertOk()
        ->assertViewHas('dates', fn ($dates) => count($dates) === 180)->assertViewHas('viewed', 1)
        ->assertViewHas('shared', fn ($shared) => $shared->creators === 1 && $shared->projects === 1)
        ->assertDontSee('Precision body repair')->assertDontSee('Private repair notes')
        ->assertDontSee('alex-portfolio')->assertDontSee($this->owner->email)->assertDontSee($this->candidate->email);
    $this->admin->roles()->first()->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->platform)->assertForbidden();
});

test('UTC comparisons include the exact window, prune after 180 days and cascade on deletion', function () {
    foreach ([0, 6, 7, 13, 14, 179, 180] as $days) {
        $this->events->insert(['portfolio_project_id' => $this->project->id, 'active_on' => today('UTC')->subDays($days)->toDateString(),
            'source' => 'profile', 'viewer_key' => Str::random(64), 'employer' => true, 'photo' => false]);
    }
    $this->actingAs($this->candidate)->get($this->insights.'?days=7')->assertOk()
        ->assertViewHas('series', fn ($s) => $s['views']['total'] === 2 && $s['views']['previous'] === 2)
        ->assertViewHas('stats', fn ($stats) => $stats->get($this->project->id)->views === 2);
    collect(Schedule::events())->firstWhere('description', 'listing-events:prune')->run(app());
    expect($this->events->count())->toBe(6);
    $this->project->delete();
    expect($this->events->count())->toBe(0);
});
