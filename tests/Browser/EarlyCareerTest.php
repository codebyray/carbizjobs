<?php

use App\Models\User;

test('a student can save a mobile draft, preview training and remove the section', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    $page = visit('/professional-profile')->on()->mobile()->assertSee('Save private draft');
    // Pest's in-process HTTP server only parses URL-encoded forms. No file is submitted here.
    $textOnly = 'document.querySelector("#early-career").closest("form").removeAttribute("enctype")';
    $page->script($textOnly);
    $page
        ->fill('handle', 'riley-student')
        ->fill('display_name', 'Riley Park')
        ->fill('headline', 'Automotive service student')
        ->fill('intro', 'I enjoy diagnosing electrical problems.')
        ->select('career_stage', 'student')
        ->fill('school_name', 'Hidden Technical College')
        ->fill('training_program', 'Automotive technology')
        ->fill('graduation_month', '2029-05')
        ->fill('available_from', '2029-06')
        ->fill('practical_skills', 'Brake inspections, Tire balancing')
        ->fill('certifications_in_progress', 'ASE A5 Brakes')
        ->check('input[value="apprenticeship"]')
        ->check('input[value="school_breaks"]')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Save private draft')
        ->assertSee('Professional profile saved.')
        ->assertSelected('career_stage', 'student')
        ->assertChecked('input[value="school_breaks"]')
        ->click('Preview profile')
        ->assertSee('Training and goals')->assertSee('Brake inspections')
        ->assertSee('School breaks')->assertSee('Apprenticeship')->assertDontSee('Hidden Technical College')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertSee('May 2029')->assertSee('June 2029')
        ->click('Back to editor')->assertVisible('#early-career');
    $page->script($textOnly);
    $page
        ->select('career_stage', '')
        ->assertSee('Saving will remove your early career details')
        ->press('Save profile')
        ->assertSee('Professional profile saved.')
        ->click('Preview profile')
        ->assertDontSee('Training and goals')
        ->assertNoJavaScriptErrors();
});
