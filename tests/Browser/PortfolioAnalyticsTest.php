<?php

use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\PortfolioProject;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->candidate = User::factory()->create()->assignRole('candidate');
    CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'handle' => 'rio-cross', 'display_name' => 'Rio Cross',
        'headline' => 'Mechanic', 'intro' => 'Restoration technician', 'visibility' => 'public']);
    $this->sample = PortfolioProject::forceCreate(['user_id' => $this->candidate->id, 'title' => 'Camshaft replacement',
        'details' => ['description' => 'Replaced camshaft', 'skills' => [], 'tools' => [], 'completed' => null, 'result' => null],
        'before_photo' => (string) Str::uuid(), 'visibility' => 'profile']);
});

test('a real project view and photo enlargement share one activity row', function () {
    Storage::fake('local');
    Storage::disk('local')->put($this->sample->path($this->sample->before_photo), UploadedFile::fake()->image('test.jpg', 250, 200)->get());
    visit('/candidates/@rio-cross#portfolio')->on()->mobile()
        ->assertSee('Camshaft replacement')
        ->assertScript('performance.getEntriesByType("resource").some(r => r.name.includes("/portfolio-activity/"))')
        ->click('a[aria-label^="Enlarge before"]')->assertVisible('dialog.portfolio-viewer[open]')
        ->assertScript('performance.getEntriesByType("resource").filter(r => r.name.includes("/portfolio-activity/")).length >= 2')
        ->assertNoJavaScriptErrors();
    $event = DB::table('portfolio_activity_days')->sole();
    expect((bool) $event->photo)->toBeTrue()->and($event->source)->toBe('profile');
});

test('candidates compare daily trends and open their project on mobile', function () {
    $this->actingAs($this->candidate);
    visit('/portfolio')->on()->mobile()->click('Portfolio insights')->assertSee('Project performance')
        ->click('7 days')->assertQueryStringHas('days', '7')
        ->assertSee('Period totals')->click('Employer views')
        ->assertScript('document.querySelector(".growth-choices button[aria-pressed=true]").textContent.includes("Employer views")')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Camshaft replacement')->assertSee('My projects')->assertNoJavaScriptErrors();
});

test('opening a recruiting record only counts the expanded project', function () {
    $owner = User::factory()->create()->assignRole('employer');
    Employer::factory()->active()->for($owner)->create();
    $this->sample->replicate()->forceFill(['title' => 'Valve timing', 'before_photo' => null])->save();
    $saved = $owner->savedCandidates()->create(['candidate_profile_id' => CandidateProfile::sole()->id]);
    $this->actingAs($owner);
    visit(route('employer.shortlists.record', $saved, absolute: false).'#portfolio')
        ->assertSee('Valve timing')->assertSee('Camshaft replacement')
        ->click('#portfolio details:first-child summary')
        ->assertScript('performance.getEntriesByType("resource").some(r => r.name.includes("/portfolio-activity/"))')
        ->assertNoJavaScriptErrors();
    $event = DB::table('portfolio_activity_days')->sole();
    expect($event->source)->toBe('record')->and($event->portfolio_project_id)->not->toBe($this->sample->id);
});

test('administrators can navigate to aggregate portfolio activity on mobile', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.analytics', absolute: false))->on()->mobile()
        ->click('.report-tabs summary')
        ->click('.report-options a[href*="analytics/portfolios"]')->assertSee('Candidates sharing work')->assertDontSee('Camshaft replacement')
        ->click('90 days')->assertQueryStringHas('days', '90')
        ->assertScript('document.querySelectorAll(".activity-bars > span").length === 90')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
