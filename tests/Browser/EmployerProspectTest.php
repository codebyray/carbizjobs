<?php

use App\Models\EmployerProspect;
use App\Models\User;
use App\Notifications\EarlyAccessInvite;
use Illuminate\Support\Facades\Notification;

test('staff can add a prospect, record a note and confirm an invitation on mobile', function () {
    Notification::fake();
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.prospects.index', absolute: false))->on()->mobile()
        ->press('Add prospect')
        ->fill('name', 'Northside Automotive')
        ->fill('email', 'hiring@example.org')
        ->press('Save prospect')
        ->assertSee('Northside Automotive')
        ->fill('body', 'Follow up about service technicians')
        ->press('Log activity')
        ->assertSee('Follow up about service technicians')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Send invitation')
        ->assertSeeIn('dialog[open]', 'hiring@example.org')
        ->click('dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Invitation queued')
        ->assertSee('Manage in Early access')
        ->assertNoJavaScriptErrors();
    expect(EmployerProspect::sole()->stage)->toBe('contacted');
    Notification::assertSentOnDemandOnce(EarlyAccessInvite::class);
});
