<?php

use App\Models\User;

test('staff can inspect verification activity on mobile and return to the review queue', function () {
    $item = User::factory()->create()->assignRole('candidate')->certifications()->forceCreate([
        'kind' => 'ase', 'name' => 'A5', 'path' => 'private/credential',
    ]);
    $item->reviews()->forceCreate([
        'consented_at' => now()->subHours(3), 'reviewed_at' => now(), 'status' => 'approved',
        'consent_version' => 1, 'submitted_revision' => 1, 'evidence_digest' => str_repeat('a', 64),
    ]);
    $this->actingAs(User::factory()->create()->assignRole('admin'));

    visit(route('admin.certification-reviews.index', absolute: false))->on()->mobile()
        ->click('Verification analytics')
        ->assertSee('Average turnaround')->assertSee('3 hr')
        ->assertSee('100.0%')->assertSee('Employer engagement')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.analytics-period a[href*="days=7"]')
        ->assertQueryStringHas('days', '7')
        ->assertScript('document.querySelectorAll(".activity-bars > span").length === 7')
        ->click('.growth-choices button:last-child')
        ->assertScript('document.querySelector(".growth-choices button:last-child").getAttribute("aria-pressed") === "true"')
        ->click('Review queue')
        ->assertSee('Awaiting review')
        ->assertNoJavaScriptErrors();
});
