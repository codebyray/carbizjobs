<?php

use App\Models\OfferComparisonItem;
use App\Models\User;
use App\Services\OfferComparison;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->url = route('offers.compare');
    $this->outside = ['company' => 'My current shop', 'title' => 'Service advisor', 'basis' => 'hourly', 'amount' => '32.50',
        'hours' => 40, 'weeks' => 50, 'days' => 5, 'miles' => 20, 'minutes' => 48, 'per_mile' => '.35', 'parking' => 3,
        'benefit_value' => 4500, 'expenses' => 1200, 'bonus' => 1000, 'notes' => 'Ask about lifts', 'schedule' => 'Four weekdays and Saturday'];
});

test('outside comparisons belong only to the candidate and changes require a current revision', function () {
    $this->get($this->url)->assertRedirect();
    $this->actingAs($this->candidate)->get($this->url)->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')->assertHeader('Referrer-Policy', 'no-referrer');
    $this->postJson($this->url, $this->outside + ['user_id' => 999, 'job_offer_id' => 999])->assertRedirect($this->url);
    $item = OfferComparisonItem::sole();
    expect($item->user_id)->toBe($this->candidate->id)->and($item->job_offer_id)->toBeNull()
        ->and($item->getRawOriginal('details'))->not->toContain('My current shop', '32.50', 'Ask about lifts')
        ->and($item->toArray())->not->toHaveKey('details');
    $edit = route('offers.compare.edit', $item);
    $update = route('offers.compare.update', $item);
    $this->get($this->url)->assertOk()->assertSee('My current shop')->assertSee('Ask about lifts')
        ->assertSee('$66,000')->assertSee('$2,500')->assertSee('200.0 hours')->assertSee('$66,800')->assertSee('$30.36');
    $this->get($edit)->assertOk()->assertSee('Four weekdays and Saturday');
    $this->patchJson($update, ['revision' => 1, 'amount' => '35.50'] + $this->outside)->assertRedirect($this->url);
    $this->patchJson($update, ['revision' => 1] + $this->outside)->assertJsonValidationErrors('revision');
    $this->deleteJson($update, ['revision' => 1])->assertJsonValidationErrors('revision');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->url)->assertDontSee('Ask about lifts');
    $this->get($edit)->assertNotFound();
    $this->patchJson($update, ['revision' => 2] + $this->outside)->assertNotFound();
    $this->deleteJson($update, ['revision' => 2])->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->url)->assertForbidden();
    $this->postJson($this->url, $this->outside)->assertForbidden();
    $this->actingAs($this->candidate)->deleteJson($update, ['revision' => 2])->assertRedirect();
    $this->assertDatabaseCount('offer_comparison_items', 0);
});

test('validates inputs and limits a private comparison to three options', function () {
    $this->actingAs($this->candidate)->postJson($this->url, [
        'amount' => -1, 'hours' => 0, 'weeks' => 53, 'days' => 9, 'per_mile' => 101, 'bonus' => '3.999',
    ] + $this->outside)->assertJsonValidationErrors(['amount', 'hours', 'weeks', 'days', 'per_mile', 'bonus']);
    $this->postJson($this->url, ['basis' => 'commission', 'company' => 'First'] + $this->outside)->assertRedirect();
    $this->postJson($this->url, ['basis' => 'flat_rate', 'company' => 'Second'] + $this->outside)->assertRedirect();
    $this->postJson($this->url, $this->outside)->assertRedirect();
    $this->get($this->url)->assertOk()->assertSee('Enter commission')->assertSee('Enter flagged hours')->assertSee('3 of 3');
    $this->postJson($this->url, $this->outside)->assertJsonValidationErrors('offer');
    $this->assertDatabaseCount('offer_comparison_items', 3);
    $this->candidate->roles()->first()->revokePermissionTo('applications.own.update');
    $this->actingAs($this->candidate->fresh())->get($this->url)->assertOk()->assertDontSee('Edit estimates');
    $this->postJson($this->url, $this->outside)->assertForbidden();
});

test('annualizes automotive compensation and keeps unknown earnings separate from zero', function ($inputs, $expected) {
    $result = OfferComparison::estimate($inputs + ['amount' => '37.50', 'hours' => 40, 'weeks' => 50]);
    expect($result['gross'])->toBe($expected)->and($result['adjusted'])->toBe($expected);
})->with([
    'hourly' => [['basis' => 'hourly'], 7500000],
    'annual' => [['basis' => 'annual', 'amount' => '55000.75'], 5500075],
    'flat rate' => [['basis' => 'flat_rate', 'flagged' => 45], 8437500],
    'guaranteed floor' => [['basis' => 'flat_rate', 'flagged' => 20, 'guarantee' => 35], 6562500],
    'missing hours' => [['basis' => 'flat_rate'], null],
    'base plus commission' => [['basis' => 'base_plus_commission', 'amount' => 42000, 'commission' => 17000], 5900000],
    'commission only' => [['basis' => 'commission', 'commission' => 48000], 4800000],
    'no commission' => [['basis' => 'commission', 'commission' => 0], 0],
    'unknown commission' => [['basis' => 'base_plus_commission'], null],
]);
