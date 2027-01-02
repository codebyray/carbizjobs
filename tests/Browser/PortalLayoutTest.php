<?php

use App\Enums\LinkType;
use App\Models\CandidateProfile;
use App\Models\ContactRequest;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

test('the job editor keeps the live checklist alongside the fields and highlights the current section', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    JobListing::factory()->remote()->published()->for($company)->create(['first_published_at' => now()]);
    $this->actingAs($owner);

    visit('/jobs/create')
        ->assertVisible('#quality[open] .quality-checks')
        ->assertScript('document.querySelector("#quality").getBoundingClientRect().left > document.querySelector("#details").getBoundingClientRect().right')
        ->assertSeeIn('.posting-steps [aria-current]', 'Job details')
        ->fill('summary', 'Work with our experienced team in a busy service center.')
        ->assertSeeIn('#quality .quality-ring', '10%')
        ->click('#quality a[href="#location"]')
        ->assertSeeIn('.posting-steps [aria-current]', 'Location')
        ->assertScript('document.querySelector("#location").getBoundingClientRect().top > document.querySelector(".posting-steps").getBoundingClientRect().bottom')
        ->click('.posting-steps a[href="#destination"]')
        ->assertSeeIn('.posting-steps [aria-current]', 'Applications')
        ->assertScript('document.querySelector("#quality").getBoundingClientRect().top > document.querySelector(".posting-steps").getBoundingClientRect().bottom')
        ->assertNoJavaScriptErrors();

    visit('/jobs/create')->on()->mobile()
        ->assertVisible('#quality:not([open])')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->click('.posting-steps a[href="#pay"]')
        ->assertSeeIn('.posting-steps [aria-current]', 'Pay')
        ->assertMissing('.posting-steps[data-stuck]')
        ->assertNoJavaScriptErrors();
});

test('the section bar darkens only while pinned and keeps the active tab blue', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create();
    JobListing::factory()->remote()->published()->for($company)->create(['first_published_at' => now()]);
    $this->actingAs($owner);

    $page = visit('/jobs/create')->assertVisible('.posting-steps [aria-current]');
    $normal = 'getComputedStyle(document.querySelector(".posting-steps")).backgroundColor === getComputedStyle(document.querySelector("#details")).backgroundColor';
    foreach (['light', 'dark'] as $theme) {
        $page->click('[data-test="appearance-menu-button"]')
            ->click('[data-flux-menu-radio][value="'.$theme.'"]')
            ->assertScript('document.documentElement.classList.contains("dark") === '.($theme === 'dark' ? 'true' : 'false'))
            ->assertScript('!document.querySelector("[data-flux-menu]:popover-open")')
            ->assertScript($normal);
        $page->script('window.scrollTo(0, 400)');
        $page->assertVisible('.posting-steps[data-stuck]')
            ->assertScript(<<<'JS'
                (() => {
                    const background = selector => getComputedStyle(document.querySelector(selector)).backgroundColor;
                    return background('.posting-steps') === background('.portal-sidebar')
                        && background('.posting-steps [aria-current]') === background('.setup-controls .em-btn.primary');
                })()
                JS);
        $page->script('window.scrollTo(0, 0)');
        $page->assertScript($normal)->assertMissing('.posting-steps[data-stuck]');
    }
    $page->assertNoJavaScriptErrors();
});

test('lower sidebar links retain the scroll position and open groups across portal pages', function () {
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $page = visit('/dashboard')->assertVisible('.portal-sidebar');
    $page->script('document.querySelectorAll(".portal-nav-section").forEach(section => section.open = true)');
    $selector = '.portal-sidebar a[href$="/sent-requests"]';
    $page->script("document.querySelector('$selector').scrollIntoView({block: 'center'})");
    $page->assertScript('document.querySelector(".portal-sidebar").scrollTop > 0');
    $top = $page->script('document.querySelector(".portal-sidebar").scrollTop');

    $page->click($selector)
        ->assertSeeIn('.em-heading h1', 'Sent requests')
        ->assertScript('Math.abs(document.querySelector(".portal-sidebar").scrollTop - '.$top.') < 3')
        ->assertScript('window.scrollY === 0')
        ->assertScript('!document.querySelector(".portal-nav-section:not([open])")')
        ->assertNoJavaScriptErrors();
});

test('sent request actions stay grouped with the correct candidate and job', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Northline Motors']);
    $job = JobListing::factory()->remote()->published()->for($company)->create([
        'title' => 'Parts Manager', 'link_type' => LinkType::OnSite, 'apply_url' => null,
    ]);
    $candidate = User::factory()->create()->assignRole('candidate');
    $profile = CandidateProfile::forceCreate([
        'user_id' => $candidate->id, 'display_name' => 'Casey Candidate', 'handle' => 'casey-candidate',
        'visibility' => 'employers', 'accepts_contact' => true, 'discoverable' => true,
    ]);
    $contact = ContactRequest::forceCreate([
        'candidate_profile_id' => $profile->id, 'sender_id' => $owner->id, 'employer_id' => $company->id,
        'job_listing_id' => $job->id, 'status' => 'accepted', 'responded_at' => now(),
        'introduction' => 'Would you like to chat about this opportunity?',
    ]);
    $this->actingAs($owner);
    $url = route('employer.contacts.index', ['status' => 'accepted'], false);
    visit($url)
        ->assertSeeIn('.em-tabs [aria-current]', 'Accepted')
        ->assertSeeIn('.em-heading', 'Endorsement requests')
        ->assertSeeIn('.sent-request', 'Northline Motors')
        ->assertSeeIn('.contact-job', 'Parts Manager')
        ->assertSeeIn('.contact-actions', 'Invite to apply')
        ->assertSeeIn('.contact-actions', 'Add to pipeline')
        ->assertScript('document.querySelector(".contact-actions").offsetHeight < 50')
        ->click('.contact-actions .primary')
        ->assertPathIs(route('messages.show', $contact->id, false))
        ->assertNoJavaScriptErrors();

    visit($url)->on()->mobile()
        ->assertSeeIn('.contact-actions', 'Open conversation')
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->assertNoJavaScriptErrors();
});

test('admin page actions align together and the active tab has a filled background', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.verifications.index', absolute: false))
        ->assertScript(<<<'JS'
            (() => {
                const [trust, audit] = [...document.querySelectorAll('.em-heading .em-btn')].map(el => el.getBoundingClientRect());
                return audit.left - trust.right < 20 && audit.top === trust.top;
            })()
            JS)
        ->assertScript('getComputedStyle(document.querySelector(".em-tabs [aria-current]")).backgroundColor !== getComputedStyle(document.querySelector(".em-tabs a:not([aria-current])")).backgroundColor')
        ->assertNoJavaScriptErrors();
});

test('analytics keep the current report on one row and preserve the period through More reports', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.analytics', ['days' => 7], false))
        ->assertVisible('.report-tabs summary')
        ->assertScript(<<<'JS'
            (() => {
                const bar = document.querySelector('.report-tabs');
                const tabs = [...bar.querySelectorAll(':scope > a')].filter(link => link.offsetWidth);
                return tabs.length > 1 && tabs.every(tab => tab.offsetTop === tabs[0].offsetTop)
                    && bar.scrollWidth <= bar.clientWidth;
            })()
            JS)
        ->click('.report-tabs summary')
        ->assertSeeIn('.report-options', 'Platform health')
        ->keys('.report-tabs summary', 'Escape')
        ->assertMissing('.report-tabs details[open]')
        ->click('.report-tabs summary')
        ->click('.report-options a[href*="analytics/health"]')
        ->assertQueryStringHas('days', '7')
        ->assertSeeIn('.report-tabs > a[aria-current]', 'Platform health')
        ->assertVisible('.report-tabs summary')
        ->assertNoJavaScriptErrors();
});

test('employer report links appear exactly once as the available width changes', function () {
    $owner = User::factory()->create()->assignRole('employer');
    Employer::factory()->active()->for($owner)->create();
    $this->actingAs($owner);

    $page = visit('/analytics/distribution')->assertVisible('.report-tabs > a[aria-current]');
    foreach ([1320, 1080, 850, 610, 360, 1320] as $width) {
        $page->script('document.querySelector(".report-tabs").style.maxWidth = "'.$width.'px"');
        $page->assertScript(<<<'JS'
            (() => {
                const bar = document.querySelector('.report-tabs');
                const menu = bar.querySelector('details');
                menu.open = true;
                const reports = [...bar.querySelectorAll(':scope > a')];
                const visible = [...bar.querySelectorAll('a')].filter(a => a.offsetWidth);
                const fits = bar.clientWidth > 1250;
                return visible.length === reports.length
                    && new Set(visible.map(a => a.href)).size === reports.length
                    && Boolean(menu.offsetWidth) === !fits
                    && bar.scrollWidth <= bar.clientWidth
                    && bar.querySelector(':scope > a[aria-current]').offsetWidth > 0;
            })()
            JS);
    }
    $page->assertNoJavaScriptErrors();
});

test('long analytics tabs reveal the active report on narrow screens', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.analytics.health', absolute: false))->on()->mobile()
        ->assertSeeIn('.report-tabs > a[aria-current]', 'Platform health')
        ->assertVisible('.report-tabs summary')
        ->click('.report-tabs summary')
        ->assertSeeIn('.report-options', 'Overview')
        ->assertScript(<<<'JS'
            (() => {
                const current = document.querySelector('.report-tabs > a[aria-current]').getBoundingClientRect();
                return current.left >= 0 && current.right <= window.innerWidth;
            })()
            JS)
        ->assertScript('document.documentElement.scrollWidth <= innerWidth')
        ->assertNoJavaScriptErrors();
});
