<?php

use App\Enums\LinkType;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;

test('the job preview and its management controls share a desktop row and stack on phones', function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Silverline Auto']);
    $job = JobListing::factory()->for($company)->published()->create([
        'title' => 'Internet Sales Manager', 'workplace' => 'hybrid',
        'summary' => 'Help customers compare vehicles, arrange test drives and follow up on new inquiries.',
        'link_type' => LinkType::OnSite, 'apply_url' => null,
        'pay_basis' => 'annual', 'pay_min_cents' => 9000000, 'pay_max_cents' => 12000000,
    ]);
    $this->actingAs($owner);
    $page = visit(route('employer.listings.show', $job, false))
        ->assertSeeIn('.em-preview h1', $job->title)
        ->assertSeeIn('#listing-actions', 'Manage applicants')
        ->assertSeeIn('#listing-actions', 'View public listing')
        ->assertSeeIn('#applicants', 'No applications yet')
        ->assertDontSee('Click-through');
    foreach ([1440, 1024, 375] as $width) {
        $page->resize($width, 900)
            ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
        $preview = 'document.querySelector(".em-preview").getBoundingClientRect()';
        $actions = 'document.querySelector("#listing-actions").getBoundingClientRect()';
        $page->assertScript($width === 1440
            ? "$preview.right < $actions.left && $actions.width >= 300"
            : "$preview.bottom < $actions.top && $preview.width >= 300");
    }
    $page->press('Close listing')->assertSeeIn('dialog[open]', 'remove it from the board')
        ->press('Cancel')->assertNoJavaScriptErrors();
    expect($job->fresh()->effectiveStatus()->value)->toBe('published');
});
