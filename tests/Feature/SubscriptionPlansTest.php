<?php

use App\Models\AdminAuditEvent;
use App\Models\CandidateProfile;
use App\Models\CompanySubscription;
use App\Models\Employer;
use App\Models\HiringMember;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Services\CompanyEntitlements;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-01-04 14:00:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->pro = SubscriptionPlan::where('name', 'Pro')->sole();
    $this->grant = ['action' => 'grant', 'current' => 0, 'plan' => $this->pro->id, 'reason' => 'Private pilot invitation'];
    $this->url = route('admin.plans.assign', $this->company);
    $this->enforce = function () {
        PlatformSetting::findOrFail(1)->forceFill(['options' => ['enforce_plans' => true]])->save();
        request()->attributes->remove(PlatformSetting::class);
    };
});

test('companies default to Free with enforcement disabled and a private owner view', function () {
    $access = new CompanyEntitlements($this->company);
    expect($access->plan->is_free)->toBeTrue()
        ->and($access->enforced)->toBeFalse()
        ->and($access->allows('advanced_search'))->toBeTrue()
        ->and($access->allows('unknown'))->toBeFalse();
    $this->get(route('employer.plan'))->assertRedirect();
    $this->actingAs($this->owner)->get(route('employer.plan'))->assertOk()
        ->assertSee('Summit Motors')->assertSee('Free plan')->assertSee('Plan limits are off')
        ->assertSee('$29')->assertSee('$290')->assertSee('$790');
    $this->get(route('admin.plans.index'))->assertForbidden();
    $this->put($this->url, $this->grant)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get(route('employer.plan'))
        ->assertOk()->assertDontSee('Summit Motors');
    $this->get(route('employer.plan', ['company' => $this->company->id]))->assertNotFound();
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get(route('employer.plan'))->assertForbidden();
});

test('admins can price and configure plans with revision checks and protected Free defaults', function () {
    $url = route('admin.plans.index');
    $this->actingAs($this->admin)->get($url)->assertOk()->assertSee('Company access');
    $this->get(route('admin.plans.create'))->assertOk()->assertSee('New plan');
    $data = ['name' => 'Fleet', 'revision' => 0, 'monthly' => '59.75', 'annual' => '599.99', 'available' => 1,
        'monthly_contacts' => 45, 'team_seats' => 8, 'featured_credits' => 2, 'highlighted_credits' => 5, 'bump_credits' => 3,
        'advanced_search' => 1, 'advanced_analytics' => 1, 'bulk_actions' => 0, 'career_media' => 1];
    $this->post($url, ['monthly' => '1.289', 'team_seats' => -1] + $data)->assertSessionHasErrors(['monthly', 'team_seats']);
    $this->post($url, $data)->assertSessionHasNoErrors()->assertRedirect($url);
    $plan = SubscriptionPlan::whereName('Fleet')->sole();
    expect($plan->monthly_cents)->toBe(5975)->and($plan->price(true))->toBe('$599.99')
        ->and($plan->career_media)->toBeTrue()->and($plan->featured_credits)->toBe(2)->and($plan->is_free)->toBeFalse();
    $this->get(route('admin.plans.edit', $plan))->assertOk()->assertSee('59.75');
    $edit = route('admin.plans.update', $plan);
    $this->put($edit, ['revision' => 1, 'available' => 0] + $data)->assertSessionHasNoErrors();
    $this->put($edit, ['revision' => 1] + $data)->assertSessionHasErrors('revision');
    $this->put($this->url, ['plan' => $plan->id] + $this->grant)->assertSessionHasErrors('plan');
    $free = route('admin.plans.update', SubscriptionPlan::free());
    $this->put($free, ['revision' => 1] + $data)->assertSessionHasErrors(['monthly', 'annual']);
    $zero = ['revision' => 1, 'monthly' => '0.00', 'annual' => 0, 'name' => 'Free'] + $data;
    $this->put($free, ['available' => 0] + $zero)->assertSessionHasErrors('name');
    $this->put($free, $zero)->assertSessionHasNoErrors();
    expect(SubscriptionPlan::free()->monthly_contacts)->toBe(45)
        ->and(AdminAuditEvent::whereAction('plan-created')->sole()->subject->is($plan))->toBeTrue()
        ->and(AdminAuditEvent::whereAction('plan-updated')->count())->toBe(2);
    $this->actingAs($this->owner)->get(route('employer.plan'))->assertDontSee('Fleet');
});

test('complimentary grants require an approved company and expire after the inclusive UTC day', function () {
    ($this->enforce)();
    expect((new CompanyEntitlements($this->company))->allows('advanced_search'))->toBeFalse();
    $pending = Employer::factory()->for($this->owner)->create(['name' => 'Pending Dealer']);
    $this->actingAs($this->admin)->put(route('admin.plans.assign', $pending), $this->grant)->assertSessionHasErrors('company');
    $this->put($this->url, ['plan' => SubscriptionPlan::free()->id] + $this->grant)->assertSessionHasErrors('plan');
    $this->put($this->url, ['reason' => '', 'through' => '2027-01-03'] + $this->grant)->assertSessionHasErrors(['reason', 'through']);
    $this->get($this->url)->assertOk()->assertSee('Grant complimentary access');
    $this->put($this->url, ['through' => '2027-01-04'] + $this->grant)->assertSessionHasNoErrors()->assertRedirect($this->url);
    $this->get(route('admin.plans.companies', ['q' => 'Summit']))->assertOk()->assertSee('Summit Motors')->assertSee('Pro')->assertDontSee('Pending Dealer');
    $this->get($this->url)->assertOk()->assertSee('Return to Free');
    $this->pro->forceFill(['available' => false])->save();
    $this->travelTo(CarbonImmutable::parse('2027-01-04 23:59:59 UTC'));
    $access = new CompanyEntitlements($this->company);
    expect($access->allows('advanced_search'))->toBeTrue()->and($access->allows('bulk_actions'))->toBeFalse()
        ->and($access->subscription->granted_by)->toBe($this->admin->id);
    $this->actingAs($this->owner)->get(route('employer.plan', ['company' => $this->company->id]))->assertOk()
        ->assertSee('Pro plan')->assertSee('Jan 4, 2027')->assertDontSee($this->grant['reason']);
    $this->travelTo(CarbonImmutable::parse('2027-01-05 00:00:00 UTC'));
    expect((new CompanyEntitlements($this->company))->plan->is_free)->toBeTrue();
});

test('plan management and company access require distinct permissions even in the audit log', function () {
    $this->actingAs($this->admin)->put($this->url, $this->grant)->assertSessionHasNoErrors();
    $event = AdminAuditEvent::whereAction('plan-granted')->sole();
    $audit = route('admin.audit.show', $event);
    $this->get($audit)->assertOk()->assertSee($this->grant['reason']);
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'audit.view', 'subscriptions.manage']);
    $this->actingAs($staff)->get(route('admin.plans.index'))->assertOk()->assertDontSee('Company access');
    $this->get(route('admin.plans.companies'))->assertForbidden();
    $this->get($this->url)->assertForbidden();
    $this->put($this->url, $this->grant)->assertForbidden();
    $this->get($audit)->assertDontSee($this->grant['reason'])->assertDontSee('Summit Motors');
    $staff = User::factory()->create()->givePermissionTo(['admin.access', 'employers.view', 'settings.manage']);
    $this->actingAs($staff)->get(route('admin.plans.index'))->assertForbidden();
    $this->post(route('admin.plans.store'), [])->assertForbidden();
});

test('replacing and revoking grants protects against stale forms and preserves audit history', function () {
    $this->actingAs($this->admin)->put($this->url, ['through' => ''] + $this->grant)->assertSessionHasNoErrors();
    $first = CompanySubscription::sole();
    expect($first->ends_at)->toBeNull();
    $this->put($this->url, $this->grant)->assertSessionHasErrors('current');
    $this->put($this->url, ['current' => $first->id] + $this->grant)->assertSessionHasErrors('plan');
    $premium = SubscriptionPlan::whereName('Premium')->sole();
    $this->put($this->url, ['current' => $first->id, 'plan' => $premium->id] + $this->grant)->assertSessionHasNoErrors();
    expect($first->refresh()->revoked_at)->not->toBeNull()
        ->and((new CompanyEntitlements($this->company))->plan->is($premium))->toBeTrue();
    $revoke = ['action' => 'revoke', 'reason' => 'Pilot ended'];
    $this->put($this->url, ['current' => $first->id] + $revoke)->assertSessionHasErrors('current');
    $this->put($this->url, ['current' => CompanySubscription::current()->sole()->id] + $revoke)->assertSessionHasNoErrors();
    expect(CompanySubscription::current()->count())->toBe(0)
        ->and(CompanySubscription::count())->toBe(2)
        ->and(AdminAuditEvent::whereAction('plan-revoked')->sole()->comment)->toBe('Pilot ended')
        ->and(AdminAuditEvent::whereAction('plan-granted')->count())->toBe(2);
});

test('only successful contacts consume company usage and a new UTC month restores the allowance', function () {
    SubscriptionPlan::free()->forceFill(['monthly_contacts' => 1])->save();
    $send = function (string $handle, Employer $company) {
        $profile = CandidateProfile::whereHandle($handle)->first() ?? CandidateProfile::forceCreate(['handle' => $handle,
            'user_id' => User::factory()->create()->assignRole('candidate')->id, 'display_name' => 'Alex Rivera', 'headline' => 'Foreman',
            'intro' => 'Diesel mechanic', 'visibility' => 'employers', 'discoverable' => true, 'accepts_contact' => true,
        ]);

        return $this->actingAs($this->owner)->postJson(route('candidates.contact', $profile->handle), [
            'employer_id' => $company->id, 'introduction' => 'Your diesel experience is a great match for our service team.',
        ]);
    };
    $send('alex-one', $this->company)->assertCreated();
    ($this->enforce)();
    $send('alex-two', $this->company)->assertStatus(429)->assertJsonValidationErrors('limit');
    $second = Employer::factory()->active()->for($this->owner)->create();
    $send('alex-two', $second)->assertCreated();
    $this->actingAs($this->admin)->put($this->url, $this->grant)->assertSessionHasNoErrors();
    $send('alex-three', $this->company)->assertCreated();
    $send('alex-three', $this->company)->assertJsonValidationErrors('candidate');
    expect((new CompanyEntitlements($this->company))->contacts())->toBe(2);
    DB::table('company_contact_usage')->where('employer_id', $this->company->id)->delete();
    expect((new CompanyEntitlements($this->company))->contacts())->toBe(2);
    $this->travelTo(CarbonImmutable::parse('2027-02-01 00:00:00 UTC'));
    expect((new CompanyEntitlements($this->company))->contacts())->toBe(0);
    $send('alex-four', $this->company)->assertCreated();
});

test('invitations reserve seats and accepting checks the current limit without removing existing members', function () {
    ($this->enforce)();
    $first = User::factory()->create()->assignRole('employer');
    $second = User::factory()->create()->assignRole('employer');
    $invite = fn ($user) => $this->actingAs($this->owner)->post(route('employer.teams.invite', $this->company), ['email' => $user->email, 'role' => 'recruiter']);
    $invite($first)->assertSessionHasNoErrors();
    $invite($second)->assertSessionHasErrors('team');
    $member = HiringMember::sole();
    $accept = route('employer.teams.accept', $member);
    $this->actingAs($first)->post($accept)->assertSessionHasNoErrors();
    $this->get(route('employer.plan', ['company' => $this->company->id]))->assertNotFound();
    $this->actingAs($this->admin)->put($this->url, $this->grant)->assertSessionHasNoErrors();
    $invite($second)->assertSessionHasNoErrors();
    $this->actingAs($this->admin)->put($this->url, ['current' => CompanySubscription::sole()->id, 'action' => 'revoke', 'reason' => 'Pilot ended'])->assertSessionHasNoErrors();
    $this->actingAs($second)->post(route('employer.teams.accept', HiringMember::whereUserId($second->id)->sole()))->assertSessionHasErrors('team');
    expect($member->refresh()->accepted_at)->not->toBeNull();
    $this->travel(8)->days();
    expect((new CompanyEntitlements($this->company))->seats())->toBe(1);
});
