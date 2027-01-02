<?php

use App\Enums\LinkType;
use App\Models\ApplicationSubmission;
use App\Models\Employer;
use App\Models\EmployerVerification;
use App\Models\HiringEvent;
use App\Models\JobListing;
use App\Models\User;
use App\Services\EmployerTrust;
use Carbon\CarbonImmutable;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2027-03-20 12:00 UTC'));
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Ridge Garage', 'created_at' => now()->subYears(2),
    ]);
    $this->position = fn (array $extra = []) => JobListing::factory()->remote()->published()->for($this->company)
        ->create($extra + ['link_type' => LinkType::OnSite, 'apply_url' => null]);
    $this->job = ($this->position)();
    $this->verify = fn () => EmployerVerification::forceCreate([
        'owner_id' => $this->owner->id, 'employer_id' => $this->company->id, 'business_name' => $this->company->name,
        'status' => 'approved', 'method' => 'manual', 'reviewed_at' => now()->subDay(), 'expires_at' => now()->subDay()->addYear(),
        'statement' => 'Private evidence', 'feedback' => 'Staff comment', 'email' => 'private@ridge.example',
    ]);
    $this->apply = fn (array $extra = []) => ApplicationSubmission::forceCreate($extra + [
        'job_listing_id' => $this->job->id, 'owner_id' => $this->owner->id, 'user_id' => User::factory()->create()->id,
        'company_name' => $this->company->name, 'job_title' => $this->job->title, 'created_at' => now()->subDays(12),
        'applicant' => ['name' => 'Secret applicant'],
    ]);
});

test('only current reviews display on the board, directory, event and detail pages without private evidence', function () {
    $event = HiringEvent::forceCreate(['title' => 'Service open house', 'slug' => 'service-open-house', 'employer_id' => $this->company->id,
        'owner_id' => $this->owner->id, 'format' => 'virtual', 'description' => 'Meet our team', 'instructions' => 'Register online',
        'timezone' => 'America/Chicago', 'starts_at' => now()->addWeek(), 'ends_at' => now()->addWeek()->addHour(),
        'published_at' => now(), 'accept_rsvps' => true, 'capacity' => 2]);
    $details = [$this->company->publicUrl(), $this->job->publicUrl(), $event->publicUrl()];
    $pages = [...$details, route('jobs.index'), route('companies.index'), route('events.index')];
    $this->get($details[0])->assertOk()->assertSee('Member since Mar 2025')->assertDontSee('Verified business');
    $case = ($this->verify)();
    $sibling = Employer::factory()->active()->for($this->owner)->create(['keep_careers_live' => true]);
    $this->get($sibling->publicUrl())->assertOk()->assertDontSee('Verified business');
    foreach ($pages as $url) {
        $response = $this->get($url)->assertOk()->assertSee('Verified business')
            ->assertDontSee('Private evidence')->assertDontSee('private@ridge.example')->assertDontSee('Staff comment')
            ->assertDontSee($this->owner->email)->assertDontSee('Usually responds within');
        if (in_array($url, $details)) {
            $response->assertSee('Member since Mar 2025')->assertSee('Reviewed Mar 19, 2027')
                ->assertSee('Valid until Mar 19, 2028')->assertSee(route('safety').'#employer-indicators');
        }
    }
    $case->forceFill(['expires_at' => now()])->save();
    foreach ($pages as $url) {
        $this->get($url)->assertOk()->assertDontSee('Verified business')->assertDontSee('Reviewed Mar 19, 2027');
    }
    $case->forceFill(['expires_at' => now()->addYear(), 'status' => 'revoked'])->save();
    $this->get($details[1])->assertOk()->assertDontSee('Verified business');
    $this->get(route('safety'))->assertOk()->assertSee('How employer indicators work');
});

test('confidential listings disclose neither company identity nor trust data', function () {
    ($this->verify)();
    $this->job->forceFill(['is_confidential' => true])->save();
    foreach ([$this->job->publicUrl(), route('jobs.index')] as $url) {
        $this->get($url)->assertOk()->assertSee('Confidential')->assertDontSee($this->company->name)
            ->assertDontSee('Verified business')->assertDontSee('Member since')->assertDontSee('Employer details');
    }
});

test('response windows require distinct applicants and include unanswered submissions in the denominator', function () {
    $at = now()->subDays(12);
    $first = ($this->apply)();
    $first->communications()->forceCreate(['kind' => 'question', 'created_at' => $at->addDay(), 'body' => 'Sensitive reply']);
    foreach (range(1, 7) as $i) {
        ($this->apply)(['invited_at' => $at->addHours(48)]);
    }
    ($this->apply)(['reviewed_at' => $at->addHour()]);
    $repeat = ($this->apply)(['user_id' => $first->user_id, 'job_listing_id' => ($this->position)()->id, 'rejected_at' => $at->addHour()]);
    $window = function () {
        $this->travelWithRedisCache(901);

        return EmployerTrust::forCompany($this->company)->responseWindow;
    };
    expect($window())->toBeNull();
    $repeat->forceFill(['withdrawn_at' => $at->addMinutes(30)])->save();
    $last = ($this->apply)(['created_at' => $at]);
    expect($window())->toBe('48 hours');
    $this->get($this->job->publicUrl())->assertOk()->assertSee('Usually responds within 48 hours')
        ->assertDontSee('Sensitive reply')->assertDontSee('Secret applicant');
    $this->get($this->company->publicUrl())->assertOk()->assertSee('Usually responds within 48 hours');
    ($this->apply)(['created_at' => now()->subDays(3)]);
    ($this->apply)(['created_at' => now()->subDays(98)]);
    ($this->apply)(['owner_id' => User::factory()->create()->id]);
    ($this->apply)(['company_name' => 'Confidential']);
    ($this->apply)(['job_listing_id' => ($this->position)(['is_confidential' => true])->id]);
    ($this->apply)(['job_listing_id' => ($this->position)(['link_type' => LinkType::Apply, 'apply_url' => 'https://carbizjobs.invalid/preview'])->id]);
    ($this->apply)(['job_listing_id' => ($this->position)(['link_type' => LinkType::Apply, 'apply_url' => 'https://example.org/apply'])->id]);
    expect($window())->toBe('48 hours');
    ($this->apply)();
    expect(EmployerTrust::forCompany($this->company)->responseWindow)->toBe('48 hours');
    expect($window())->toBeNull();
    $last->forceFill(['hired_at' => $at->addWeek()])->save();
    expect($window())->toBe('a week');
    $last->forceFill(['hired_at' => $at->addWeek()->addSecond()])->save();
    expect($window())->toBeNull();
});
