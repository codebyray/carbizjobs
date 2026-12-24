<?php

use App\Models\Employer;
use App\Models\JobOrder;
use App\Models\PlanBilling;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-10 14:00:00 UTC'));
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->url = route('admin.analytics.subscriptions');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->pro = SubscriptionPlan::whereName('Pro')->sole();
    $this->company = Employer::factory()->active()->create(['name' => 'Summit Motors']);
    $this->bill = function (array $data = [], ?Employer $company = null) {
        $company ??= Employer::factory()->active()->create();

        return PlanBilling::forceCreate($data + [
            'employer_id' => $company->id, 'user_id' => $company->user_id,
            'reference' => (string) Str::uuid(), 'subscription_plan_id' => $this->pro->id, 'plan_name' => 'Pro',
            'interval' => 'month', 'amount_cents' => 2900, 'live' => false, 'status' => 'active',
            'checkout_expires_at' => now()->addHour(), 'created_at' => now()->subDay(), 'paid_until' => now()->addDays(20),
        ]);
    };
});

test('subscription reporting is limited to verified billing administrators with reporting access', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->url)->assertForbidden();
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($this->url)->assertRedirect();
    $this->actingAs($this->admin)->get(route('admin.analytics', ['days' => 90]))->assertSee($this->url.'?days=90');
    $this->get(route('admin.plans.index'))->assertSee($this->url);
    $this->get($this->url)->assertOk()->assertSee('Test billing')->assertSee('No billing issues to review')
        ->assertSee('No paid subscriptions')->assertViewHas('days', 30)->assertHeader('Referrer-Policy', 'no-referrer');
    $this->getJson($this->url.'?days=60&queue=invalid&page=0')->assertJsonValidationErrors(['days', 'queue', 'page']);
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo('subscriptions.manage');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
    $this->get(route('admin.analytics'))->assertDontSee($this->url);
    $role->givePermissionTo('subscriptions.manage')->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
    $this->get(route('admin.plans.index'))->assertDontSee($this->url);
});

test('recurring estimates use locked prices and round only after aggregating annual rates', function () {
    ($this->bill)(['amount_cents' => 2400], $this->company);
    foreach ([null, now()->addDay(), now()->addWeek()] as $cancel) {
        ($this->bill)(['interval' => 'year', 'amount_cents' => 29000, 'cancel_at' => $cancel]);
    }
    ($this->bill)(['live' => true, 'amount_cents' => 99999]);
    $this->pro->forceFill(['available' => false, 'monthly_cents' => 9900])->save();
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('$96.50')->assertSee('$1,158.00');
    expect($response->viewData('arr'))->toBe(115800)->and($response->viewData('endingArr'))->toBe(58000)
        ->and($response->viewData('queues'))->toBe(['attention' => 0, 'ending' => 2, 'renewing' => 2, 'checkout' => 0])
        ->and($response->viewData('plans')[$this->pro->id])->toMatchArray(['monthly' => 1, 'annual' => 3, 'arr' => 115800]);
});

test('adoption counts approved companies once with complimentary and paid access separated', function () {
    $grant = ['subscription_plan_id' => $this->pro->id, 'starts_at' => now()->subMonth()];
    $this->company->planGrants()->forceCreate($grant);
    $other = Employer::factory()->active()->create();
    $other->planGrants()->forceCreate($grant);
    ($this->bill)([], $other);
    Employer::factory()->active()->create()->planGrants()->forceCreate($grant + ['revoked_at' => now()]);
    Employer::factory()->active()->create()->planGrants()->forceCreate($grant + ['ends_at' => now()]);
    Employer::factory()->create();
    ($this->bill)(['status' => 'past_due']);
    $report = $this->actingAs($this->admin)->get($this->url)->assertOk();
    expect($report->viewData('adoption'))->toBe(['total' => 5, 'paid' => 1, 'complimentary' => 1, 'free' => 3])
        ->and($report->viewData('plans')[$this->pro->id]['grants'])->toBe(1)
        ->and($report->viewData('arr'))->toBe(34800);
});

test('review queues honor paid boundaries and keep company information behind its own permission', function () {
    $bill = ($this->bill)(['status' => 'past_due', 'customer_id' => 'cus_sensitive', 'subscription_id' => 'sub_sensitive'], $this->company);
    ($this->bill)(['cancel_at' => now()]);
    ($this->bill)(['paid_until' => now()]);
    ($this->bill)(['status' => 'checkout', 'paid_until' => null]);
    ($this->bill)(['status' => 'checkout', 'paid_until' => null, 'checkout_expires_at' => now()]);
    ($this->bill)(['status' => 'incomplete', 'paid_until' => null]);
    ($this->bill)(['status' => 'active', 'paid_until' => null]);
    $page = $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('Summit Motors')->assertSee('Payment overdue')->assertSee('1 overdue')
        ->assertSee(route('admin.plans.company', $this->company))->assertDontSee('cus_sensitive')->assertDontSee('sub_sensitive')
        ->assertDontSee($bill->reference)->assertDontSee($this->company->user->email);
    expect($page->viewData('queues'))->toBe(['attention' => 6, 'ending' => 0, 'renewing' => 0, 'checkout' => 1])
        ->and($page->viewData('arr'))->toBe(0);
    $this->get($this->url.'?queue=checkout')->assertOk()->assertSee('Checkout expires')->assertDontSee('Summit Motors');
    $this->admin->roles()->first()->revokePermissionTo('employers.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertOk()->assertDontSee('Summit Motors')
        ->assertDontSee(route('admin.plans.companies'))->assertViewHas('companies', fn ($value) => $value === null);
});

test('checkout cohorts, paid closures and credit usage respect UTC periods and exclude one-time sales', function (int $days) {
    $start = now()->startOfDay()->subDays($days - 1);
    $prior = $start->subDays($days);
    foreach ([$prior->subSecond(), $prior, $start->subSecond(), $start, now(), now()->addSecond()] as $i => $date) {
        ($this->bill)(['created_at' => $date, 'closed_at' => $date, 'status' => 'canceled', 'paid_until' => $date]);
        JobOrder::forceCreate([
            'credit_employer_id' => $this->company->id, 'credit_month' => $date->startOfMonth()->toDateString(),
            'credit_number' => $i + 1, 'amount_cents' => 0, 'type' => 'featured', 'created_at' => $date,
        ]);
    }
    JobOrder::forceCreate(['type' => 'featured', 'reference' => Str::uuid(), 'amount_cents' => 1900, 'paid_at' => now()]);
    ($this->bill)(['status' => 'expired', 'paid_until' => null, 'closed_at' => now()]);
    ($this->bill)(['status' => 'canceled', 'paid_until' => null, 'closed_at' => now()]);
    ($this->bill)(['status' => 'canceled', 'created_at' => $prior->subDay(), 'closed_at' => now()]);
    ($this->bill)(['live' => true]);
    $report = $this->actingAs($this->admin)->get($this->url.'?days='.$days)->assertOk();
    expect($report->viewData('activity'))->toBe([
        'Checkouts started' => [4, 2], 'Converted to paid' => [2, 2], 'Paid subscriptions ended' => [3, 2],
    ])->and($report->viewData('credits')['Featured'])->toBe([2, 2, 1])->and($report->viewData('arr'))->toBe(0);
})->with([7, 30, 90]);

test('company queues paginate in term order and preserve the current reporting window', function () {
    for ($i = 1; $i <= 11; $i++) {
        $company = Employer::factory()->active()->create(['name' => 'Company '.str_pad($i, 2, '0', STR_PAD_LEFT)]);
        ($this->bill)(['cancel_at' => now()->addDays($i)], $company);
    }
    $url = $this->url.'?days=7&queue=ending';
    $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Company 01')->assertDontSee('Company 11')
        ->assertSee('days=7&amp;queue=ending&amp;page=2#billing-queue', false);
    $this->get($url.'&page=2')->assertOk()->assertSee('Company 11')->assertDontSee('Company 01');
});
