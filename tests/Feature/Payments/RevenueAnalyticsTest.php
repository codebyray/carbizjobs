<?php

use App\Enums\PromotionType;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\ProviderMonth;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo('2026-12-21 14:00:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->url = route('admin.analytics.revenue');
    $this->employer = Employer::factory()->active()->create();
    $this->listing = fn (?Employer $company = null, array $data = []) => JobListing::factory()->published()
        ->for($company ?? $this->employer)->create($data + [
            'workplace' => 'remote', 'city' => null, 'state_code' => null, 'zip_code' => null,
            'published_at' => now()->subDays(4),
        ]);
    $this->job = ($this->listing)();
    $this->sale = function (array $data = [], ?JobListing $job = null) {
        $job ??= $this->job;

        return JobOrder::forceCreate($data + [
            'job_listing_id' => $job->id, 'user_id' => $job->employer->user_id,
            'reference' => (string) Str::uuid(), 'type' => PromotionType::Highlighted,
            'amount_cents' => 925, 'listing_published_at' => $job->published_at, 'paid_at' => now(),
        ]);
    };
});

test('revenue requires verification, admin access, reports and billing permissions', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    foreach (['candidate', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get($this->url)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($this->url)->assertRedirect();
    $this->actingAs($this->admin)->get(route('admin.analytics', ['days' => 7]))->assertSee($this->url.'?days=7');
    $this->get(route('admin.orders.index'))->assertSee($this->url);
    $this->get($this->url)->assertOk()->assertSee('Upgrade revenue')->assertSee('No paid upgrades')
        ->assertSee('No qualifying purchases')->assertViewHas('days', 30);
    $this->getJson($this->url.'?days=60')->assertJsonValidationErrors('days');
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo('subscriptions.manage');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
    $this->get(route('admin.analytics'))->assertOk()->assertDontSee($this->url);
    $role->givePermissionTo('subscriptions.manage')->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
    $this->get(route('admin.orders.index'))->assertOk()->assertDontSee($this->url);
});

test('the report uses paid order cents, handles partial and full refunds and never exposes payment details', function () {
    $order = ($this->sale)(['refunded_cents' => 101, 'payment_id' => 'pi_private']);
    ($this->sale)(['amount_cents' => 1900, 'type' => 'featured', 'refunded_cents' => 1900, 'refunded_at' => now()]);
    ($this->sale)(['amount_cents' => 500, 'type' => 'bump', 'review_reason' => 'Closed listing']);
    ($this->sale)(['paid_at' => null]);
    ($this->sale)(['paid_at' => null, 'cancelled_at' => now()]);
    ($this->sale)(['currency' => 'EUR']);
    ($this->sale)(['reference' => null]);
    ($this->sale)(['amount_cents' => 0]);
    ($this->sale)([], ($this->listing)(null, ['apply_url' => 'https://carbizjobs.invalid/sample']));
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk()
        ->assertDontSee($order->reference)->assertDontSee($order->user->email)->assertDontSee('pi_private')
        ->assertSee('$13.24')->assertSee('$20.01');
    $types = $response->viewData('types');
    expect($response->viewData('current'))->toBe(['orders' => 3, 'gross' => 3325, 'refunds' => 2001, 'net' => 1324])
        ->and($types['highlighted']['net'])->toBe(824)->and($types['featured']['net'])->toBe(0)
        ->and($types['bump']['net'])->toBe(500)
        ->and($response->viewData('buyers')['purchases'])->toBe(1)
        ->and($response->viewData('conversion')->listings)->toBe(1);
});

test('paid dates separate both UTC windows and exclude future payments', function (int $days) {
    $start = now()->startOfDay()->subDays($days - 1);
    $prior = $start->copy()->subDays($days);
    foreach ([$prior->copy()->subSecond(), $prior, $start->copy()->subSecond(), $start, now(), now()->addMinute()] as $index => $date) {
        ($this->sale)(['paid_at' => $date, 'amount_cents' => 100 + $index]);
    }
    $response = $this->actingAs($this->admin)->get($this->url.'?days='.$days)->assertOk()
        ->assertSee(route('admin.analytics', ['days' => $days]));
    expect($response->viewData('current')['gross'])->toBe(207)
        ->and($response->viewData('previous')['gross'])->toBe(203);
})->with([7, 30, 90]);

test('conversion uses distinct published jobs and employers including renewals and excludes older terms', function () {
    $second = ($this->listing)();
    $other = Employer::factory()->active()->create();
    $third = ($this->listing)($other);
    $renewed = ($this->listing)($other, ['published_at' => null, 'status' => 'archived']);
    DB::table('moderation_reviews')->insert([
        'job_listing_id' => $renewed->id, 'employer_id' => $other->id, 'previous_status' => 'pending',
        'status' => 'published', 'created_at' => now()->subDays(3),
    ]);
    $old = ($this->listing)(null, ['published_at' => now()->subDays(12)]);
    ($this->sale)();
    ($this->sale)(['type' => 'bump']);
    ($this->sale)(['listing_published_at' => now()->subDays(12)], $second);
    ($this->sale)(['refunded_cents' => 925], $third);
    ($this->sale)(['review_reason' => 'Pending review'], $renewed);
    ($this->sale)([], $old);
    $conversion = $this->actingAs($this->admin)->get($this->url.'?days=7')->assertOk()->assertSee('25.0%')->viewData('conversion');
    expect((array) $conversion)->toBe(['listings' => 4, 'upgraded' => 1, 'companies' => 2, 'paying' => 1]);
});

test('repeat purchases include earlier history and rank companies by retained spend independent of account', function () {
    $second = Employer::factory()->active()->for($this->employer->user)->create();
    $job = ($this->listing)($second);
    ($this->sale)(['paid_at' => now()->subYears(2)]);
    ($this->sale)(['amount_cents' => 3000, 'refunded_cents' => 2000]);
    ($this->sale)(['paid_at' => now()->subDays(60), 'refunded_at' => now()], $job);
    ($this->sale)([], $job);
    ($this->sale)([], $job);
    $buyers = $this->actingAs($this->admin)->get($this->url)->assertOk()->viewData('buyers');
    expect($buyers['companies'])->toBe(2)->and($buyers['purchases'])->toBe(3)->and($buyers['repeats'])->toBe(2)
        ->and($buyers['top']->pluck('name')->all())->toBe([$second->name, $this->employer->name])
        ->and($buyers['top']->pluck('net')->all())->toBe([1850, 1000]);
});

test('monthly totals restate the sale month, fill gaps and separate authorized partner statements', function () {
    $this->travelTo('2027-02-01 08:00:00 UTC');
    ($this->sale)(['paid_at' => '2026-02-28 23:59:59']);
    ($this->sale)(['paid_at' => '2026-03-01 00:00:00']);
    ($this->sale)(['paid_at' => '2027-01-31 23:59:59', 'refunded_at' => now()]);
    ProviderMonth::forProvider('partner', '2027-02-01')->forceFill(['revenue_cents' => 6666])->save();
    $response = $this->actingAs($this->admin)->get($this->url.'?days=7')->assertOk()->assertSee('$66.66');
    $months = $response->viewData('months');
    expect($months)->toHaveCount(12)->and($months[0]['label'])->toBe('Mar 2026')
        ->and($months[0]['gross'])->toBe(925)->and($months[1]['gross'])->toBe(0)
        ->and($months[10]['refunds'])->toBe(925)->and($months[11]['refunds'])->toBe(0)
        ->and($months[11]['partner'])->toBe(6666)->and($months[11]['gross'])->toBe(0)
        ->and($response->viewData('current')['net'])->toBe(0);
    $this->admin->roles()->first()->revokePermissionTo('settings.manage');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertOk()->assertDontSee('$66.66');
});

test('removed listings retain paid totals and missing companies are never combined into a buyer', function () {
    ($this->sale)(['job_listing_id' => null, 'user_id' => null]);
    ($this->sale)();
    $this->job->delete();
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk();
    expect($response->viewData('current')['gross'])->toBe(1850)
        ->and($response->viewData('buyers')['purchases'])->toBe(1);
});
