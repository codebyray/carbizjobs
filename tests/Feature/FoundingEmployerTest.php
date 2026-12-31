<?php

use App\Enums\EmployerStatus;
use App\Enums\NoticeTopic;
use App\Events\PortalChanged;
use App\Models\AdminAuditEvent;
use App\Models\CompanySubscription;
use App\Models\Employer;
use App\Models\FoundingEmployer;
use App\Models\JobListing;
use App\Models\PlanBilling;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\ZipCode;
use App\Notifications\PortalNotice;
use App\Services\CompanyEntitlements;
use App\Services\FoundingProgram;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

beforeEach(function () {
    Http::preventStrayRequests();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 14:30:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Hill Auto']);
    $this->apply = route('employer.companies.founding', $this->company);
    $this->decision = fn ($action, $company = null) => route('admin.founding.decide', [$company ?? $this->company, $action]);
    $this->index = route('admin.founding.index');
    $this->settings = function (array $changes) {
        $settings = PlatformSetting::findOrFail(1);
        $settings->options = $changes + $settings->options;
        $settings->save();
        request()->attributes->remove(PlatformSetting::class);
    };
});

test('founding submissions return to the companies page even with a live refresh as the previous URL', function () {
    $live = route('live.state', PortalChanged::channel($this->owner));
    $companies = route('employer.companies.index', ['page' => 2]);
    $this->actingAs($this->owner)->from($live)->post($this->apply, ['page' => 2])
        ->assertRedirect($companies)->assertSessionHas('notice', 'Application submitted for review.');
    $this->from($live)->post($this->apply, ['page' => 2])
        ->assertRedirect($companies)->assertSessionHasErrors('company');
    expect(FoundingEmployer::sole()->status)->toBe('pending');
});

test('owners apply once and approval grants 90 days of Pro with standard credits, notices and permanent recognition', function () {
    $this->get(route('employers'))->assertOk()->assertSee('50 of 50 places available');
    $this->actingAs($this->owner)->get(route('employer.companies.index'))->assertOk()->assertSee('Apply for founding membership');
    $this->post($this->apply)->assertSessionHasNoErrors()->assertSessionHas('notice');
    $this->post($this->apply)->assertSessionHasErrors('company');
    $this->get(route('employer.companies.index'))->assertSee('application under review');
    expect(FoundingEmployer::sole()->status)->toBe('pending')->and(CompanySubscription::count())->toBe(0);
    $notice = $this->admin->notifications()->where('topic', NoticeTopic::FoundingQueue)->sole();
    $message = new PortalNotice(NoticeTopic::FoundingQueue, $notice->data);
    expect($message->isActionable($this->admin))->toBeTrue();

    $this->actingAs($this->admin)->get($this->index.'?status=pending')->assertOk()->assertSee('Hill Auto')->assertSee('Approve');
    $this->patch(($this->decision)('approve'))->assertSessionHasNoErrors()->assertSessionHas('notice');
    $this->patch(($this->decision)('approve'))->assertSessionHasErrors('company');
    expect($message->isActionable($this->admin))->toBeFalse();
    $grant = CompanySubscription::sole();
    $access = new CompanyEntitlements($this->company);
    expect($access->plan->name)->toBe('Pro')
        ->and($grant->ends_at->equalTo(now()->addDays(90)))->toBeTrue()
        ->and($access->promotionCredits()['featured']['remaining'])->toBe(1)
        ->and($access->promotionCredits()['highlighted']['remaining'])->toBe(2)
        ->and($access->promotionCredits()['bump']['remaining'])->toBe(3)
        ->and($this->owner->notifications()->where('topic', NoticeTopic::Companies)->count())->toBe(1)
        ->and(PlanBilling::count())->toBe(0);
    $event = AdminAuditEvent::where('action', 'founding-approve')->sole();
    $this->get(route('admin.audit.show', $event))->assertOk()->assertSee('Founding application approved')->assertSee('Hill Auto');
    $this->actingAs($this->owner)->get(route('employer.plan'))->assertOk()->assertSee('Founding Employer')->assertSee('14:30 UTC');
    $this->travelTo($grant->ends_at->subSecond());
    expect((new CompanyEntitlements($this->company))->plan->name)->toBe('Pro');
    $this->travelTo($grant->ends_at);
    expect((new CompanyEntitlements($this->company))->plan->is_free)->toBeTrue()
        ->and(FoundingProgram::overview()['remaining'])->toBe(49);
    $this->get(route('employer.companies.index'))->assertSee('Your badge remains active');
    $this->actingAs($this->admin)->patch(($this->decision)('enroll'))->assertSessionHasErrors('company');
});

test('pending applications do not reserve places and admins cannot overbook by direct enrollment or approval', function () {
    ($this->settings)(['founding_limit' => 1]);
    $other = Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner)->post($this->apply)->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->patch(($this->decision)('enroll', $other))->assertSessionHasNoErrors();
    $this->patch(($this->decision)('approve'))->assertSessionHasErrors('company');
    $this->get($this->index)->assertSee('All places have been filled');
    $this->patch(($this->decision)('revoke', $other))->assertSessionHasErrors('reason');
    $this->patch(($this->decision)('revoke', $other), ['reason' => 'Owner requested removal'])->assertSessionHasNoErrors();
    expect(CompanySubscription::sole()->revoked_at)->not->toBeNull();
    $this->patch(($this->decision)('enroll', $other))->assertSessionHasErrors('company');
    $this->patch(($this->decision)('approve'))->assertSessionHasNoErrors();
    expect(FoundingEmployer::enrolledCount())->toBe(1)->and(CompanySubscription::current()->count())->toBe(1);
});

test('application and admin permissions are separate and the company must still be approved on decision', function () {
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->post($this->apply)->assertNotFound();
    $this->actingAs($this->owner)->get($this->index)->assertForbidden();
    $this->patch(($this->decision)('enroll'))->assertForbidden();
    $this->post($this->apply)->assertSessionHasNoErrors();
    $this->company->forceFill(['status' => EmployerStatus::Suspended])->save();
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'employers.view']);
    $this->actingAs($staff)->patch(($this->decision)('approve'))->assertForbidden();
    $this->actingAs($this->admin)->patch(($this->decision)('approve'))->assertSessionHasErrors('company');
    $this->patch(($this->decision)('decline'), ['reason' => 'Internal review note'])->assertSessionHasNoErrors();
    expect(FoundingEmployer::sole()->status)->toBe('declined')->and(CompanySubscription::count())->toBe(0)
        ->and(AdminAuditEvent::where('action', 'founding-decline')->sole()->comment)->toBe('Internal review note');
    $this->actingAs($this->owner)->get(route('employer.companies.index'))->assertSee('application declined')->assertDontSee('Internal review note');
});

test('pausing owner applications preserves admin enrollment and an unavailable Pro plan fails closed', function () {
    ($this->settings)(['founding_applications' => false]);
    $this->get(route('employers'))->assertDontSee('Help launch Car Business Jobs');
    $this->actingAs($this->owner)->post($this->apply)->assertSessionHasErrors('company');
    $this->actingAs($this->admin)->get($this->index.'?status=eligible')->assertOk()->assertSee('Enroll company');
    SubscriptionPlan::where('name', 'Pro')->update(['available' => false]);
    $this->patch(($this->decision)('enroll'))->assertSessionHasErrors('company');
    SubscriptionPlan::where('name', 'Pro')->update(['available' => true]);
    $this->patch(($this->decision)('enroll'))->assertSessionHasNoErrors();
    expect(FoundingEmployer::sole()->status)->toBe('active');
});

test('open checkouts, subscriptions and existing grants are never replaced', function (string $type) {
    $plan = SubscriptionPlan::where('name', 'Premium')->sole();
    if ($type === 'grant') {
        CompanySubscription::forceCreate(['employer_id' => $this->company->id, 'subscription_plan_id' => $plan->id, 'starts_at' => now()]);
    } else {
        PlanBilling::forceCreate([
            'employer_id' => $this->company->id, 'user_id' => $this->owner->id, 'reference' => Str::uuid(),
            'subscription_plan_id' => $plan->id, 'plan_name' => 'Premium', 'interval' => 'year', 'amount_cents' => 79000,
            'status' => $type, 'live' => false, 'paid_until' => now()->addYear(), 'checkout_expires_at' => now()->addHour(),
        ]);
    }
    $this->actingAs($this->owner)->post($this->apply)->assertSessionHasErrors('company');
    $this->actingAs($this->admin)->patch(($this->decision)('enroll'))->assertSessionHasErrors('company');
    expect(FoundingEmployer::count())->toBe(0)
        ->and(CompanySubscription::current()->count())->toBe($type === 'grant' ? 1 : 0)
        ->and(PlanBilling::whereNull('closed_at')->count())->toBe($type === 'grant' ? 0 : 1);
})->with(['grant', 'active', 'checkout']);

test('revoking recognition leaves a newer grant intact', function () {
    $this->actingAs($this->admin)->patch(($this->decision)('enroll'))->assertSessionHasNoErrors();
    $this->put(route('admin.plans.assign', $this->company), [
        'current' => CompanySubscription::sole()->id, 'plan' => SubscriptionPlan::where('name', 'Premium')->sole()->id,
        'action' => 'grant', 'reason' => 'Replacement plan',
    ])->assertSessionHasNoErrors();
    $this->patch(($this->decision)('revoke'), ['reason' => 'Member left'])->assertSessionHasNoErrors();
    expect((new CompanyEntitlements($this->company))->plan->name)->toBe('Premium');
});

test('company badges appear on named public jobs and never identify confidential listings', function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'city' => 'Moreno Valley', 'state_code' => 'CA', 'aliases' => '[]']);
    $named = JobListing::factory()->published()->for($this->company)->create();
    $private = JobListing::factory()->published()->for($this->company)->create(['title' => 'Private', 'is_confidential' => true]);
    $this->actingAs($this->admin)->patch(($this->decision)('enroll'))->assertSessionHasNoErrors();
    auth()->logout();
    foreach ([route('companies.index'), $this->company->publicUrl(), $named->publicUrl(), route('jobs.index')] as $url) {
        $this->get($url)->assertOk()->assertSee('Founding Employer');
    }
    $this->get($private->publicUrl())->assertOk()->assertDontSee('Founding Employer')->assertDontSee('Hill Auto');
    $this->actingAs($this->admin)->patch(($this->decision)('revoke'), ['reason' => 'Removed'])->assertSessionHasNoErrors();
    $this->get($named->publicUrl())->assertOk()->assertDontSee('Founding Employer');
});
