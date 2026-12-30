<?php

use App\Enums\ListingStatus;
use App\Enums\NoticeTopic;
use App\Enums\UserStatus;
use App\Jobs\DeliverNotice;
use App\Models\CandidateProfile;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\User;
use App\Notifications\PortalNotice;
use App\Services\OnboardingReminders;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    Notification::fake();
    $this->freezeSecond();
    $this->due = ['onboarding_started_at' => now()->subDays(2)];
    $this->identity = ['handle' => 'alex-rivera', 'display_name' => 'Alex Rivera', 'revision' => 0];
});

test('saved progress links to the next field and can reach 100 percent privately', function () {
    $user = User::factory()->create($this->due)->assignRole('candidate');
    $edit = route('candidate.profile.edit');
    $this->actingAs($user)->get(route('dashboard'))->assertOk()->assertSee('0 of 5 complete')
        ->assertSee($edit.'#setup-identity')->assertSee('Welcome tour');
    $this->put($edit, $this->identity + ['intro' => 'I restore cars.'])->assertSessionHasNoErrors();
    $this->get(route('dashboard'))->assertOk()->assertSee('2 of 5 complete')->assertSee('40%')
        ->assertViewHas('setup', fn ($setup) => $setup->next === 'headline');
    $this->get($edit)->assertOk()->assertSee('id="setup-headline"', false)->assertSee('id="setup-target_roles"', false);
    $this->put($edit, [
        'revision' => 1, 'display_name' => 'Alex', 'headline' => 'Technician', 'intro' => 'I restore cars.',
        'specialties' => 'Classics', 'dream_job' => 'Shop lead',
    ])->assertSessionHasNoErrors();
    $this->get($edit)->assertSee('Profile checklist complete')->assertSee('100%');
    $this->get(route('dashboard'))->assertOk()->assertDontSee('Welcome tour');
    expect(CandidateProfile::sole()->visibility)->toBe('private')
        ->and(OnboardingReminders::next($user))->toBeNull();
});

test('hiding the guide persists for this account only and restoring respects notification preferences', function (string $role) {
    $user = User::factory()->create($this->due)->assignRole($role);
    $other = User::factory()->create()->assignRole($role);
    $route = route('dashboard.guide');
    $this->actingAs($user)->get(route('notifications.preferences'))->assertOk()->assertSee('Getting started reminders');
    $this->patch($route, ['hidden' => 'invalid'])->assertSessionHasErrors('hidden');
    $this->patch($route, ['hidden' => 1, 'user_id' => $other->id])->assertRedirect(route('dashboard'))->assertSessionHas('notice');
    $this->get(route('dashboard'))->assertOk()->assertSee('Show setup guide')->assertDontSee('Welcome tour');
    expect($other->refresh()->onboarding_dismissed_at)->toBeNull()
        ->and($user->refresh()->onboarding_dismissed_at)->not->toBeNull();
    $this->artisan('onboarding:remind')->expectsOutputToContain('0 new');
    $this->put(route('notifications.save'), ['channels' => ['onboarding' => ['inbox' => '1']]])->assertSessionHasNoErrors();
    $this->patch($route, ['hidden' => 0])->assertRedirect(route('dashboard'));
    $this->get(route('dashboard'))->assertSee('Welcome tour')->assertDontSee('Show setup guide');
    $this->artisan('onboarding:remind')->expectsOutputToContain('1 new');
    $notice = $user->notifications()->sole();
    expect($notice->mail_status)->toBeNull()->and((bool) $notice->inbox)->toBeTrue();
})->with(['candidate', 'employer']);

test('registration starts two distinct reminder windows with duplicate protection and no private content', function () {
    $this->post(route('register.store'), [
        'role' => 'candidate', 'name' => 'Alex Rivera', 'email' => 'alex@example.com',
        'password' => 'password', 'password_confirmation' => 'password',
    ])->assertSessionHasNoErrors();
    $user = User::sole();
    expect($user->onboarding_started_at->equalTo(now()))->toBeTrue();
    $user->markEmailAsVerified();
    $this->travel(47)->hours();
    $this->artisan('onboarding:remind')->expectsOutputToContain('0 new');
    $this->travel(1)->hours();
    $this->artisan('onboarding:remind --dry-run')->expectsOutputToContain('1 eligible');
    expect($user->notifications()->count())->toBe(0);
    $this->artisan('onboarding:remind')->expectsOutputToContain('1 new');
    $this->artisan('onboarding:remind')->expectsOutputToContain('0 new');
    $notice = $user->notifications()->sole();
    expect($notice->data['context'])->toBe(['day' => 2, 'step' => 'identity']);
    // Two days later the registration session has expired. Resume in a fresh session.
    $this->flushSession();
    $this->actingAs($user)->put(route('candidate.profile.save'), $this->identity)
        ->assertSessionHasNoErrors()->assertSessionHas('notice', 'Professional profile saved.');
    expect(OnboardingReminders::next($user)['step'])->toBe('headline');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped');
    $this->travel(5)->days();
    $this->artisan('onboarding:remind')->expectsOutputToContain('1 new');
    $second = $user->notifications()->whereKeyNot($notice->id)->sole();
    expect($second->data['context']['step'])->toBe('headline')
        ->and(json_encode($second->data))->not->toContain('Alex Rivera', 'alex-rivera');
    (new DeliverNotice($second->id))->handle();
    Notification::assertSentTo($user, PortalNotice::class, fn ($mail) => $mail->topic === NoticeTopic::Onboarding
        && $mail->toMail($user)->actionUrl === route('dashboard'));
    $this->travel(7)->days();
    $this->artisan('onboarding:remind')->expectsOutputToContain('0 new');
    expect($user->notifications()->count())->toBe(2);
});

test('only active verified new signups with reminders enabled can receive them', function () {
    foreach ([
        ['onboarding_started_at' => null], ['onboarding_started_at' => now()->subDays(8)],
        ['email_verified_at' => null], ['email' => 'preview@carbizjobs.invalid'],
        ['status' => UserStatus::Suspended], ['status' => UserStatus::Banned],
        ['notification_preferences' => ['onboarding' => ['inbox' => false, 'mail' => false]]],
    ] as $fields) {
        User::factory()->create($fields + $this->due)->assignRole('candidate');
    }
    $admin = User::factory()->create($this->due)->assignRole('admin');
    $this->actingAs($admin)->patch(route('dashboard.guide'), ['hidden' => 1])->assertForbidden();
    $this->artisan('onboarding:remind --dry-run')->expectsOutputToContain('0 eligible');
});

test('dismissed and expired reminders never leave the mail queue as sent', function () {
    $hidden = User::factory()->create($this->due)->assignRole('candidate');
    $late = User::factory()->create($this->due)->assignRole('employer');
    $this->artisan('onboarding:remind')->expectsOutputToContain('2 new');
    $this->actingAs($hidden)->patch(route('dashboard.guide'), ['hidden' => 1])->assertSessionHas('notice');
    $notice = $hidden->notifications()->sole();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped');

    $this->travel(2)->days();
    $notice = $late->notifications()->sole();
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped');
    Notification::assertNothingSent();
});

test('employers resume their listing and queued reminders stop on submission', function () {
    $owner = User::factory()->create($this->due)->assignRole('employer');
    expect(OnboardingReminders::next($owner)['step'])->toBe('company');
    $company = Employer::factory()->active()->for($owner)->create();
    expect(OnboardingReminders::next($owner)['step'])->toBe('listing');
    $job = JobListing::factory()->for($company)->remote()->create();
    $this->actingAs($owner)->get(route('dashboard'))->assertOk()->assertSee('50%')->assertSee('Preview draft')
        ->assertSee('Listing checklist')->assertSee(route('employer.listings.edit', $job).'#pay');
    $this->artisan('onboarding:remind')->expectsOutputToContain('1 new');
    $notice = $owner->notifications()->sole();
    expect($notice->data['context']['step'])->toBe('preview');
    $job->forceFill(['status' => ListingStatus::Pending])->save();
    $this->get(route('dashboard'))->assertSee('View submission')->assertDontSee('Listing checklist');
    (new DeliverNotice($notice->id))->handle();
    expect($notice->fresh()->mail_status)->toBe('skipped')->and(OnboardingReminders::next($owner))->toBeNull();
    $job->forceFill(['status' => ListingStatus::Rejected])->save();
    expect(OnboardingReminders::next($owner)['step'])->toBe('revise-listing');
    $job->forceFill(['first_published_at' => now()])->save();
    expect(OnboardingReminders::next($owner))->toBeNull();
});
