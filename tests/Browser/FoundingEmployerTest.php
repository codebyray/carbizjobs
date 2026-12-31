<?php

use App\Enums\NoticeTopic;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\FoundingEmployer;
use App\Models\User;
use App\Services\NoticeCenter;

beforeEach(function () {
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Sunrise Motors']);
});

test('a company owner can review and submit a founding application on a phone', function () {
    $this->actingAs($this->owner);
    $page = visit(route('employer.companies.index', absolute: false))->on()->mobile()
        ->assertSee('90 days of Pro')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Apply for founding membership')
        ->assertSeeIn('dialog[open]', 'Sunrise Motors');

    // Exercise the real background fetch while the confirmation dialog is open.
    NoticeCenter::send($this->owner, NoticeTopic::Companies, 'Company updated', 'Review your company.', 'employer.companies.index');
    $page->script('window.dispatchEvent(new Event("portal-inbox-sync"))');
    $page->assertSeeIn('[data-live-count]', '1')
        ->click('dialog[open] footer button.primary')
        ->assertPathIs(route('employer.companies.index', absolute: false))
        ->assertSeeIn('.portal-toast', 'Application submitted')
        ->assertSee('application under review')
        ->assertNoJavaScriptErrors();

    expect(FoundingEmployer::sole()->status)->toBe('pending');
});

test('administrators can confirm direct enrollment and record an internal revocation reason', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.founding.index', absolute: false))->on()->mobile()
        ->assertSee('Sunrise Motors')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Enroll company')
        ->assertSeeIn('dialog[open]', '90 days of Pro')
        ->click('dialog[open] footer button.primary')
        ->assertSeeIn('.portal-toast', 'Founding employer enrolled')
        ->assertSee('Pro ends')
        ->press('Revoke')
        ->assertSeeIn('dialog[open]', 'Internal reason')
        ->type('textarea[name="reason"]', 'Company requested removal')
        ->click('dialog[open] footer button.primary')
        ->assertSeeIn('.portal-toast', 'Founding membership revoked')
        ->assertNoJavaScriptErrors();

    expect(AdminAuditEvent::where('action', 'founding-revoke')->sole()->comment)->toBe('Company requested removal');
});
