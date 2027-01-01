<?php

use App\Models\CandidateCertification;
use App\Models\CandidateProfile;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Support\CareerPaths;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->url = route('candidate.skills-gap');
    $this->target = route('candidate.skills-gap', ['role' => 'automotive-technician']);
    $this->jobs = JobListing::factory()->remote()->published();
});

test('only a verified candidate can compare roles and inactive or invalid targets are never analyzed', function () {
    $this->get($this->target)->assertRedirect();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))->get($this->target)->assertRedirect();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->target)->assertForbidden();
    $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertSee('Which job would you like next?');
    $this->get($this->target)->assertOk()->assertHeaderContains('Cache-Control', 'no-store')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow')->assertSee('No openings to compare yet')
        ->assertSee('ASE A5')->assertSee('Brakes');
    $this->get(route('careers.show', 'technicians'))->assertSee($this->target);
    $this->get(route('candidate.recommendations.index'))->assertSee($this->url);
    $this->get($this->url.'?role[]=fake')->assertNotFound();
    $this->get($this->url.'?role=fake')->assertNotFound();
    JobCategory::whereSlug('automotive-technician')->update(['is_active' => false]);
    $this->get($this->target)->assertNotFound();
});

test('every career path role has structured suggestions including roles that share a job category', function () {
    foreach (CareerPaths::guides() as $guide) {
        foreach ($guide['roles'] as $role) {
            expect($role['skills'])->not->toBeEmpty();
        }
    }
    $job = $this->jobs->create(['job_category_id' => JobCategory::whereSlug('accounting')->sole()->id, 'title' => 'Controller vacancy']);
    $this->actingAs($this->candidate)->get($this->url.'?role=controller')->assertOk()
        ->assertSee('Internal controls')->assertSee('Accounting openings')->assertSee($job->publicUrl())
        ->assertSee('/career-paths/accounting-office#controller');
});

test('whole credentials, matching consent, dates, specialties and experience are checked independently', function () {
    Notification::fake();
    $this->candidate->forceFill(['recommendation_preferences' => ['experience_years' => 2, 'categories' => ['automotive-technician'],
        'ase_certifications' => ['A10'], 'manufacturer_certifications' => ['Ford Master', 'Invisible source'],
        'vehicle_brands' => ['ford'], 'specialties' => ['Brakes']]])->save();
    $original = $this->candidate->getRawOriginal('recommendation_preferences');
    CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'display_name' => 'Tech', 'handle' => 'skill-test',
        'skills' => 'Electrical diagnostics, Secret skill', 'specialties' => 'Engines', 'credentials' => 'ASE A1, A6']);
    foreach (['A5' => 0, 'A6' => -1, 'L3' => 1] as $name => $offset) {
        CandidateCertification::forceCreate(['user_id' => $this->candidate->id, 'name' => $name, 'kind' => 'ase',
            'use_for_matching' => $name !== 'L3', 'expires_on' => today()->addDays($offset), 'filename' => 'proof.pdf']);
    }
    $match = $this->jobs->create(['title' => 'Matched', 'ase_certifications' => ['ASE a5'],
        'manufacturer_certifications' => ['ford master'], 'experience_years' => 2, 'preferred_ase_certifications' => ['L1'],
        'vehicle_brands' => ['Ford'], 'specialties' => ['Engines', 'Diagnostics']]);
    $review = $this->jobs->create(['title' => 'Stretch', 'ase_certifications' => ['A1', 'A6', 'L3'], 'experience_years' => 4,
        'manufacturer_certifications' => ['A5'], 'preferred_manufacturer_certifications' => ['Toyota Master']]);
    $this->jobs->create(['title' => 'Undisclosed', 'specialties' => ['Brakes']]);
    $page = $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertViewHas('selected', 'automotive-technician')
        ->assertViewHas('counts', ['match' => 1, 'review' => 1, 'unknown' => 1])
        ->assertSee($match->publicUrl())->assertSee('ASE L1')->assertSee('Toyota Master')
        ->assertDontSee('Invisible source')->assertDontSee('Secret skill')->assertDontSee('proof.pdf');
    expect($page->viewData('scenarios'))->toBe([$review->id => [
        'credentials' => ['ase_certifications:a1', 'ase_certifications:a6', 'ase_certifications:l3', 'manufacturer_certifications:a5'],
        'years' => 4,
    ]])->and($page->viewData('strengths'))->toHaveKeys(['specialties:brakes', 'specialties:electrical diagnostics',
        'specialties:engines', 'vehicle_brands:ford', 'ase_certifications:a5'])
        ->and($page->viewData('ideas'))->toHaveKeys(['ase_certifications:l1', 'manufacturer_certifications:toyota master', 'specialties:diagnostics'])
        ->and($this->candidate->fresh()->getRawOriginal('recommendation_preferences'))->toBe($original);
    $this->get($review->publicUrl())->assertSee($this->target);
    $this->travel(1)->day();
    $this->get($this->target)->assertViewHas('counts', ['match' => 0, 'review' => 2, 'unknown' => 1]);
    $this->assertDatabaseCount('job_applications', 0);
    Notification::assertNothingSent();
});

test('jobs with one credential or experience gap produce independent scenarios and guide suggestions stay optional', function () {
    $one = $this->jobs->create(['ase_certifications' => ['A6'], 'preferred_ase_certifications' => ['L1']]);
    $two = $this->jobs->create(['experience_years' => 3]);
    $page = $this->actingAs($this->candidate)->get($this->target)->assertOk()->assertSee('Preferred ASE L1');
    expect($page->viewData('scenarios')[$one->id])->toBe(['credentials' => ['ase_certifications:a6'], 'years' => 0])
        ->and($page->viewData('scenarios')[$two->id])->toBe(['credentials' => [], 'years' => 3]);
    $this->candidate->forceFill(['recommendation_preferences' => ['ase_certifications' => ['A6'], 'experience_years' => 3]])->save();
    $this->get($this->target)->assertViewHas('counts', ['match' => 2, 'review' => 0, 'unknown' => 0])
        ->assertViewHas('scenarios', [])->assertSee('ASE A5')->assertDontSee('Preview requirements');
});

test('unknown years and empty answers never imply a positive match on outstanding requirements', function () {
    $this->jobs->create(['experience_years' => 0]);
    $this->jobs->create(['experience_years' => 1]);
    $this->jobs->create(['ase_certifications' => ['L1']]);
    $this->jobs->create(['preferred_ase_certifications' => ['L1']]);
    $this->actingAs($this->candidate)->get($this->target)->assertOk()->assertSee('Years of experience not entered')
        ->assertViewHas('counts', ['match' => 1, 'review' => 2, 'unknown' => 1])->assertViewHas('experience', [1]);
    $this->candidate->forceFill(['recommendation_preferences' => ['experience_years' => '0']])->save();
    $this->get($this->target)->assertSee('0 years of experience')->assertViewHas('counts', ['match' => 1, 'review' => 2, 'unknown' => 1]);
});

test('explicit requirements count in private previews while preferred entries and shop specialties stay optional', function () {
    CandidateProfile::forceCreate(['user_id' => $this->candidate->id, 'display_name' => 'Tech', 'handle' => 'role-tech',
        'skills' => 'Scan tools, Welding', 'specialties' => 'Diesel']);
    $this->jobs->create(['required_skills' => ['Welding'], 'required_equipment' => ['Scan tools'],
        'required_specialties' => ['Diesel'], 'preferred_specialties' => ['EV service']]);
    $review = $this->jobs->create(['required_equipment' => ['Scan'], 'required_specialties' => ['EV service']]);
    $this->jobs->create(['preferred_skills' => ['Welding'], 'specialties' => ['Collision']]);
    $this->actingAs($this->candidate)->get($this->target)->assertOk()
        ->assertViewHas('counts', ['match' => 1, 'review' => 1, 'unknown' => 1])
        ->assertViewHas('scenarios', [$review->id => ['credentials' => ['specialties:ev service', 'equipment:scan'], 'years' => 0]]);
});

test('opening selection honors location, workplace, visibility and private exclusions without exposing employers', function () {
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'TX', 'name' => 'Texas']]);
    $this->candidate->forceFill(['recommendation_preferences' => ['location' => 'California', 'workplace' => 'remote']])->save();
    $this->actingAs($this->candidate);
    $private = $this->jobs->create(['title' => 'Private opening', 'is_confidential' => true, 'eligible_states' => ['CA']]);
    $this->jobs->create(['title' => 'Texas only', 'eligible_states' => ['TX']]);
    JobListing::factory()->published()->create(['title' => 'Onsite opening', 'zip_code' => null]);
    $this->jobs->create(['title' => 'Past opening', 'published_at' => now()->subDays(45)]);
    $this->jobs->create(['title' => 'Wrong category', 'job_category_id' => JobCategory::whereSlug('vehicle-sales')->sole()->id]);
    $hidden = $this->jobs->create(['title' => 'Hidden opening']);
    $this->put(route('candidate.recommendations.dismiss', ['direct', $hidden->id]))->assertRedirect();
    $this->candidate->applications()->create(['job_listing_id' => $this->jobs->create(['title' => 'Tracked opening'])->id, 'status' => 'applied']);
    $this->get($this->target)->assertOk()->assertSee('Private opening')->assertSee('Confidential')
        ->assertDontSee($private->employer->name)->assertDontSee($private->apply_url)
        ->assertDontSee('Texas only')->assertDontSee('Onsite opening');
    $this->get($this->target.'&scope=all')->assertOk()->assertSee('Texas only')->assertSee('Onsite opening')
        ->assertDontSee('Past opening')->assertDontSee('Wrong category')->assertDontSee('Tracked opening')->assertDontSee('Hidden opening');
});
