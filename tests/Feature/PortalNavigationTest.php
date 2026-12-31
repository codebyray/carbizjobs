<?php

use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
});

test('portal navigation opens the current section and highlights its link', function (string $role, string $route, string $section) {
    $user = User::factory()->create()->assignRole($role);
    $response = $this->actingAs($user)->get(route($route))->assertOk();
    $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $nav = $page->querySelector('nav[aria-label="Main navigation"]');

    expect($nav->querySelectorAll('details[open]')->length)->toBe(1)
        ->and(trim($nav->querySelector('details[open] > summary')->textContent))->toBe($section)
        ->and($nav->querySelector('details[open] a[data-current]')->getAttribute('href'))->toBe(route($route))
        ->and($nav->querySelectorAll('a[data-current]')->length)->toBe(1);
})->with([
    ['admin', 'admin.companies.index', 'Job board'],
    ['admin', 'admin.roles.index', 'Users & access'],
    ['admin', 'admin.referrals.index', 'Users & access'],
    ['admin', 'admin.prospects.index', 'Users & access'],
    ['admin', 'admin.reports.index', 'Moderation'],
    ['admin', 'admin.help.index', 'Support'],
    ['admin', 'admin.orders.index', 'Billing'],
    ['admin', 'admin.audit.index', 'System'],
    ['candidate', 'candidate.saved', 'Job search'],
    ['candidate', 'candidate.skills-gap', 'Job search'],
    ['candidate', 'candidate.resumes.index', 'Profile & resumes'],
    ['candidate', 'candidate.development.index', 'Profile & resumes'],
    ['candidate', 'interviews.index', 'Applications'],
    ['employer', 'offers.index', 'Recruiting'],
    ['employer', 'employer.shortlists.index', 'Find candidates'],
    ['employer', 'employer.companies.index', 'Companies & teams'],
    ['employer', 'employer.orders.index', 'Billing'],
]);

test('limited administrators see only sections with permitted links', function () {
    $user = User::factory()->create()->givePermissionTo(['admin.access', 'users.view']);
    $response = $this->actingAs($user)->get(route('admin.dashboard'))->assertOk();
    $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $nav = $page->querySelector('nav[aria-label="Main navigation"]');

    expect($nav->querySelectorAll('details')->length)->toBe(1)
        ->and($nav->querySelectorAll('details a')->length)->toBe(1)
        ->and($nav->querySelector('details a')->getAttribute('href'))->toBe(route('admin.users.index'))
        ->and($nav->querySelector('a[href="'.route('horizon.index').'"]'))->toBeNull();
});

test('shared recruiting links appear once for accounts with both portal roles', function () {
    $user = User::factory()->create()->assignRole(['candidate', 'employer']);
    $response = $this->actingAs($user)->get(route('interviews.index'))->assertOk();
    $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $nav = $page->querySelector('nav[aria-label="Main navigation"]');

    foreach (['interviews.index', 'offers.index', 'messages.index', 'candidate.saved', 'employer.pipeline.index'] as $route) {
        expect($nav->querySelectorAll('a[href="'.route($route).'"]')->length)->toBe(1);
    }

    expect($nav->querySelectorAll('details[open]')->length)->toBe(1);
});
