<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\GeneralApplication;
use App\Models\Interview;
use App\Models\JobCampaign;
use App\Models\JobListing;
use App\Models\JobOffer;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Summit Motors', 'job_widget_id' => (string) Str::uuid(),
    ]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'title' => 'Service Advisor', 'link_type' => LinkType::OnSite, 'apply_url' => null,
    ]);
    $this->url = route('employer.analytics.distribution');
    $this->apply = function () {
        $apply = route('candidate.submissions.create', $this->job);
        $this->actingAs($this->candidate)->get($apply)->assertOk();
        $this->post($apply, ['consent' => 1, 'experience' => 'Private work history',
            'version' => $this->job->applicationVersion($this->candidate), 'published_at' => $this->job->published_at->timestamp])
            ->assertSessionHasNoErrors();

        return ApplicationSubmission::sole();
    };
});

test('career visits are daily and widget loads remain anonymous without preview or crawler traffic', function () {
    $url = $this->company->publicUrl();
    $widget = route('jobs.widget', $this->company->job_widget_id);
    $this->actingAs($this->owner)->get(route('employer.companies.preview', $this->company))->assertOk();
    $this->get(route('employer.companies.widget.preview', $this->company))->assertOk();
    $this->get($url)->assertOk();
    auth()->logout();
    $this->get($url, ['Purpose' => 'prefetch'])->assertOk();
    $this->get($widget, ['User-Agent' => 'facebookexternalhit/1.1'])->assertOk();
    $this->get(route('jobs.widget', Str::uuid()))->assertOk();
    $this->assertDatabaseCount('distribution_days', 0);
    foreach (['list', 'cards', 'cards'] as $layout) {
        $response = $this->get($widget.'?layout='.$layout)->assertOk()->assertSee('?via=widget');
        expect($response->headers->getCookies())->toBeEmpty();
    }
    $this->get($url.'?via=widget')->assertOk();
    $this->get($url)->assertOk();
    $this->travel(1)->day();
    $this->get($url, ['Referer' => 'https://example.com/private-path?user=secret'])->assertOk();
    $data = $this->actingAs($this->owner)->get($this->url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertDontSee('private-path')->assertSee('Widget loads')->viewData('report');
    expect($data['audience']['entries'])->toMatchArray(['widget' => 1, 'direct' => 0, 'external' => 1])
        ->and(array_sum(array_column($data['audience']['series'], 'visits')))->toBe(2)
        ->and(array_column($data['audience']['series'], 'loads')[28])->toBe(3)
        ->and($data['audience']['layouts'])->toBe(['list' => 1, 'cards' => 2])
        ->and(DB::table('distribution_days')->get()->toJson())->not->toContain('example.com');
});

test('the latest tagged visit is preserved through login and submissions have an exact source', function (string $source) {
    $this->get($this->job->publicUrl('search'))->assertOk();
    $this->get($this->job->publicUrl($source))->assertOk();
    $entry = ($this->apply)();
    $this->assertDatabaseHas('application_origins', ['application_submission_id' => $entry->id, 'source' => $source]);
    $report = $this->actingAs($this->owner)->get($this->url)->assertOk()->assertDontSee('Private work history')->viewData('report');
    expect($report['sources'][$source])->toMatchArray(['applications' => 1, 'starts' => 1])
        ->and($report['sources']['search']['views'])->toBe(1);
    DB::table('application_origins')->delete();
    $older = $this->get($this->url)->assertSee('Unattributed')->viewData('report');
    expect($older['sources']['unknown']['applications'])->toBe(1)->and($older['sources'][$source]['applications'])->toBe(0);
})->with(['company', 'shared', 'widget']);

test('campaign comparisons connect exact Quick Apply interviews and hires without duplicating rounds or exposing private records', function () {
    $this->actingAs($this->owner)->post(route('employer.campaigns.store'), ['listing' => $this->job->id, 'name' => 'Hiring fair'])->assertRedirect();
    $kit = JobCampaign::sole();
    auth()->logout();
    $target = $this->get($kit->url('flyer'))->assertRedirect()->headers->get('Location');
    $this->get($target)->assertOk();
    $entry = ($this->apply)();
    $this->travel(3)->days();
    foreach ([1, 2] as $number) {
        Interview::forceCreate(['application_submission_id' => $entry->id, 'job_listing_id' => $this->job->id,
            'round_number' => $number, 'timezone' => 'America/Denver', 'duration' => 30, 'format' => 'phone',
            'location' => 'Private number', 'slots' => [], 'status' => 'confirmed', 'attendance' => 'completed',
            'starts_at' => now()->subHours(2), 'active_until' => now()->subHour()]);
    }
    JobOffer::forceCreate([
        'owner_id' => $this->owner->id, 'candidate_id' => $this->candidate->id, 'employer_id' => $this->company->id,
        'job_listing_id' => $this->job->id, 'application_submission_id' => $entry->id, 'terms' => ['private terms'],
        'expires_at' => now()->addDay(), 'status' => 'accepted', 'hired_at' => now(), 'hiring_started_at' => $entry->created_at,
    ]);
    $kit->forceFill(['active' => false])->save();
    $report = $this->actingAs($this->owner)->get($this->url.'?listing='.$this->job->id)->assertOk()
        ->assertSee('Hiring fair')->assertSee('Flyer QR')->assertDontSee('Private number')->assertDontSee('private terms')
        ->assertDontSee($this->candidate->email)->viewData('report');
    expect($report['audience'])->toBeNull()
        ->and($report['campaigns'][$kit->id])->toMatchArray(['views' => 1, 'starts' => 1, 'applications' => 1, 'interviews' => 1, 'hires' => 1])
        ->and($report['channels']['flyer'])->toBe($report['totals'])
        ->and($report['sources']['campaign'])->toBe($report['totals']);
    $other = JobListing::factory()->published()->remote()->for($this->company)->create();
    $this->get($this->url.'?listing='.$other->id)->assertSee('No job activity')->assertDontSee('Hiring fair');
    $this->travel(5)->days();
    $this->get($this->url.'?days=7')->assertSee('No job activity');
    $entry->forceFill(['withdrawn_at' => now()])->save();
    expect($this->get($this->url)->viewData('report')['totals'])->toMatchArray(['applications' => 0, 'interviews' => 0, 'hires' => 0]);
});

test('analytics retention removes old traffic and attribution without removing the underlying application', function () {
    $this->get($this->company->publicUrl())->assertOk();
    $this->get($this->job->publicUrl('company'))->assertOk();
    $entry = ($this->apply)();
    $this->assertDatabaseCount('distribution_days', 1);
    $this->assertDatabaseCount('application_origins', 1);
    $this->travel(180)->days();
    collect(Schedule::events())->firstWhere('description', 'listing-events:prune')->run(app());
    $this->assertDatabaseCount('distribution_days', 0);
    $this->assertDatabaseCount('application_origins', 0);
    $this->assertModelExists($entry);
});

test('general intake and active community membership stay separate from Quick Apply', function () {
    $general = GeneralApplication::forceCreate(['employer_id' => $this->company->id, 'owner_id' => $this->owner->id,
        'user_id' => $this->candidate->id, 'company_name' => $this->company->name, 'department' => 'Parts',
        'consented_at' => now(), 'community_at' => now(), 'applicant' => ['name' => 'Private name']]);
    $report = $this->actingAs($this->owner)->get($this->url)->assertOk()->assertDontSee('Private name')->viewData('report');
    expect($report['audience'])->toMatchArray(['applications' => 1, 'members' => 1])->and($report['totals']['applications'])->toBe(0);
    $general->forceFill(['left_at' => now()])->save();
    expect($this->get($this->url)->viewData('report')['audience'])->toMatchArray(['applications' => 1, 'members' => 0]);
});

test('a company owner must have advanced analytics and cannot access another company through a hiring seat', function () {
    $other = User::factory()->create()->assignRole('employer');
    $this->company->hiringMembers()->forceCreate(['owner_id' => $this->owner->id, 'user_id' => $other->id,
        'role' => 'recruiter', 'accepted_at' => now(), 'expires_at' => now()->addDay()]);
    $this->actingAs($other)->get($this->url)->assertOk()->assertDontSee('Summit Motors');
    $this->get($this->url.'?company='.$this->company->id)->assertNotFound();
    $this->get($this->url.'?listing='.$this->job->id)->assertNotFound();
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    $second = Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner)->get($this->url.'?company='.$second->id.'&listing='.$this->job->id)->assertNotFound();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['enforce_plans' => true]])->save();
    $url = $this->url.'?company='.$this->company->id;
    $this->get($url)->assertOk()->assertSee('Compare plans')->assertViewHas('report', null)->assertDontSee('Career page visits');
    $this->company->planGrants()->forceCreate(['subscription_plan_id' => SubscriptionPlan::whereName('Pro')->sole()->id,
        'starts_at' => now(), 'ends_at' => now()->addDay()]);
    $this->get($url)->assertOk()->assertSee('Career page visits');
});
