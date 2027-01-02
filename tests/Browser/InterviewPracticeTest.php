<?php

use App\Models\InterviewPractice;
use App\Models\User;

test('mobile candidates can rehearse a question, resume and delete their session', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/interviews')->on()->mobile()
        ->click('.em-heading a[href$="/interviews/practice"]')
        ->select('select[name=role]', 'automotive-technician')
        ->select('select[name=topic]', 'technical')
        ->press('Apply filters')->assertSee('intermittent no-start')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.practice-group .practice-item:first-of-type button')->assertSee('Question 1 of 1')
        ->click('Show coaching tip')->assertSee('capture evidence')
        ->fill('textarea[name=answer]', 'My diagnostic example')
        ->press('Save draft')->assertSee('Practice draft saved.')
        ->click('← Interview practice')->click('.practice-jump')->click('.practice-history')
        ->assertValue('textarea[name=answer]', 'My diagnostic example')
        ->click('input[value=building]')->fill('textarea[name=reflection]', 'Explain the result')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Finish practice')->assertSee('Practice complete')->assertSee('Explain the result')
        ->press('Delete session')->assertSeeIn('dialog[open]', 'Permanently delete')
        ->click('dialog[open] footer .primary')->assertSee('Practice session deleted.')
        ->assertNoJavaScriptErrors();
    expect(InterviewPractice::count())->toBe(0);
});

test('a candidate can start a mixed practice session with role-specific questions', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/interviews/practice?role=service-advisor')
        ->assertSee('Service Advisor')->assertSee('4 questions')
        ->press('Start practice')->assertSee('Question 1 of 4')
        ->click('input[value=ready]')->press('Save and continue')->assertSee('Question 2 of 4')
        ->assertNoJavaScriptErrors();
});

test('staff can publish a question and return it to draft on mobile', function () {
    $this->actingAs(User::factory()->create()->assignRole('admin'));
    visit(route('admin.interview-questions.index', absolute: false))->on()->mobile()
        ->click('New question')->select('role', 'service-advisor')->select('topic', 'conflict')
        ->fill('textarea[name=title]', 'How do you handle competing service priorities?')
        ->fill('textarea[name=guidance]', 'Give a concrete example.')
        ->select('published', '1')->press('Save question')->assertSee('Question published.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('article.practice-item:first-of-type a')->select('published', '0')
        ->press('Save question')->assertSee('Question saved as a draft.')
        ->assertNoJavaScriptErrors();
});
