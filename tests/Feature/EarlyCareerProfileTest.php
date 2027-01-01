<?php

use App\Actions\SearchCandidates;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->candidate);
    $this->save = route('candidate.profile.save');
    $this->visibility = route('candidate.profile.visibility');
    $this->preview = route('candidate.profile.preview');
    $this->directory = route('candidates.index');
    $this->url = route('candidates.show', 'riley-tech');
    $this->identity = ['display_name' => 'Riley Park', 'headline' => 'Service technician student', 'intro' => 'I enjoy shop projects.'];
    $this->student = [
        'career_stage' => 'student', 'school_name' => 'Confidential Academy', 'training_program' => 'Automotive technology',
        'practical_skills' => 'Tire balancing,  Brake inspections, tire balancing',
        'certifications_in_progress' => 'ASE A5, ASE A6', 'graduation_month' => '2029-06', 'available_from' => '2029-04',
        'opportunity_types' => ['internship', 'apprenticeship'], 'schedule_preferences' => ['part_time', 'evenings'],
    ];
    $this->draft = ['revision' => 0, 'handle' => 'riley-tech'] + $this->identity;
});

test('a student without work history can complete a private profile and share only selected information', function () {
    $this->get(route('apprenticeships.index'))->assertOk()->assertSee($this->save.'#early-career');
    $this->put($this->save, $this->draft + $this->student)->assertSessionHasNoErrors();
    $profile = CandidateProfile::sole();
    expect($profile->visibility)->toBe('private')->and($profile->show_school)->toBeFalse()
        ->and($profile->experience)->toBeEmpty()->and($profile->school_name)->toBe('Confidential Academy')
        ->and($profile->getRawOriginal('school_name'))->not->toContain('Confidential')
        ->and($profile->toArray())->not->toHaveKey('school_name')
        ->and($profile->practical_skills)->toBe('Tire balancing, Brake inspections');
    $this->get($this->save)->assertOk()->assertSee('Confidential Academy')->assertSee('Profile checklist complete');
    $this->get($this->preview)->assertOk()->assertSee('Automotive technology')->assertSee('June 2029')
        ->assertSee('April 2029')->assertSee('Internship · Apprenticeship')->assertSee('Part-time · Evenings')
        ->assertSee('Certifications in progress')->assertSee('ASE A5, ASE A6')->assertDontSee('Document reviewed')
        ->assertDontSee('Confidential Academy');
    $this->get($this->url)->assertNotFound();
    $this->patch($this->visibility, ['revision' => 1, 'visibility' => 'public'])->assertSessionHasNoErrors();
    auth()->logout();
    $this->get($this->url)->assertOk()->assertSee('Brake inspections')->assertDontSee('Confidential Academy')
        ->assertHeader('X-Robots-Tag', 'noindex, nofollow');
    $this->get($this->directory.'?q=balancing')->assertDontSee('Riley Park');
    $this->actingAs($this->candidate)->patch($this->visibility, ['revision' => 2, 'visibility' => 'public', 'discoverable' => 1]);
    auth()->logout();
    $this->get($this->directory.'?q=balancing')->assertSee('Riley Park')->assertSee('Automotive technology')
        ->assertSee('Tire balancing')->assertDontSee('Confidential Academy')->assertDontSee('ASE A5');
    $this->get($this->directory.'?q=Confidential')->assertDontSee('Riley Park');
    $this->get($this->directory.'?q=A5')->assertDontSee('Riley Park');
    $this->actingAs($this->candidate)->put($this->save, ['revision' => 3, 'show_school' => 1] + $this->identity + $this->student)
        ->assertSessionHasNoErrors();
    auth()->logout();
    $this->get($this->url)->assertOk()->assertSee('Confidential Academy');
    $this->get($this->directory.'?q=technology')->assertSee('Riley Park')->assertDontSee('Confidential Academy');
    $this->actingAs($this->candidate)->put($this->save, ['revision' => 4] + $this->identity + $this->student);
    $this->get($this->url)->assertOk()->assertDontSee('Confidential Academy');
});

test('only approved employers can find employer-only trainees and incomplete credentials never qualify', function () {
    $this->put($this->save, $this->draft + $this->student)->assertSessionHasNoErrors();
    $this->patch($this->visibility, ['revision' => 1, 'visibility' => 'employers', 'discoverable' => 1]);
    $owner = User::factory()->create()->assignRole('employer');
    $search = fn ($filters) => (new SearchCandidates)->results($owner, $filters)->get();
    $this->actingAs($owner)->get($this->url)->assertNotFound();
    expect($search(['skills' => 'balancing']))->toBeEmpty();
    Employer::factory()->active()->for($owner)->create();
    $this->get($this->url)->assertOk()->assertSee('Expected graduation')->assertDontSee('Confidential Academy');
    expect($search(['skills' => 'balancing, inspections'])->sole()->display_name)->toBe('Riley Park')
        ->and($search(['q' => 'Confidential']))->toBeEmpty()
        ->and($search(['credentials' => 'A5']))->toBeEmpty()
        ->and($search(['reviewed' => true]))->toBeEmpty();
    $this->actingAs($this->candidate)->patch($this->visibility, ['revision' => 2, 'visibility' => 'private']);
    expect($search(['skills' => 'balancing']))->toBeEmpty();
});

test('entry level profiles need no school and the section can be removed without losing other details', function () {
    $this->put($this->save, $this->draft + [
        'career_stage' => 'entry_level', 'opportunity_types' => ['trainee'], 'practical_skills' => 'Detailing',
        'show_school' => 1, 'schedule_preferences' => ['full_time'],
    ])->assertSessionHasNoErrors();
    expect(CandidateProfile::sole()->show_school)->toBeFalse();
    $this->get($this->preview)->assertSee('Entry-level candidate')->assertSee('Trainee role')->assertDontSee('Expected graduation');
    $this->put($this->save, ['revision' => 1] + $this->identity)->assertSessionHasNoErrors();
    $this->get($this->preview)->assertSee('Detailing');
    $this->put($this->save, ['revision' => 1, 'career_stage' => ''] + $this->identity)->assertSessionHasErrors('revision');
    $this->put($this->save, ['revision' => 2, 'career_stage' => '', 'skills' => 'Painting'] + $this->identity)->assertSessionHasNoErrors();
    $this->get($this->preview)->assertDontSee('Training and goals')->assertSee('Painting')->assertDontSee('Detailing');
    $profile = CandidateProfile::sole();
    expect($profile->career_stage)->toBeNull()->and($profile->opportunity_types)->toBeNull()
        ->and($profile->practical_skills)->toBeNull()->and($profile->schedule_preferences)->toBeNull();
});

test('malformed months, choices and oversized or empty tags cannot be saved', function () {
    $this->put($this->save, [
        'career_stage' => 'administrator', 'school_name' => str_repeat('a', 151), 'show_school' => 'yes',
        'graduation_month' => '2029-13', 'available_from' => 'tomorrow', 'training_program' => ['auto'],
        'practical_skills' => 'Tires,,Brakes', 'certifications_in_progress' => str_repeat('a', 81),
        'opportunity_types' => ['other'], 'schedule_preferences' => ['evenings', 'evenings'],
    ] + $this->draft)->assertSessionHasErrors(['career_stage', 'school_name', 'show_school', 'graduation_month',
        'available_from', 'training_program', 'practical_skills', 'certifications_in_progress', 'opportunity_types.0', 'schedule_preferences.1']);
    $this->get($this->save)->assertOk();
    $this->assertDatabaseCount('candidate_profiles', 0);
});
