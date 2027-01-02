<?php

use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\User;
use Illuminate\Support\Str;

test('a mobile owner can set and finish a private action and staff see only aggregate activity', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Summit Automotive']);
    EmployerReputation::forceCreate([
        'owner_id' => $owner->id, 'employer_id' => $company->id, 'business_name' => $company->name,
        'version' => Str::uuid()->toString(), 'totals' => [],
        'published' => [
            'categories' => ['overall' => ['average' => 4, 'count' => 10], 'interview' => ['average' => 3, 'count' => 10]],
            'distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 10, 5 => 0],
            'history' => [['from' => '2026-06', 'to' => '2026-08', 'average' => 4]],
        ],
    ]);
    $plan = 'Include a tour of the service department in each interview.';
    $this->actingAs($owner);
    visit(route('employer.analytics.reputation', absolute: false))->assertSee('Hiring and interview benchmarks')
        ->assertSee('Jun 2026 – Aug 2026')->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    visit(route('employer.companies.ratings', $company, absolute: false))->on()->mobile()
        ->click('Reputation analytics')->assertSee('Hiring and interview benchmarks')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->select('category', 'interview')->fill('target', '4.5')->fill('input[name=review_on]', today()->addMonth()->toDateString())
        ->fill('plan', $plan)->press('Start improvement plan')->assertSeeIn('.portal-toast', 'Improvement plan started.')
        ->assertSeeIn('.rep-plan', 'Interview experience')->assertSee($plan)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Complete plan')->assertSeeIn('#admin-confirm-subject', 'Summit Automotive')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('No new scores at close')->assertNoJavaScriptErrors();

    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.analytics.reputation', absolute: false))->on()->mobile()
        ->assertSee('Response coverage')->assertDontSee($plan)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')->assertNoJavaScriptErrors();
});
