<?php

use App\Actions\ReviewSubmission;
use App\Enums\EmployerStatus;
use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Enums\PromotionType;
use App\Enums\UserStatus;
use App\Models\EarlyAccessInvitation;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\JobOrder;
use App\Models\JobPromotion;
use App\Models\PlatformSetting;
use App\Models\Referral;
use App\Models\ReferralLink;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Services\CompanyEntitlements;
use App\Services\ReferralProgram;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->travelTo('2027-01-30 15:00:00 UTC');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->owner = User::factory()->create(['email' => 'dealer@example.org'])->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'North Motors']);
    $this->link = ReferralLink::issue($this->owner, $this->company);
    $this->url = route('referrals.open', $this->link->code);
    $this->signup = [
        'name' => 'Private Signup', 'role' => 'employer', 'email' => 'new@example.org',
        'password' => 'password', 'password_confirmation' => 'password',
    ];
    $this->settings = function ($changes) {
        $settings = PlatformSetting::findOrFail(1);
        $settings->options = $changes + $settings->options;
        $settings->save();
        request()->attributes->remove(PlatformSetting::class);
    };
    $this->pending = function () {
        $owner = User::factory()->create()->assignRole('employer');
        $this->link->referrals()->forceCreate(['user_id' => $owner->id, 'status' => 'pending']);

        return Employer::factory()->active()->for($owner)->create();
    };
    $this->publish = function ($company) {
        $job = JobListing::factory()->remote()->for($company)->create(['status' => ListingStatus::Pending, 'submitted_at' => now()]);
        $this->actingAs($this->admin)->post(route('admin.listings.review', $job), [
            'action' => 'publish', 'version' => ReviewSubmission::version($company->fresh(), $job->fresh()),
        ])->assertSessionHasNoErrors()->assertRedirect();

        expect($job->refresh()->status)->toBe(ListingStatus::Published);

        return $job;
    };
});

test('verified members can create stable role links only for their own approved companies', function () {
    $url = route('referrals.index');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs($this->admin)->get($url)->assertForbidden();
    $this->actingAs($this->owner)->get($url)->assertOk()->assertSee($this->url)->assertSee('North Motors');
    $this->post($url, ['role' => 'candidate'])->assertForbidden();
    foreach ([Employer::factory()->for($this->owner)->create(), Employer::factory()->active()->create()] as $invalid) {
        $this->post($url, ['role' => 'employer', 'company' => $invalid->id])->assertNotFound();
    }
    $this->post($url, ['role' => 'employer', 'company' => $this->company->id])->assertSessionHas('notice');
    expect(ReferralLink::sole()->code)->toBe($this->link->code);
    $second = Employer::factory()->active()->for($this->owner)->create();
    $this->post($url, ['role' => 'employer', 'company' => $second->id])->assertRedirect($url);
    $this->assertDatabaseCount('referral_links', 2);
    $this->get(route('admin.referrals.index'))->assertForbidden();
    $this->actingAs(User::factory()->create()->givePermissionTo('admin.access'))->get(route('admin.referrals.index'))->assertForbidden();
});

test('candidate referrals count signups privately without creating financial incentives', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate)->post(route('referrals.store'), ['role' => 'candidate'])->assertSessionHas('notice');
    $link = ReferralLink::where('role', 'candidate')->sole();
    auth()->logout();
    $this->get(route('referrals.open', $link->code))->assertRedirect(route('register', ['role' => 'candidate']));
    $this->post(route('register.store'), ['role' => 'candidate'] + $this->signup)->assertSessionHasNoErrors();
    expect(Referral::sole()->status)->toBe('registered')->and(Referral::sole()->reward_type)->toBeNull();
    $this->flushSession();
    $this->actingAs($candidate)->get(route('referrals.index'))->assertOk()->assertSee('Signups')
        ->assertDontSee('Private Signup')->assertDontSee('new@example.org')->assertDontSee($this->link->code);
});

test('registration honors the first link and a verified employer earns once on first approval', function () {
    $this->get($this->url, ['Purpose' => 'prefetch']);
    $this->get($this->url, ['User-Agent' => 'Googlebot']);
    expect($this->link->refresh()->visits)->toBe(0);
    $this->get($this->url)->assertRedirect(route('register', ['role' => 'employer']));
    $this->get($this->url);
    $other = ReferralLink::issue($this->owner, Employer::factory()->active()->for($this->owner)->create());
    $this->get(route('referrals.open', $other->code));
    $this->get(route('register'))->assertSee('Join without referral credit');
    $this->post(route('register.store'), ['role' => 'employer'])->assertSessionHasErrors('email');
    $this->assertDatabaseCount('referrals', 0);
    $this->post(route('register.store'), $this->signup + ['referral_link_id' => $other->id])->assertSessionHasNoErrors()
        ->assertSessionMissing(ReferralProgram::SESSION);
    $new = User::whereEmail($this->signup['email'])->sole();
    $new->markEmailAsVerified();
    $this->flushSession();
    $company = Employer::factory()->active()->for($new)->create();
    expect($this->link->refresh()->visits)->toBe(1)->and($other->refresh()->visits)->toBe(0)
        ->and(Referral::sole()->status)->toBe('pending')->and(Referral::sole()->referral_link_id)->toBe($this->link->id);
    ($this->publish)($company);
    ($this->publish)(Employer::factory()->active()->for($new)->create());
    $reward = Referral::sole();
    expect($reward->status)->toBe('rewarded')->and($reward->employer_id)->toBe($company->id)
        ->and($reward->reward_type)->toBe(PromotionType::Highlighted)
        ->and($reward->expires_at->eq(now()->addDays(30)))->toBeTrue()
        ->and($this->owner->inbox()->sole()->data['route'])->toBe('referrals.index');
    $this->get(route('admin.referrals.index', ['role' => 'employer', 'status' => 'rewarded']))->assertOk()
        ->assertSee('North Motors')->assertSee('Reward issued')->assertDontSee('new@example.org')->assertDontSee($this->link->code);
    $this->getJson(route('admin.referrals.index', ['status' => 'any']))->assertJsonValidationErrors('status');
});

test('waitlist attribution survives a new session but never authorizes signup', function () {
    ($this->settings)(['employer_invite_only' => true]);
    $this->get($this->url)->assertRedirect(route('early-access', ['role' => 'employer']));
    $this->post(route('register.store'), $this->signup)->assertSessionHasErrors('role');
    $this->post(route('early-access.store'), $this->signup)->assertSessionHas('notice');
    $entry = EarlyAccessInvitation::sole();
    expect($entry->referral_link_id)->toBe($this->link->id);
    $this->flushSession();
    $this->get(route('invitations.open', $entry->issue(7)));
    $this->post(route('register.store'), $this->signup + ['invitation' => $entry->id])->assertSessionHasNoErrors();
    expect(Referral::sole()->referral_link_id)->toBe($this->link->id)->and($entry->refresh()->uses)->toBe(1);
});

test('invalid attribution never prevents a legitimate signup', function ($case) {
    $this->get($this->url);
    $input = $this->signup;
    match ($case) {
        'expired' => $this->travel(8)->days(),
        'wrong role' => $input['role'] = 'candidate',
        'opt out' => $input['skip_referral'] = 1,
        'suspended' => $this->owner->forceFill(['status' => UserStatus::Suspended])->save(),
        'paused' => ($this->settings)(['referrals' => false]),
    };
    $this->post(route('register.store'), $input)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('referrals', 0);
})->with(['expired', 'wrong role', 'opt out', 'suspended', 'paused']);

test('self referrals and loss of approval cannot generate a reward', function () {
    $this->get($this->url);
    $this->post(route('register.store'), ['email' => 'dealer+alias@example.org'] + $this->signup)->assertSessionHasNoErrors();
    expect(Referral::sole()->status)->toBe('blocked');
    $this->flushSession();
    $company = ($this->pending)();
    $this->company->forceFill(['status' => EmployerStatus::Suspended])->save();
    ($this->publish)($company);
    expect(Referral::where('status', 'blocked')->count())->toBe(2);
    $this->assertDatabaseCount('job_orders', 0);
});

test('automatic publication respects the configured cap and resets only in a new UTC month', function () {
    ($this->settings)(['review_jobs' => false, 'referral_type' => 'bump', 'referral_limit' => 1, 'referral_days' => 45]);
    $company = ($this->pending)();
    $job = JobListing::factory()->remote()->for($company)->create();
    $this->actingAs($company->user)->post(route('employer.listings.submit', $job))->assertSessionHasNoErrors();
    expect(Referral::sole()->reward_type)->toBe(PromotionType::Bump)->and(Referral::sole()->expires_at->eq(now()->addDays(45)))->toBeTrue();
    ($this->publish)(($this->pending)());
    $this->travel(2)->days();
    ($this->publish)(($this->pending)());
    expect(Referral::orderBy('id')->pluck('status')->all())->toBe(['rewarded', 'capped', 'rewarded']);
});

test('pausing referrals stops new attribution while preserving pending and earned rewards', function () {
    $recruit = ($this->pending)();
    ($this->settings)(['referrals' => false]);
    $this->get($this->url)->assertRedirect(route('home'));
    $this->actingAs($this->owner)->get(route('referrals.index'))->assertSee('New referrals are paused')->assertDontSee($this->link->code);
    $this->post(route('referrals.store'), ['role' => 'employer', 'company' => $this->company->id])->assertForbidden();
    ($this->publish)($recruit);
    expect(Referral::sole()->status)->toBe('rewarded');
});

test('expired credits are excluded at the boundary, even with a plan balance and a delayed receipt', function () {
    ($this->settings)(['referral_days' => 1]);
    ($this->publish)(($this->pending)());
    $referral = Referral::sole();
    $notice = new PortalNotice(NoticeTopic::Upgrades, $this->owner->inbox()->sole()->data);
    expect($notice->isActionable($this->owner, true))->toBeTrue();
    $this->company->planGrants()->forceCreate(['subscription_plan_id' => SubscriptionPlan::whereName('Pro')->sole()->id, 'starts_at' => now()]);
    $job = JobListing::factory()->remote()->published()->for($this->company)->create();
    $this->travelTo($referral->expires_at);
    expect($notice->isActionable($this->owner, true))->toBeFalse();
    $this->get(route('admin.referrals.index', ['status' => 'expired']))->assertOk()->assertSee('Highlighted · Expired');
    $this->actingAs($this->owner)->post(route('employer.orders.redeem', [$job, 'highlighted']), [
        'referral' => $referral->id, 'company' => $this->company->id, 'month' => now()->format('Y-m'),
        'published' => $job->published_at->timestamp, 'days' => 7, 'number' => 1,
    ])->assertSessionHasErrors('credit');
    $this->assertDatabaseCount('job_orders', 0);
    expect((new CompanyEntitlements($this->company))->promotionCredits()['highlighted']['remaining'])->toBe(2);
});

test('referral and monthly credits can be redeemed independently in the same month', function () {
    ($this->publish)(($this->pending)());
    $this->company->planGrants()->forceCreate(['subscription_plan_id' => SubscriptionPlan::whereName('Pro')->sole()->id, 'starts_at' => now()]);
    $this->actingAs($this->owner);
    foreach ([['referral' => Referral::sole()->id], ['number' => 1]] as $funding) {
        $job = JobListing::factory()->remote()->published()->for($this->company)->create();
        $this->post(route('employer.orders.redeem', [$job, 'highlighted']), $funding + [
            'company' => $this->company->id, 'month' => now()->format('Y-m'),
            'published' => $job->published_at->timestamp, 'days' => 7,
        ])->assertSessionHas('notice');
    }
    $access = new CompanyEntitlements($this->company);
    expect($access->promotionCredits()['highlighted']['remaining'])->toBe(1)
        ->and($access->referralCredits())->toBeEmpty()->and(JobOrder::count())->toBe(2);
    $this->actingAs($this->admin)->get(route('admin.referrals.index', ['status' => 'redeemed']))->assertOk()->assertSee('Highlighted · Redeemed');
});

test('referral credits survive month rollover and cannot be spent twice or against a different company or type', function () {
    ($this->publish)(($this->pending)());
    $reward = Referral::sole();
    $this->travel(2)->days();
    $this->actingAs($this->owner);
    $job = JobListing::factory()->remote()->published()->for($this->company)->create();
    $other = JobListing::factory()->remote()->published()->for(Employer::factory()->active()->for($this->owner))->create();
    $this->get(route('employer.plan', ['company' => $this->company->id]))->assertSee('Referral credits');
    $this->get(route('employer.listings.show', $job))->assertSee('Use referral credit')->assertSee('data-confirm=', false);
    $spend = fn ($listing, $type = 'highlighted') => $this->post(route('employer.orders.redeem', [$listing, $type]), [
        'referral' => $reward->id, 'company' => $listing->employer_id, 'month' => now()->format('Y-m'),
        'published' => $listing->published_at->timestamp, 'days' => 7,
    ]);
    $spend($other)->assertSessionHasErrors('credit');
    $spend($job, 'featured')->assertSessionHasErrors('credit');
    $spend($job)->assertSessionHas('notice');
    $spend($job)->assertSessionHasErrors('credit');
    expect(JobOrder::sole()->amount_cents)->toBe(0)->and(JobOrder::sole()->paid_at)->toBeNull()
        ->and(JobOrder::sole()->referral_id)->toBe($reward->id)->and(JobPromotion::active()->count())->toBe(1)
        ->and((new CompanyEntitlements($this->company))->promotionCredits()['highlighted']['used'])->toBe(0);
    $this->get(route('employer.listings.show', $job))->assertDontSee('Use referral credit');
});
