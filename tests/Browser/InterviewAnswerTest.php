<?php

use App\Models\InterviewAnswer;
use App\Models\User;

test('a mobile candidate builds a STAR answer from a private accomplishment and reuses it in practice', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    visit('/interviews/answers')->on()->mobile()
        ->click('Add accomplishment')->fill('input[name=title]', 'Panel repair')
        ->select('select[name=competency]', 'technical')
        ->fill('textarea[name=action]', 'Aligned the panel.')->fill('textarea[name=result]', 'Consistent gaps.')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Save accomplishment')->assertSee('Accomplishment saved privately.')
        ->click('Build STAR answer')->assertValue('textarea[name=action]', 'Aligned the panel.')
        ->fill('input[name=title]', 'Quality checks')
        ->fill('textarea[name=situation]', 'Damaged fender.')->fill('textarea[name=task]', 'Restore fit.')
        ->press('Save STAR answer')->assertSee('STAR answer saved privately.')
        ->click('Read STAR answer')->assertSee('Restore fit.')
        ->assertScript('Array.from(document.querySelectorAll(".answer-filters select")).every(field => field.clientWidth > 200)')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('Interview practice →')->press('Start practice')
        ->fill('textarea[name=answer]', 'Repair story')->click('Use a saved example')
        ->assertVisible('.answer-picker select')
        ->select('.answer-picker select', 'STAR answer · Quality checks · Technical expertise')
        ->assertSee('Consistent gaps.')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->press('Append to answer')->press('Save draft')->assertSee('Practice draft saved.')
        ->assertValue('textarea[name=answer]', "Repair story\n\nDamaged fender.\n\nRestore fit.\n\nAligned the panel.\n\nConsistent gaps.")
        ->assertNoJavaScriptErrors();
    expect(InterviewAnswer::count())->toBe(2);
});
