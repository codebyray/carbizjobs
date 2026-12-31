<?php

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;

beforeEach(function () {
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'MA', 'name' => 'Massachusetts']]);
    ZipCode::insert([
        ['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]'],
        ['code' => '02108', 'state_code' => 'MA', 'city' => 'Boston', 'aliases' => '[]'],
        ['code' => '90210', 'state_code' => 'CA', 'city' => 'Beverly Hills', 'aliases' => '[]'],
    ]);
    $owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($owner)->create(['name' => 'Summit Motors']);
    $this->actingAs($owner);
});

test('a guided posting can use a template and switch between several city drafts', function () {
    visit('/jobs/create?template=service-advisor')
        ->click('Next · Location')
        ->fill('zip_code', '92555')
        ->assertSee('Moreno Valley, CA')
        ->click('Add another location')
        ->fill('input[name="additional_zip_codes[]"]', '90210')
        ->assertSee('Beverly Hills, CA')
        ->click('Add another location')
        ->fill('[aria-label="ZIP code for location 3"]', '02108')
        ->assertSee('Boston, MA')
        ->click('[aria-label="Remove location 2"]')
        ->assertDontSee('Beverly Hills, CA')
        ->assertSee('Boston, MA')
        ->select('workplace', 'remote')
        ->assertDontSee('Add another location')
        ->select('workplace', 'hybrid')
        ->assertSee('Boston, MA')
        ->click('Next · Pay')
        ->click('Next · Applications')
        ->fill('apply_url', 'https://example.com/jobs/advisor')
        ->click('Save 2 drafts & preview')
        ->assertSeeIn('.portal-toast', '2 location drafts created')
        ->assertSee('Job locations')
        ->click('[aria-label="View listing in Boston, MA"]')
        ->assertSee('Boston, MA 02108')
        ->assertNoJavaScriptErrors();

    expect($this->company->jobListings()->orderBy('id')->pluck('zip_code')->all())->toBe(['92555', '02108']);
});

test('a phone user can confirm an extra location from the job preview', function () {
    $job = JobListing::factory()->for($this->company)->published()->create();

    visit(route('employer.listings.show', $job, false))->on()->mobile()
        ->click('Add locations')
        ->fill('[aria-label="ZIP code for location 2"]', '92555')
        ->press('Create location draft')
        ->click('dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Moreno Valley, CA is already included')
        ->assertValue('[aria-label="ZIP code for location 2"]', '92555')
        ->fill('[aria-label="ZIP code for location 2"]', '02108')
        ->assertSee('Boston, MA')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Create location draft')
        ->assertSeeIn('dialog[open]', 'Moreno Valley')
        ->click('dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'One location draft created')
        ->assertSee('Boston, MA 02108')
        ->assertSee('Moreno Valley, CA 92555')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
