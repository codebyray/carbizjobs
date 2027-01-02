<?php

use App\Models\PlatformSetting;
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
    ['admin', 'admin.interview-questions.index', 'Support'],
    ['admin', 'admin.orders.index', 'Billing'],
    ['admin', 'admin.audit.index', 'System'],
    ['admin', 'admin.announcements.index', 'System'],
    ['candidate', 'candidate.saved', 'Job search'],
    ['candidate', 'candidate.general.index', 'Applications'],
    ['candidate', 'candidate.interests.index', 'Applications'],
    ['candidate', 'candidate.hiring-feedback.index', 'Applications'],
    ['employer', 'employer.general.index', 'Recruiting'],
    ['employer', 'employer.interests.index', 'Recruiting'],
    ['candidate', 'candidate.skills-gap', 'Job search'],
    ['candidate', 'candidate.resumes.index', 'Profile & resumes'],
    ['candidate', 'candidate.letters.index', 'Profile & resumes'],
    ['candidate', 'candidate.resumes.match', 'Profile & resumes'],
    ['candidate', 'candidate.resumes.builder', 'Profile & resumes'],
    ['candidate', 'candidate.development.index', 'Profile & resumes'],
    ['candidate', 'candidate.actions.index', 'Applications'],
    ['candidate', 'candidate.insights.index', 'Applications'],
    ['candidate', 'candidate.applications.board', 'Applications'],
    ['candidate', 'candidate.applications.readiness', 'Applications'],
    ['candidate', 'interviews.index', 'Applications'],
    ['candidate', 'interviews.practice.index', 'Applications'],
    ['candidate', 'interviews.readiness', 'Applications'],
    ['candidate', 'interviews.answers.index', 'Applications'],
    ['employer', 'offers.index', 'Recruiting'],
    ['employer', 'hires.index', 'Recruiting'],
    ['candidate', 'hires.index', 'Applications'],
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

    foreach (['interviews.index', 'offers.index', 'hires.index', 'messages.index', 'candidate.saved', 'employer.pipeline.index'] as $route) {
        expect($nav->querySelectorAll('a[href="'.route($route).'"]')->length)->toBe(1);
    }

    expect($nav->querySelectorAll('details[open]')->length)->toBe(1);
});

test('mobile tabs follow the active workspace for a member with both roles', function () {
    $this->actingAs(User::factory()->create()->assignRole(['candidate', 'employer']));
    foreach (['interviews.index' => 'employer.applicants.index', 'candidate.saved' => 'candidate.submissions.index'] as $route => $tab) {
        $response = $this->get(route($route))->assertOk();
        $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
        $mobile = $page->querySelector('.portal-mobile');
        expect($mobile->querySelector('.portal-dock a[href="'.route($tab).'"]'))->not->toBeNull()
            ->and($mobile->querySelectorAll('[aria-current="page"]')->length)->toBe(1);
        foreach (['messages.index', 'candidate.saved', 'employer.pipeline.index', 'interviews.index'] as $link) {
            expect($mobile->querySelectorAll('a[href="'.route($link).'"]')->length)->toBe(1);
        }
    }
});

test('mobile shortcuts respect platform switches and revoked permissions', function () {
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['posting' => false, 'candidate_directory' => false]])->save();
    $user = User::factory()->create()->assignRole('employer');
    $user->roles()->first()->revokePermissionTo('applications.own.view');
    $response = $this->actingAs($user->fresh())->get(route('profile.edit'))->assertOk();
    $mobile = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR)->querySelector('.portal-mobile');
    expect($mobile->textContent)->toContain('Hiring shortcuts', 'Shortlists')
        ->not->toContain('Applicants', 'Pipeline', 'Post a job', 'Find candidates');
    $this->get(route('portal.shortcut', 'applications'))->assertRedirect(route('dashboard'));
});

test('mobile workspace navigation stays off public, administrator and unverified account pages', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'))
        ->get(route('home'))->assertOk()->assertDontSee('portal-dock');
    $this->actingAs(User::factory()->unverified()->create()->assignRole('employer'))
        ->get(route('profile.edit'))->assertOk()->assertDontSee('portal-dock');
    $this->actingAs(User::factory()->create()->assignRole(['admin', 'employer']))
        ->get(route('admin.dashboard'))->assertOk()->assertDontSee('portal-dock');
    $this->get(route('portal.shortcut', 'messages'))->assertRedirect(route('admin.dashboard'));
});

test('installed shortcuts use fixed app paths and resolve against the current signed-in member', function () {
    $shortcuts = $this->get(route('portal.manifest'))->assertOk()->json('shortcuts');
    expect(array_column($shortcuts, 'url'))->toBe(['/shortcuts/applications', '/shortcuts/messages', '/shortcuts/interviews']);
    foreach ($shortcuts as $shortcut) {
        $this->get('https://app.carbizjobs.test'.$shortcut['url'])->assertRedirect(route('login'));
    }
    foreach (['https://carbizjobs.test', 'https://admin.carbizjobs.test'] as $origin) {
        $this->get($origin.'/shortcuts/applications')->assertNotFound();
    }
    $this->get('https://app.carbizjobs.test/shortcuts/unknown')->assertNotFound();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('candidate'))
        ->get(route('portal.shortcut', 'messages'))->assertRedirect(route('verification.notice'));

    foreach (['candidate' => 'candidate.submissions.index', 'employer' => 'employer.applicants.index'] as $role => $destination) {
        $this->actingAs(User::factory()->create()->assignRole($role));
        $this->get(route('portal.manifest'))->assertJsonPath('shortcuts', $shortcuts);
        $this->get(route('portal.shortcut', 'applications'))->assertRedirect(route($destination));
        $this->get(route('portal.shortcut', 'messages'))->assertRedirect(route('messages.index'));
        $this->get(route('portal.shortcut', 'interviews'))->assertRedirect(route('interviews.index'));
    }
});
