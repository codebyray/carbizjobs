<?php

use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\User;
use Database\Seeders\JobBoardSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->seed([JobBoardSeeder::class, RolesAndPermissionsSeeder::class]);
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($this->candidate);
    $this->prefs = route('candidate.recommendations.preferences');
    $this->feed = route('candidate.recommendations.index');
    $this->answers = [
        'experience_years' => '2', 'guaranteed_hours' => '35',
        'ase_certifications' => 'ASE a5, A6, L1', 'manufacturer_certifications' => 'Toyota Master, Never displayed',
        'vehicle_brands' => 'ford', 'specialties' => 'Electrical diagnostics',
        'compensation' => ['hourly', 'flat_rate'], 'schedule' => ['day', 'evening'],
        'weekends' => ['none'], 'benefits' => ['paid_training', 'tool_allowance'],
    ];
    $this->shop = [
        'title' => 'Older shop role', 'experience_years' => 2, 'guaranteed_hours' => 36,
        'ase_certifications' => ['A5', 'ASE A6'], 'preferred_ase_certifications' => ['L1', 'L2'],
        'manufacturer_certifications' => ['Toyota Master'], 'preferred_manufacturer_certifications' => ['Honda Master'],
        'vehicle_brands' => ['Ford', 'Kia'], 'specialties' => ['Electrical diagnostics'],
        'work_schedule' => 'day', 'weekends' => 'none', 'pay_basis' => 'flat_rate',
        'paid_training' => true, 'tool_allowance' => 600, 'published_at' => now()->subDays(5),
    ];
});

test('private answers are encrypted, editable and clearable without touching job alerts', function () {
    $alert = $this->candidate->jobAlerts()->create(['name' => 'Local roles', 'frequency' => 'daily', 'filters' => ['q' => 'test']]);
    $this->put($this->prefs, $this->answers)->assertSessionHasNoErrors()->assertRedirect($this->feed);
    $this->candidate->refresh();
    expect($this->candidate->recommendation_preferences['ase_certifications'])->toBe(['ASE a5', 'A6', 'L1'])
        ->and(DB::table('users')->where('id', $this->candidate->id)->value('recommendation_preferences'))->not->toContain('Never displayed');
    $this->get($this->prefs)->assertOk()->assertSee('Never displayed')->assertSee('value="none" checked', false);
    $this->put($this->prefs, ['experience_years' => '0'])->assertSessionHasNoErrors();
    expect($this->candidate->refresh()->recommendation_preferences)->toBe(['experience_years' => '0', 'use_history' => false]);
    $this->put($this->prefs, [])->assertSessionHasNoErrors();
    expect($this->candidate->refresh()->recommendation_preferences)->toBe(['use_history' => false])
        ->and($alert->fresh()->filters)->toBe(['q' => 'test']);
});

test('invalid details and invented options cannot affect a match', function () {
    $bad = ['ase_certifications' => 'A5, ASE a5', 'manufacturer_certifications' => [['bad']],
        'experience_years' => -1, 'guaranteed_hours' => 169, 'specialties' => ['<script>'],
        'vehicle_brands' => range(0, 20), 'schedule' => ['bad'], 'weekends' => ['unknown'],
        'benefits' => ['status'], 'compensation' => ['hourly', 'hourly']];
    $this->put($this->prefs, $bad)->assertSessionHasErrors(['ase_certifications', 'manufacturer_certifications',
        'experience_years', 'guaranteed_hours', 'specialties', 'vehicle_brands', 'schedule.0', 'weekends.0', 'benefits.0', 'compensation.1']);
    $large = array_map(fn ($i) => str_repeat('漢', 78).$i, range(1, 20));
    $this->put($this->prefs, array_fill_keys(['ase_certifications', 'manufacturer_certifications', 'specialties', 'vehicle_brands'], $large))
        ->assertSessionHasErrors('preferences');
    expect($this->candidate->fresh()->recommendation_preferences)->toBeNull();
});

test('automotive matches rank before the cutoff and explain only matching values across the board and dashboard', function () {
    $first = JobListing::factory()->published()->create($this->shop);
    JobListing::factory()->published()->count(14)->create(['work_schedule' => 'evening']);
    $this->put($this->prefs, $this->answers)->assertRedirect();
    $this->candidate->refresh();
    $this->get($this->feed)->assertOk()->assertViewHas('direct', fn ($jobs) => $jobs->count() === 12 && $jobs->first()->is($first))
        ->assertSee('Required ASE certifications (A5, ASE A6)')->assertSee('Preferred ASE certification (L1)')
        ->assertSee('Vehicle brand (Ford)')->assertSee('Specialty (Electrical diagnostics)')->assertSee('Flat rate')
        ->assertSee('36 guaranteed hours')->assertSee('Tool allowance')->assertSee('No weekends')->assertSee('Paid training')
        ->assertDontSee('Never displayed')->assertDontSee('Honda Master')->assertDontSeeText('L2');
    $this->get(route('dashboard'))->assertOk()->assertViewHas('preview', fn ($jobs) => $jobs->first()->is($first))
        ->assertSee('matching details');
    foreach ([$first->publicUrl(), route('jobs.index', ['q' => 'Older shop'])] as $url) {
        $this->get($url)->assertOk()->assertSee('Your job match')->assertSee('Preferred ASE certification (L1)')
            ->assertDontSee('Never displayed')->assertHeaderContains('Cache-Control', 'no-store');
    }
    $this->put(route('candidate.recommendations.dismiss', ['direct', $first->id]))->assertRedirect();
    $this->get($this->feed)->assertDontSee($first->title);
});

test('unmet requirements lower rank and name only the items to review while missing preferred credentials are neutral', function () {
    $gap = JobListing::factory()->published()->create(['title' => 'Review job', 'ase_certifications' => ['A5', 'A60'],
        'experience_years' => 3, 'preferred_ase_certifications' => ['B1'], 'published_at' => now()] + $this->shop);
    $good = JobListing::factory()->published()->create(['preferred_ase_certifications' => null] + $this->shop);
    $this->put($this->prefs, $this->answers);
    $this->candidate->refresh();
    $this->get($this->feed)->assertOk()->assertSeeInOrder([$good->title, $gap->title, 'Review requirements'])
        ->assertSee('Required ASE certifications (A60)')->assertSee('3+ years of experience')->assertDontSeeText('B1');
    $this->get($gap->publicUrl())->assertSee('Review requirements')->assertSee('What matches');
    $this->get($good->publicUrl())->assertDontSee('Review requirements');
});

test('empty values do not score and zero experience is explicit, with partner pay as the only partner signal', function () {
    $entry = JobListing::factory()->published()->create(['title' => 'Entry opportunity', 'experience_years' => 0, 'pay_basis' => null]);
    $unknown = JobListing::factory()->published()->create(['title' => 'Undisclosed', 'pay_basis' => null]);
    $partner = ExternalJob::factory()->for(JobSource::factory()->create(['is_enabled' => true]), 'source')
        ->create(['title' => 'Partner opportunity', 'pay_basis' => 'flat_rate']);
    $this->put($this->prefs, ['experience_years' => '0', 'benefits' => ['paid_training']]);
    $this->candidate->refresh();
    $this->get($this->feed)->assertSee('No experience required')->assertSee($entry->title)
        ->assertDontSee($unknown->title)->assertDontSee($partner->title);
    $this->get($unknown->publicUrl())->assertDontSee('Your job match');
    $this->put($this->prefs, ['compensation' => ['flat_rate'], 'benefits' => ['paid_training']]);
    $this->candidate->refresh();
    $this->get($this->feed)->assertSee($partner->title)->assertSee('1 matching detail')->assertSee('Flat rate');
    $this->get($partner->publicUrl())->assertOk()->assertSee('1 matching detail');
});

test('preferred credentials can improve ranking without triggering required filters or warnings', function () {
    $job = JobListing::factory()->published()->create(['title' => 'Optional credential', 'preferred_ase_certifications' => ['L1']]);
    $this->put($this->prefs, ['ase_certifications' => 'A5']);
    $this->get($job->publicUrl())->assertSee('Preferred ASE certifications')->assertDontSee('Review requirements');
    $this->put($this->prefs, ['ase_certifications' => 'ASE L1']);
    $this->get($this->feed)->assertSee('Preferred ASE certification (L1)');
    $this->get(route('jobs.index', ['q' => 'ASE L1']))->assertSee($job->title);
    $this->get(route('jobs.index', ['certifications' => 'ase']))->assertDontSee($job->title);
});

test('personal indicators never appear to other viewers or in a shared link', function () {
    $job = JobListing::factory()->published()->create($this->shop);
    foreach ([User::factory()->create()->assignRole('candidate'), User::factory()->unverified()->create()->assignRole('candidate'),
        User::factory()->create()->assignRole('employer')] as $other) {
        if (! $other->hasVerifiedEmail() || $other->hasRole('employer')) {
            $other->recommendation_preferences = ['vehicle_brands' => ['Ford']];
            $other->save();
        }
        $this->actingAs($other)->get($job->publicUrl())->assertOk()->assertDontSee('Your job match');
    }
    auth()->logout();
    $this->get(route('jobs.index'))->assertOk()->assertDontSee('Your job match');
});
