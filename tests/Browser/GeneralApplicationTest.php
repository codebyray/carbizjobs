<?php

use App\Models\Employer;
use App\Models\GeneralApplication;
use App\Models\User;

test('the company owner can review, pool and close a general application', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Summit Motors']);
    $candidate = User::factory()->create()->assignRole('candidate');
    GeneralApplication::forceCreate([
        'user_id' => $candidate->id, 'owner_id' => $owner->id, 'employer_id' => $company->id,
        'company_name' => $company->name, 'department' => 'Parts', 'consented_at' => now(), 'community_at' => now(),
        'applicant' => ['name' => 'Alex Rivera', 'email' => $candidate->email, 'positions' => 'Parts Manager',
            'location' => 'Dallas, TX', 'introduction' => 'I have managed a parts counter for three years.'],
    ]);
    $this->actingAs($owner);
    visit('/general-applicants')->assertSee('Alex Rivera')->click('a.listing-line')->assertSee('Parts Manager')
        ->press('Mark reviewed')->click('dialog[open] .primary')->assertSee('Reviewed')
        ->click('button[aria-label="Add Alex Rivera to talent pool"]')->select('destination', $company->id.':new')->fill('name', 'Parts team')
        ->press('Add candidate')->assertSee('Candidate added to talent pool.')
        ->press('Close application')->click('dialog[open] .primary')
        ->assertSee('No general applications here')->assertNoJavaScriptErrors();

    $this->assertDatabaseCount('talent_pool_entries', 0);
});

test('a mobile candidate can apply between openings, leave the community and withdraw', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create([
        'name' => 'Summit Motors', 'keep_careers_live' => true, 'accept_general_applications' => true,
    ]);
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/companies/'.$company->profile_slug)->on()->mobile()
        ->click('General application')->assertSee('Positions of interest')
        ->select('department', 'technicians')->fill('positions', 'Master mechanic')->fill('location', 'Dallas, TX')
        ->fill('introduction', 'I repair diesel engines.')->check('input[name=consent]')->check('input[name=community]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Send general application')->assertSee('Master mechanic')->assertSee('Joined')
        ->press('Leave community')->assertSeeIn('dialog[open]', 'Your application will remain open')
        ->click('dialog[open] .primary')->assertSee('Left')
        ->press('Withdraw application')->click('dialog[open] .primary')
        ->assertSee('You withdrew this application')->assertNoJavaScriptErrors();

    expect(GeneralApplication::sole()->withdrawn)->toBeTrue();
});
