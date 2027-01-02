<?php

use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Models\User;
use Illuminate\Http\UploadedFile;

test('a shop without a domain can submit a manual verification on mobile', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->create(['user_id' => $owner->id, 'website' => null]);
    $this->actingAs($owner);

    $page = visit(route('employer.companies.index', absolute: false))->on()->mobile()
        ->click('Verify business')
        ->assertSeeIn('#company-verification[open]', $company->name)
        ->assertPathIs(route('employer.companies.index', absolute: false))
        ->assertSee('Request manual review')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('document.querySelector("details[open] form[enctype]").enctype === "multipart/form-data"');
    $page->fill('statement', 'I manage our shop at 25 Main Street.')
        ->check('consent')
        ->click('Request manual review')
        ->assertSeeIn('#admin-confirm-subject', 'manual review')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSeeIn('.portal-toast', 'Business verification submitted')
        ->assertSeeIn('#company-verification[open]', 'Withdraw request')
        ->click('[data-close-verification]')
        ->assertSeeIn('.managed-company', 'Verification pending')
        ->assertPathIs(route('employer.companies.index', absolute: false))
        ->assertNoJavaScriptErrors();

    expect($company->verifications()->sole()->status)->toBe('pending');
});

test('staff preview private evidence in a modal before approving on mobile', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $admin = User::factory()->create()->assignRole('admin');
    $company = Employer::factory()->active()->create(['user_id' => $owner->id]);
    $this->actingAs($owner)->post(route('employer.companies.verification.submit', $company), [
        'method' => 'manual', 'statement' => 'I am the owner of this shop.', 'consent' => 1,
        'file' => UploadedFile::fake()->image('record.png', 180, 200),
    ])->assertSessionHasNoErrors();
    $this->actingAs($admin);

    visit(route('admin.verifications.index', absolute: false))->on()->mobile()
        ->assertSee('Awaiting review')->assertDontSee('I am the owner')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.pm-review-row .primary')
        ->assertSeeIn('#credential-dialog[open]', 'I am the owner')
        ->assertScript('document.querySelector("#credential-dialog img")?.naturalWidth === 180')
        ->assertScript('document.querySelector("#credential-dialog").scrollWidth <= document.querySelector("#credential-dialog").clientWidth')
        ->check('checked')
        ->click('Approve')
        ->assertSeeIn('#admin-confirm-subject', 'one year')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSeeIn('.portal-toast', 'Business verification approved')
        ->assertSee('No requests in this view')
        ->assertNoJavaScriptErrors();

    expect(EmployerVerification::current()->sole()->employer_id)->toBe($company->id);
});

test('companies keep actions separate and verification stays on the selected card', function () {
    $owner = User::factory()->create()->assignRole('employer');
    foreach (['Apex Automotive', 'Blue Ridge Motors', 'Lakefront Automotive', 'Summit Motor Group'] as $name) {
        $company = Employer::factory()->active()->for($owner)->create(compact('name'));
    }
    $this->actingAs($owner);
    $card = '.managed-company[aria-labelledby="company-'.$company->id.'"]';
    $url = route('employer.companies.index', absolute: false);
    visit($url)->assertSeeIn($card, 'Summit Motor Group')
        ->assertScript('document.querySelectorAll(".managed-company footer [data-verify-business]").length === 4')
        ->click($card.' [data-verify-business]')
        ->assertSeeIn('#company-verification[open]', 'Summit Motor Group')
        ->assertPathIs($url)
        ->click('Manual review · No company domain required')
        ->fill('statement', 'We are a family-owned dealership in Denver.')
        ->check('consent')
        ->click('Request manual review')
        ->assertSeeIn('#admin-confirm-subject', 'Summit Motor Group')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSeeIn('#company-verification[open]', 'Withdraw request')
        ->click('[data-close-verification]')
        ->assertSeeIn($card, 'Verification pending')
        ->assertScript('Array.from(document.querySelectorAll("[data-verify-label]")).filter(label => label.innerText.trim() === "Verify business").length === 3')
        ->click($card.' [data-verify-business]')
        ->click('Withdraw request')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSeeIn('#company-verification[open] .pm-review-row', 'Withdrawn')
        ->click('[data-close-verification]')
        ->assertSeeIn($card, 'Verify business')
        ->assertPathIs($url)
        ->assertNoJavaScriptErrors();
});

test('a notification link opens the correct business verification dialog and email errors leave it open', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $business = Employer::factory()->active()->for($owner)->create(['name' => 'Apex Motors', 'website' => 'https://www.apex.example']);
    Employer::factory()->count(12)->active()->for($owner)->sequence(fn ($sequence) => ['name' => 'Ace Automotive '.$sequence->index])->create();
    $this->actingAs($owner);
    visit(route('employer.companies.verification', $business, absolute: false))
        ->assertSeeIn('#company-verification[open]', 'Apex Motors')
        ->assertPathIs(route('employer.companies.index', absolute: false))
        ->assertQueryStringHas('page', '2')
        ->assertSeeIn('.managed-company', 'Apex Motors')
        ->fill('email', 'person@wrong.example')
        ->click('Send verification code')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSeeIn('#company-verification .portal-toast', 'Use an email at your company website domain')
        ->fill('email', 'shop@apex.example')
        ->click('Send verification code')
        ->click('.account-dialog[aria-labelledby=admin-confirm-title] footer .primary')
        ->assertSeeIn('#company-verification[open]', '8-digit code sent to shop@apex.example')
        ->assertSeeIn('.portal-toast', 'A verification code was sent')
        ->assertNoJavaScriptErrors();
});
