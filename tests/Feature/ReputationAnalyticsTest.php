<?php

use App\Enums\BusinessType;
use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\EmployerReputation;
use App\Models\ReputationImprovement;
use App\Models\User;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->publish = function (?User $owner = null, float $rating = 4, BusinessType $type = BusinessType::Repair) {
        $owner ??= User::factory()->create();
        $company = Employer::factory()->active()->for($owner)->create(['business_type' => $type, 'keep_careers_live' => true]);
        $summary = [
            'categories' => ['overall' => ['average' => 4, 'count' => 10], 'interview' => ['average' => $rating, 'count' => 10]],
            'distribution' => [1 => 0, 2 => 0, 3 => 0, 4 => 10, 5 => 0],
            'history' => [['average' => 4, 'from' => '2026-09', 'to' => '2026-10']],
        ];

        return EmployerReputation::forceCreate([
            'employer_id' => $company->id, 'owner_id' => $owner->id, 'business_name' => $company->name,
            'version' => Str::uuid()->toString(), 'totals' => [], 'published' => $summary,
        ]);
    };
    $this->profile = ($this->publish)($this->owner, 3);
    $this->company = $this->profile->company;
    $this->url = route('employer.analytics.reputation', ['company' => $this->company->id]);
    $this->report = route('admin.analytics.reputation');
    $this->store = route('employer.analytics.reputation.store', $this->company);
    $this->plan = ['category' => 'interview', 'snapshot' => $this->profile->snapshotKey(), 'plan' => 'Provide a written agenda before each interview.', 'target' => '3.5', 'review_on' => today()->addWeek()->toDateString()];
    $this->advance = function (int $overall, int $interview, float $score) {
        $summary = $this->profile->fresh()->published;
        $summary['categories']['interview'] = ['average' => $score, 'count' => $interview];
        $summary['categories']['overall']['count'] = $overall;
        $this->profile->forceFill(['pending' => $summary])->save();
        $this->actingAs($this->admin)->post(route('admin.companies.reputations.decide', $this->profile->id), [
            'action' => 'publish', 'version' => $this->profile->version,
        ])->assertSessionHasNoErrors();
        $this->profile->refresh();
    };
});

test('benchmarks require distinct other owners per category and prefer peers of the same business type', function () {
    $this->actingAs($this->owner);
    ($this->publish)($this->owner, 1);
    $operator = User::factory()->create();
    ($this->publish)($operator, 1);
    ($this->publish)($operator, 5);
    foreach ([2, 4, 5] as $rating) {
        ($this->publish)(null, $rating);
    }
    ($this->publish)()->forceFill(['on_hold' => true])->save();
    ($this->publish)()->company->forceFill(['keep_careers_live' => false])->save();
    ($this->publish)()->company->forceFill(['status' => EmployerStatus::Suspended])->save();
    $pending = ($this->publish)();
    $pending->forceFill(['pending' => $pending->published, 'published' => null])->save();
    $this->get($this->url)->assertOk()->assertViewHas('benchmarks', [])->assertSee('Too few peers');
    $peer = ($this->publish)(null, 2, BusinessType::Parts);
    $this->get($this->url)->assertSee('Platform-wide · 5 owners')->assertDontSee($peer->business_name)
        ->assertViewHas('benchmarks', fn ($rows) => $rows['interview']['median'] === 3.0);
    ($this->publish)(null, 5);
    $this->get($this->url)->assertSee('Auto repair & service · 5 owners')->assertSee('-1.0', false)
        ->assertViewHas('benchmarks', fn ($rows) => $rows['interview']['median'] === 4.0);
    $this->profile->forceFill(['published' => null])->save();
    $this->get($this->url)->assertSee('No published hiring ratings yet')->assertDontSee('Start improvement plan');
});

test('plans use approved baselines, follow category publications and freeze progress at completion', function () {
    $this->actingAs($this->owner)->post($this->store, ['baseline' => 5] + $this->plan)->assertSessionHasNoErrors();
    $plan = ReputationImprovement::sole();
    expect($plan->baseline)->toBe(3.0)
        ->and(DB::table('reputation_improvements')->value('plan'))->not->toContain($this->plan['plan']);
    $this->post($this->store, $this->plan)->assertSessionHasErrors('category');
    $this->get($this->url)->assertSee('Awaiting new approved ratings')->assertDontSee('Target met');
    ($this->advance)(20, 20, 3.6);
    ($this->advance)(30, 20, 3.6);
    expect($this->profile->previous_scores['interview']['count'])->toBe(10);
    $this->actingAs($this->owner)->get($this->url)->assertSee('Target met')->assertSee('Current 3.6 (+0.6)')->assertSee('10 additional ratings');
    $finish = route('employer.analytics.reputation.finish', [$this->company, $plan]);
    $this->patch($finish, ['status' => 'completed'])->assertSessionHasNoErrors();
    $this->patch($finish, ['status' => 'stopped'])->assertNotFound();
    ($this->advance)(40, 30, 3.1);
    $this->actingAs($this->owner)->get($this->url)->assertSee('Final 3.6 (+0.6)')->assertSee('Target met');
    $this->post($this->store, $this->plan)->assertSessionHasErrors('category');
    $this->actingAs($this->admin)->get($this->report)->assertOk()
        ->assertViewHas('trends', fn ($rows) => $rows['interview']['lower'] === 1)
        ->assertViewHas('current', fn ($counts) => $counts['Summaries published'] === 3 && $counts['Met target with new ratings'] === 1)
        ->assertDontSee($this->plan['plan'])->assertDontSee($this->company->name);
});

test('plans reject invalid goals and never infer a result from unchanged participation', function () {
    $this->actingAs($this->owner);
    foreach (['target' => 2.9, 'review_on' => today()->toDateString(), 'category' => 'accuracy', 'plan' => 'no'] as $key => $value) {
        $this->post($this->store, [$key => $value] + $this->plan)->assertSessionHasErrors($key);
    }
    $this->post($this->store, ['target' => 3] + $this->plan)->assertSessionHasNoErrors();
    $this->patch(route('employer.analytics.reputation.finish', [$this->company, ReputationImprovement::sole()]), ['status' => 'completed'])->assertSessionHasNoErrors();
    $this->get($this->url)->assertSee('No new scores at close')->assertDontSee('Target met');
    $this->travel(8)->days();
    $this->actingAs($this->admin)->get($this->report.'?days=7')->assertOk()
        ->assertViewHas('previous', fn ($counts) => $counts['Plans completed'] === 1 && $counts['Met target with new ratings'] === 0)
        ->assertViewHas('current', fn ($counts) => $counts['Plans completed'] === 0);
    $this->get($this->report.'?days=15')->assertSessionHasErrors('days');
});

test('ownership, identity, moderation and report permissions gate private analytics and plan mutations', function () {
    $this->actingAs($this->owner)->post($this->store, $this->plan)->assertSessionHasNoErrors();
    $finish = route('employer.analytics.reputation.finish', [$this->company, ReputationImprovement::sole()]);
    $this->get($this->report)->assertForbidden();
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->get($this->url)->assertNotFound();
    $this->get(route('employer.analytics.reputation'))->assertSee('No active companies');
    $this->post($this->store, $this->plan)->assertNotFound();
    $this->patch($finish, ['status' => 'completed'])->assertNotFound();
    $this->profile->forceFill(['on_hold' => true])->save();
    $this->actingAs($this->owner)->get($this->url)->assertDontSee($this->plan['plan'])->assertSee('No published hiring ratings yet');
    $this->patch($finish, ['status' => 'completed'])->assertNotFound();
    $this->actingAs($this->admin)->get($this->report)->assertViewHas('coverage', fn ($c) => $c['held'] === 1 && $c['profiles'] === 0);
    $this->profile->forceFill(['on_hold' => false])->save();
    $this->company->forceFill(['user_id' => $other->id])->save();
    $this->actingAs($other)->get($this->url)->assertDontSee($this->plan['plan']);
    $this->patch($finish, ['status' => 'completed'])->assertNotFound();
    expect(ReputationImprovement::sole()->status)->toBe('active');
});
