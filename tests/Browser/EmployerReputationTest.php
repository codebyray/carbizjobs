<?php

use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\JobListing;
use App\Models\User;
use Illuminate\Support\Facades\DB;

test('staff can review and release a summary that mobile visitors can explore from the directory', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Summit Automotive']);
    JobListing::factory()->remote()->published()->for($company)->create(['title' => 'Service lead']);
    DB::transaction(function () use ($company) {
        foreach (User::factory()->count(20)->create() as $i => $candidate) {
            EmployerReputation::contribute($company->id, $candidate, [
                'overall' => $i < 4 ? 3 : ($i < 12 ? 4 : 5), 'communication' => 4, 'professionalism' => 5, 'accuracy' => 'unknown',
            ]);
        }
    });
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.companies.index', absolute: false))->on()->mobile()
        ->click('Review hiring ratings')->assertSee('Summit Automotive')
        ->assertSeeIn('.hiring-reputation', '20 candidates')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Publish ratings')->assertSeeIn('#admin-confirm-subject', 'Summit Automotive')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSee('No hiring ratings in this queue.')->assertNoJavaScriptErrors();

    $admin = auth()->user();
    $this->actingAs($owner);
    $reply = 'We will offer a written interview schedule to every applicant.';
    visit(route('employer.companies.index', absolute: false))->on()->mobile()
        ->click('Hiring ratings')->assertSee('Improvement recommendations')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->fill('message', $reply)->check('acknowledge')->press('Send for review')
        ->assertSeeIn('.portal-toast', 'Your response was sent for review.')
        ->assertSee('Withdraw draft')->assertNoJavaScriptErrors();

    $this->actingAs($admin);
    visit(route('admin.companies.reputations.index', absolute: false))->on()->mobile()
        ->click('Employer responses')->assertSeeIn('.hiring-reply', $reply)
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Publish response')->assertSeeIn('#admin-confirm-subject', 'Summit Automotive')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSeeIn('.portal-toast', 'Company response published.')->assertNoJavaScriptErrors();

    auth()->logout();
    visit(route('companies.index', absolute: false))->on()->mobile()
        ->assertSee('20 hiring ratings')->click('.hiring-rating-link')
        ->assertSeeIn('#hiring-ratings', 'Candidate hiring ratings')->assertSeeIn('.hiring-reply', $reply)
        ->assertDontSee('Improvement recommendations')
        ->click('Overall rating history')->assertSeeIn('#hiring-ratings details', 'Each group includes 10')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
