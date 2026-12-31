<?php

use App\Models\OfferComparisonItem;
use App\Models\User;

beforeEach(function () {
    $this->person = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->person);
    foreach (['Summit Motors', 'Front Range Auto'] as $index => $company) {
        OfferComparisonItem::forceCreate([
            'user_id' => $this->person->id,
            'details' => [
                'company' => $company, 'title' => 'Service technician', 'schedule' => 'Monday to Friday',
                'basis' => $index ? 'annual' : 'hourly', 'amount' => $index ? 80500 : 35, 'hours' => 40,
                'days' => 5, 'minutes' => 40, 'miles' => 18, 'per_mile' => '0.45', 'benefits' => 'Paid training',
            ],
        ]);
    }
});

test('a candidate can add a flat rate option and remove it with confirmation', function () {
    visit('/offers')->click('Compare offers')->assertSee('Front Range Auto')
        ->click('Add outside job')->fill('company', 'Lakefront Automotive')->fill('title', 'Body technician')
        ->select('select[name=basis]', 'flat_rate')->assertSee('Expected flagged hours per week')
        ->fill('amount', '42.50')->fill('flagged', '45')->fill('notes', 'Ask about flag time')
        ->press('Add to comparison')->assertSee('3 of 3')->assertSee('$99,450')
        ->assertSee('Ask about flag time')
        ->click('[aria-label="Remove option 3"]')->assertSeeIn('dialog[open]', 'Remove option 3')
        ->click('dialog[open] footer .primary')->assertSee('Removed from your comparison.')
        ->assertDontSee('Lakefront Automotive')->assertNoJavaScriptErrors();
    expect(OfferComparisonItem::count())->toBe(2);
});

test('a candidate can switch columns and update private estimates on a phone', function () {
    visit('/offers/compare')->on()->mobile()->assertSee('Summit Motors')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('[aria-label="Show option 2"]')->assertScript('document.querySelector(".oc-scroll").scrollLeft > 0')
        ->click('.oc-table thead th:last-child a.primary')->assertSee('Edit estimates')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->fill('bonus', '4000')->press('Save estimates')->assertSee('$84,500')
        ->assertSee('Private comparison saved.')->assertNoJavaScriptErrors();
});
