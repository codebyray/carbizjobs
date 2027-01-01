<?php

use App\Models\CandidateProfile;
use App\Models\PortfolioProject;
use App\Models\User;

beforeEach(function () {
    $person = User::factory()->create()->assignRole('candidate');
    $this->profile = CandidateProfile::forceCreate(['user_id' => $person->id, 'handle' => 'kai-park', 'display_name' => 'Kai Park',
        'headline' => 'Technician', 'intro' => 'Service and repairs', 'visibility' => 'public']);
    $this->projects = [];
    foreach (['profile' => 'Engine restoration', 'employers' => 'Brake overhaul'] as $audience => $title) {
        $project = PortfolioProject::forceCreate(['user_id' => $person->id, 'visibility' => $audience, 'title' => $title,
            'details' => ['description' => 'Automotive project', 'skills' => [], 'tools' => [], 'completed' => null, 'result' => null]]);
        $this->projects[] = 'input[value="project:'.$project->id.':1"]';
    }
    $this->actingAs($person);
});

test('mobile candidates can switch preview audiences and confirm a batch', function () {
    visit('/privacy-center')->on()->mobile()->assertSee('What others see')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('View as visitor')->assertSee('Engine restoration')->assertDontSee('Brake overhaul')
        ->click('View as employer')->assertSee('Brake overhaul')->click('← Privacy center')
        ->check($this->projects[0])->check($this->projects[1])->assertSee('2 selected')
        ->press('Revoke selected')->assertSeeIn('.access-changes', 'Engine restoration')->assertSeeIn('.access-changes', 'Brake overhaul')
        ->press('Cancel')->assertSee('2 selected')->press('Revoke selected')->click('.account-dialog footer .primary')
        ->assertSee('Selected sharing permissions revoked.')->assertSee('No portfolio projects shared.')
        ->assertNoJavaScriptErrors();
    expect(PortfolioProject::where('visibility', 'private')->count())->toBe(2);
});

test('a candidate can update visibility without leaving the privacy center', function () {
    visit('/professional-profile')->click('a.em-link[href$="/privacy-center"]')->assertSee('What others see')
        ->select('visibility', 'employers')
        ->press('Update visibility')->assertSeeIn('#admin-confirm-subject', 'Update your profile visibility')
        ->click('.account-dialog footer .primary')->assertSee('Profile visibility updated.')
        ->click('View as visitor')->assertSee('hidden from public visitors')->assertDontSee('Engine restoration')
        ->assertNoJavaScriptErrors();
    expect($this->profile->fresh()->visibility)->toBe('employers');
});
