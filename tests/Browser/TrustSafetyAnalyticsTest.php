<?php

use App\Models\CandidateProfile;
use App\Models\ProfileReport;
use App\Models\User;
use Illuminate\Support\Str;

test('staff can confirm a finding and compare daily activity on mobile', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $profile = CandidateProfile::forceCreate(['user_id' => $candidate->id, 'display_name' => 'Lee Miller', 'handle' => 'lee-miller', 'headline' => 'Mechanic', 'visibility' => 'public']);
    $report = ProfileReport::forceCreate(['report_key' => Str::random(64), 'candidate_profile_id' => $profile->id,
        'label' => 'Lee Miller', 'revision' => 1, 'part' => 'profile', 'reason' => 'privacy', 'created_at' => now()->subHours(3)]);
    $this->actingAs(User::factory()->create()->assignRole('admin'))
        ->patch(route('admin.profile-reports.review', $report), ['version' => 1, 'revision' => 1, 'action' => 'request', 'message' => 'Remove the phone number.'])
        ->assertSessionHasNoErrors();
    visit(route('admin.profile-reports.index', ['report' => $report->id], absolute: false))->on()->mobile()
        ->press('Review content')->assertSeeIn('#profile-review', 'Remove the phone number')
        ->check('#profile-review input[name=violation_confirmed]')->fill('#profile-review textarea[name=note]', 'Customer details were exposed.')
        ->press('Close report')->assertSeeIn('#admin-confirm-subject', 'records a confirmed policy violation')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('Report marked as reviewed.')
        ->click('Trust & safety analytics')->assertSee('Average resolution time')->assertSee('3 hr')
        ->assertSee('Confirmed findings')->assertDontSee('Customer details were exposed.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.analytics-period a[href*="days=7"]')->assertQueryStringHas('days', '7')
        ->assertScript('document.querySelectorAll(".activity-bars > span").length === 7')
        ->click('.growth-choices button:last-child')
        ->assertScript('document.querySelector(".growth-choices button:last-child").getAttribute("aria-pressed") === "true"')
        ->click('.analytics-period a[href*="days=90"]')
        ->assertScript('document.querySelectorAll(".activity-bars > span").length === 90')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Review cases')->assertSee('No matching cases')->assertNoJavaScriptErrors();
    expect((bool) $report->fresh()->violation_confirmed)->toBeTrue();
});
