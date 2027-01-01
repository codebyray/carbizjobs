<?php

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;

test('the mobile embed builder previews live jobs and produces a working, customizable iframe', function () {
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Parts & Service']);
    JobListing::factory()->remote()->published()->for($company)->create();

    $this->actingAs($owner);
    $page = visit('/companies')->on()->mobile()->click('Embed jobs')
        ->assertSee('Live preview')->assertSee('Enable embedding')
        ->assertScript('document.querySelector("iframe").contentDocument?.body.innerText.includes("Automotive Technician")')
        ->select('layout', 'cards')->select('department', 'technicians')->select('size', '3')
        ->click('Enable embedding')->assertSee('Copy embed code')
        ->assertSelected('layout', 'cards')->assertSelected('size', '3')
        ->select('department', 'parts')->assertScript('document.querySelector("iframe").contentDocument?.body.innerText.includes("No matching openings")')
        ->select('department', 'technicians')
        ->assertScript('document.querySelector("textarea").value.includes("/embed/jobs/")')
        ->assertScript('document.querySelector("textarea").value.includes("layout=cards&amp;size=3")')
        ->assertScript('document.querySelector("textarea").value.includes("department=technicians")')
        ->assertScript('document.querySelector("iframe").contentDocument?.querySelector(".jobs.cards") !== null')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();

    $page->script('document.querySelector("iframe").replaceWith(new DOMParser().parseFromString(document.querySelector("textarea").value, "text/html").querySelector("iframe"))');
    $page->script('document.querySelector("iframe").loading = "eager"');
    $page->assertScript('document.querySelector("iframe").contentDocument?.querySelector(".job")?.href.includes("via=widget")')
        ->assertScript('document.querySelector("iframe").contentDocument.documentElement.scrollWidth <= document.querySelector("iframe").clientWidth')
        ->click('Disable embedding')->assertSeeIn('dialog[open]', 'Existing embed codes')
        ->click('dialog[open] .primary')->assertSee('Enable embedding')
        ->assertNoJavaScriptErrors();

    expect($company->refresh()->job_widget_id)->toBeNull();
});
