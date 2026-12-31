<?php

use App\Jobs\RefreshEmployerFeed;
use App\Models\Employer;
use App\Models\EmployerFeed;
use App\Models\User;
use Illuminate\Support\Facades\Queue;

test('a company owner can request a feed from a phone and see its review status', function () {
    $owner = User::factory()->create()->assignRole('employer');
    Employer::factory()->for($owner)->active()->create(['name' => 'Summit Motors']);
    $this->actingAs($owner);
    visit('/job-feeds')->on()->mobile()
        ->assertSee('Connect a feed')
        ->click('XML example')
        ->assertSee('service-advisor')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->select('format', 'xml')
        ->fill('url', 'https://feeds.example.com/jobs.xml')
        ->fill('application_host', 'careers.example.com')
        ->press('Submit for approval')
        ->assertSeeIn('dialog[open]', 'both domains')
        ->press('Cancel')
        ->press('Submit for approval')
        ->click('dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Feed submitted for approval')
        ->assertSee('Waiting for staff approval')
        ->assertSee('Import history')
        ->assertDontSee('Sync now')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();

    expect(EmployerFeed::sole()->format)->toBe('xml');
});

test('staff can approve a source from the employer feed queue', function () {
    Queue::fake();
    $company = Employer::factory()->for(User::factory()->create()->assignRole('employer'))->active()->create(['name' => 'Summit Motors']);
    $feed = EmployerFeed::forceCreate(['employer_id' => $company->id, 'format' => 'json', 'url' => 'https://feeds.example.com/jobs.json', 'application_host' => 'careers.example.com']);
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.employer-feeds.index', absolute: false))
        ->click('Summit Motors')
        ->assertSee('Source review')
        ->press('Approve feed')
        ->assertSeeIn('dialog[open]', 'Normal job review')
        ->click('dialog[open] footer .primary')
        ->assertSeeIn('.portal-toast', 'Feed approved')
        ->assertSee('Revoke approval')
        ->assertNoJavaScriptErrors();

    expect($feed->refresh()->status)->toBe('active');
    Queue::assertPushed(RefreshEmployerFeed::class);
});
