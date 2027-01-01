<?php

use App\Enums\ListingStatus;
use App\Models\AdminAuditEvent;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->url = route('admin.platform.edit');
    $this->settings = ['revision' => 1, 'founding_limit' => 50, 'referral_type' => 'highlighted', 'referral_days' => 30, 'referral_limit' => 5, 'highlighted_price' => '9.75', 'featured_price' => '19', 'bump_price' => '5', 'listing_days' => 45, 'highlighted_days' => 10, 'featured_days' => 7] + array_fill_keys(array_keys(PlatformSetting::SWITCHES), 1);
});

test('general platform changes preserve the social policy and cannot set it directly', function () {
    $this->actingAs($this->admin)->put(route('admin.platform.social.update', 'google'), [
        'revision' => 1, 'mode' => 'login',
    ])->assertSessionHasNoErrors();
    $this->put($this->url, ['revision' => 2, 'social_google' => 'paused'] + $this->settings)->assertSessionHas('notice');
    expect(PlatformSetting::find(1)->options)->toMatchArray(['social_google' => 'login', 'listing_days' => 45]);
});

test('only settings administrators can change allowlisted platform options and stale forms are rejected', function () {
    $this->actingAs($this->owner)->put($this->url, $this->settings)->assertForbidden();
    $this->actingAs($this->admin)->get($this->url)->assertOk()->assertSee('Platform settings')->assertSee('My profile')->assertDontSee('>Settings</', false);
    $this->put($this->url, ['listing_days' => 7] + $this->settings)->assertSessionHasErrors('highlighted_days');
    $this->put($this->url, ['stripe_secret' => 'discard'] + $this->settings)->assertSessionHas('notice');
    $this->put($this->url, $this->settings)->assertSessionHasErrors('revision');
    expect(PlatformSetting::find(1)->options)->not->toHaveKey('stripe_secret')
        ->and(AdminAuditEvent::where('action', 'platform-settings')->count())->toBe(1);
    $this->get(route('employers'))->assertSee('45 days')->assertSee('$9.75')->assertSee('10 days');
});

test('referral rewards accept only supported promotions and bounded limits', function () {
    $this->actingAs($this->admin)->get($this->url)->assertSee('Referral program');
    $this->put($this->url, ['referral_limit' => 0, 'referral_days' => 366, 'referral_type' => 'cash'] + $this->settings)
        ->assertSessionHasErrors(['referral_limit', 'referral_days', 'referral_type']);
    $this->put($this->url, ['referrals' => 0, 'referral_limit' => 3, 'referral_days' => 45, 'referral_type' => 'featured'] + $this->settings)
        ->assertSessionHasNoErrors();
    expect(PlatformSetting::option('referrals'))->toBeFalse()
        ->and(PlatformSetting::option('referral_type'))->toBe('featured')
        ->and(PlatformSetting::option('referral_days'))->toBe(45)
        ->and(PlatformSetting::option('referral_limit'))->toBe(3);
});

test('administrators can pause applications and change the founding cap without displacing members', function () {
    $this->actingAs($this->admin);
    foreach (Employer::factory()->count(2)->active()->for($this->owner)->create() as $company) {
        $this->patch(route('admin.founding.decide', [$company, 'enroll']))->assertSessionHasNoErrors();
    }

    $this->put($this->url, ['founding_limit' => 1] + $this->settings)->assertSessionHasErrors('founding_limit');
    $this->put($this->url, ['founding_limit' => 25, 'founding_applications' => 0] + $this->settings)->assertSessionHasNoErrors();
    expect(PlatformSetting::option('founding_limit'))->toBe(25)
        ->and(PlatformSetting::option('founding_applications'))->toBeFalse();
});

test('posting and registration controls apply on the server', function () {
    $job = JobListing::factory()->for(Employer::factory()->active()->for($this->owner))->create();
    $this->actingAs($this->admin)->put($this->url, ['posting' => 0, 'candidate_registration' => 0, 'paid_upgrades' => 0] + $this->settings)->assertSessionHas('notice');
    $this->actingAs($this->owner)->get(route('employer.listings.create'))->assertForbidden();
    $this->post(route('employer.listings.submit', $job))->assertForbidden();
    $this->get(route('employers'))->assertDontSee('Compare upgrades');
    auth()->logout();
    $this->post(route('register.store'), ['name' => 'Alex Doe', 'email' => 'alex@example.com', 'role' => 'candidate', 'password' => 'A-quality-password1', 'password_confirmation' => 'A-quality-password1'])->assertSessionHasErrors('role');
    $this->assertDatabaseMissing('users', ['email' => 'alex@example.com']);
});

test('optional job review still requires an approved company and applies the current listing term', function () {
    $this->freezeSecond();
    $company = Employer::factory()->active()->for($this->owner)->create();
    $job = JobListing::factory()->for($company)->create();
    $pending = JobListing::factory()->for(Employer::factory()->for($this->owner))->create();
    $expired = JobListing::factory()->published()->for($company)->create(['published_at' => now()->subDays(40)]);
    $this->actingAs($this->admin)->put($this->url, ['review_jobs' => 0, 'review_renewals' => 0] + $this->settings)->assertSessionHas('notice');
    $this->actingAs($this->owner)->post(route('employer.listings.submit', $job))->assertSessionHasNoErrors();
    $this->post(route('employer.listings.submit', $pending))->assertSessionHasNoErrors();
    $this->post(route('employer.listings.renew', $expired))->assertSessionHasNoErrors();
    expect($job->refresh()->status)->toBe(ListingStatus::Published)
        ->and($job->expires_at->eq(now()->addDays(45)))->toBeTrue()
        ->and($pending->refresh()->status)->toBe(ListingStatus::Pending)
        ->and($expired->refresh()->expires_at->eq(now()->addDays(45)))->toBeTrue();
});
