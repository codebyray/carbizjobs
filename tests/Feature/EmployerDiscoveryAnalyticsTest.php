<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Schedule;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Valley Garage', 'workplace_profile' => ['features' => ['ase_support', 'lifts'], 'climate' => 'both'],
    ]);
    $this->job = JobListing::factory()->published()->remote()->for($this->company)->create([
        'title' => 'Brake technician', 'link_type' => LinkType::OnSite, 'apply_url' => null,
    ]);
    $this->platform = route('admin.analytics.discovery', ['days' => 7]);
    $this->url = route('employer.analytics.discovery', ['days' => 7]);
    $this->directory = route('companies.index', ['features' => ['ase_support', 'lifts'], 'climate' => 'both']);
});

test('directory appearances and feature matches deduplicate by company and day and exclude automated requests and staff', function () {
    $this->get($this->directory, ['Purpose' => 'prefetch'])->assertOk();
    $this->get($this->directory, ['User-Agent' => 'Googlebot'])->assertOk();
    $this->actingAs($this->owner)->get($this->directory)->assertOk();
    $this->actingAs($this->admin)->get($this->directory)->assertOk();
    $this->assertDatabaseCount('employer_discovery_days', 0);
    $this->actingAs($this->candidate)->get(route('companies.index'))->assertOk();
    for ($i = 0; $i < 2; $i++) {
        $this->get($this->directory)->assertOk();
        $this->get($this->company->publicUrl().'?via=directory&workplace=1')->assertOk();
        $this->get($this->job->publicUrl('directory'))->assertOk();
    }
    $report = $this->actingAs($this->owner)->get($this->url)->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertSee('ASE exam reimbursement')->assertSee('100%')->viewData('report');
    expect($report['sources']['directory'])->toMatchArray(['shown' => 1, 'filtered' => 1, 'profile' => 1, 'workplace' => 1, 'engaged' => 1, 'views' => 1])
        ->and($report['features'])->toMatchArray(['ase_support' => 1, 'lifts' => 1, 'climate' => 1])
        ->and($report['series'][6]['shown'])->toBe(1);
    $this->travel(7)->days();
    $this->actingAs($this->candidate)->get($this->directory)->assertOk();
    $report = $this->actingAs($this->admin)->get($this->platform)->assertOk()->viewData('report');
    expect($report['previous'])->toMatchArray(['shown' => 1, 'engaged' => 1, 'views' => 1])
        ->and($report['totals'])->toMatchArray(['shown' => 1, 'engaged' => 0, 'views' => 0]);
    $this->travel(180)->days();
    collect(Schedule::events())->firstWhere('description', 'listing-events:prune')->run(app());
    $this->assertDatabaseCount('employer_discovery_days', 0);
});

test('only real comparisons count and owners cannot see other companies or comparison sets', function () {
    $other = Employer::factory()->active()->create(['name' => 'Other Garage', 'keep_careers_live' => true]);
    $compare = route('companies.compare');
    $this->withSession(['comparison.companies' => [$this->company->id]])->get($compare)->assertOk()->assertDontSee('via=employer_compare');
    $this->assertDatabaseCount('employer_discovery_days', 0);
    $this->withSession(['comparison.companies' => [$this->company->id, $other->id]])->get($compare)
        ->assertSee($this->job->publicUrl('employer_compare'));
    $this->get($compare)->assertOk();
    $this->get($this->job->publicUrl('employer_compare'))->assertOk();
    $report = $this->actingAs($this->owner)->get($this->url)->assertOk()->assertDontSee('Other Garage')->viewData('report');
    expect($report['sources']['employer_compare'])->toMatchArray(['shown' => 1, 'engaged' => 1, 'views' => 1, 'profile' => 0]);
    $this->get($this->url.'&company='.$other->id)->assertNotFound();
    $report = $this->actingAs($this->admin)->get($this->platform)->assertOk()->assertDontSee('Other Garage')->viewData('report');
    expect($report['sources']['employer_compare']['shown'])->toBe(2);
});

test('personalized matches stay separate from recent openings and link to eligible Quick Apply submissions', function () {
    $this->actingAs($this->candidate);
    $this->get(route('candidate.employers.index'))->assertSee($this->job->publicUrl('employer_recent'));
    $this->put(route('candidate.employers.preferences'), ['features' => ['lifts']])->assertSessionHasNoErrors();
    $this->get(route('candidate.employers.index'))->assertSee($this->job->publicUrl('employer_matches'));
    $this->postJson(route('home').'/listing-impressions', ['ids' => [$this->job->id], 'source' => 'employer_matches'])->assertNoContent();
    $this->get($this->job->publicUrl('employer_matches'))->assertOk();
    $apply = route('candidate.submissions.create', $this->job);
    $this->get($apply)->assertOk();
    $this->post($apply, ['consent' => 1, 'experience' => 'Confidential career history',
        'version' => $this->job->applicationVersion($this->candidate), 'published_at' => $this->job->published_at->timestamp])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('application_origins', ['source' => 'employer_matches']);
    $this->put(route('candidate.employers.save', $this->company))->assertRedirect();
    $this->patch(route('candidate.employers.update', $this->company), ['note' => 'Private note text', 'new_list' => 'Confidential plans'])->assertSessionHasNoErrors();
    $report = $this->actingAs($this->owner)->get($this->url)->assertOk()->assertDontSee($this->candidate->email)
        ->assertDontSee('Private note text')->assertDontSee('Confidential career history')->assertDontSee('Confidential plans')->viewData('report');
    expect($report['sources']['employer_matches'])->toMatchArray(['shown' => 1, 'engaged' => 1, 'impressions' => 1, 'views' => 1, 'starts' => 1, 'applications' => 1])
        ->and($report['sources']['employer_recent'])->toMatchArray(['shown' => 1, 'engaged' => 0, 'applications' => 0])
        ->and($report['features'])->toBeEmpty();
    $listing = $this->get($this->url.'&listing='.$this->job->id)->assertOk()->assertDontSee('Workplace interest')->viewData('report');
    expect($listing['totals'])->toMatchArray(['shown' => 0, 'views' => 1, 'applications' => 1]);
    ApplicationSubmission::sole()->forceFill(['withdrawn_at' => now()])->save();
    $report = $this->actingAs($this->admin)->get($this->platform)->assertOk()->viewData('report');
    expect($report['totals']['applications'])->toBe(0);
});

test('unseen jobs and unverified source tags cannot invent recommendation or comparison activity', function () {
    $this->postJson(route('home').'/listing-impressions', ['ids' => [$this->job->id], 'source' => 'employer_matches'])->assertForbidden();
    $this->actingAs($this->candidate)->get($this->job->publicUrl('employer_matches'))->assertOk();
    $this->postJson(route('home').'/listing-impressions', ['ids' => [$this->job->id], 'source' => 'employer_matches'])->assertNoContent();
    $this->assertDatabaseMissing('listing_events', ['event' => 'impression']);
    $this->get($this->company->publicUrl().'?via=employer_compare')->assertOk();
    $this->get($this->job->publicUrl('employer_compare'))->assertOk();
    $this->assertDatabaseCount('employer_discovery_days', 0);
    expect(DB::table('listing_events')->where('event', 'view')->sole()->source)->toBe('direct');
    $this->get(route('candidate.employers.index'))->assertOk();
    $other = JobListing::factory()->published()->remote()->for($this->company)->create();
    $this->get($other->publicUrl('employer_recent'))->assertOk();
    $this->assertDatabaseHas('listing_events', ['job_listing_id' => $other->id, 'source' => 'direct']);
});

test('report permissions, date windows and advanced plan limits are enforced', function () {
    $this->actingAs($this->candidate)->get($this->url)->assertForbidden();
    $this->actingAs($this->owner)->get($this->platform)->assertForbidden();
    $this->getJson(route('employer.analytics.discovery', ['days' => 365]))->assertUnprocessable();
    $this->get($this->url)->assertOk()->assertSee('No discovery activity');
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['enforce_plans' => true]])->save();
    $this->get($this->url)->assertSee('Compare plans')->assertViewHas('report', null);
    $this->admin->roles()->first()->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->platform)->assertForbidden();
});
