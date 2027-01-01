<?php

use App\Jobs\SendJobAlert;
use App\Livewire\JobBoard;
use App\Models\ExternalJob;
use App\Models\JobAlert;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\User;
use App\Notifications\JobAlertMatches;
use App\Support\AutomotiveDetails;
use App\Support\JobSearch;
use Database\Seeders\JobBoardSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

beforeEach(function () {
    $this->freezeSecond();
    $this->seed([RolesAndPermissionsSeeder::class, JobBoardSeeder::class]);
    $this->shop = [
        'program_type' => 'trainee', 'title' => 'Shop technician', 'experience_years' => 2, 'guaranteed_hours' => 35,
        'ase_certifications' => ['A5', 'A6'], 'manufacturer_certifications' => ['Ford Senior Master'],
        'vehicle_brands' => ['Ford', 'Lincoln'], 'specialties' => ['Electrical diagnostics'],
        'work_schedule' => 'day', 'weekends' => 'none', 'pay_basis' => 'flat_rate',
        'paid_training' => true, 'tool_allowance' => 600, 'uniform_allowance' => 200,
        'sign_on_bonus' => 2000, 'certification_reimbursement' => true, 'relocation_assistance' => true,
    ];
    $this->filters = [
        'experience' => '2', 'hours' => '35', 'certifications' => 'ase,manufacturer',
        'compensation' => 'hourly,flat_rate', 'schedule' => 'day,evening', 'weekends' => 'none,occasional',
        'benefits' => 'paid_training,sign_on_bonus',
    ];
});

test('advanced filters compose with location and department counts, chips and both paginators', function () {
    $this->artisan('jobs:demo')->assertSuccessful();
    $filters = ['location' => 'Denver', 'benefits' => 'tool_allowance,paid_training', 'certifications' => 'ase'];
    foreach (['home', 'jobs.index', 'jobs.department'] as $route) {
        $this->get(route($route, ['department' => 'technicians'] + $filters))->assertOk()
            ->assertSee('1 job found')->assertSee('Featured jobs')->assertSee('Summit Motor Group')
            ->assertSee('Remove Tool allowance')->assertDontSee('Pacific Coast Auto');
    }
    Livewire::test(JobBoard::class)->call('setPage', 2, 'directPage')->call('setPage', 2, 'partnerPage')
        ->set('benefits', 'paid_training,tool_allowance')
        ->assertSet('paginators.directPage', 1)->assertSet('paginators.partnerPage', 1)
        ->assertViewHas('facets', fn ($facets) => $facets->counts['department']['technicians'] === 1
            && $facets->counts['states']['CO'] === 1 && $facets->counts['type']['full-time'] === 1)
        ->call('removeFilter', 'benefits', 'paid_training')->assertSet('benefits', 'tool_allowance')
        ->set('hours', '40')->assertSee('1 job found')->assertSee('Collision Repair Technician')
        ->set('certifications', 'ase')->assertSee('No jobs match')->call('clearFilters')
        ->assertSet('benefits', '')->assertSet('hours', '')->assertSee('17 jobs found');
});

test('sample detail fill only touches blank demo roles without refreshing their dates or changing prior answers', function () {
    $this->artisan('jobs:demo')->assertSuccessful();
    $detailer = JobListing::whereTitle('Automotive Detailer')->sole();
    $detailer->fill(array_fill_keys(AutomotiveDetails::FIELDS, null))->save();
    $technician = JobListing::whereTitle('Automotive Technician')->sole();
    $technician->update(['guaranteed_hours' => 39]);
    $this->travel(1)->day();
    $this->artisan('jobs:demo --details-only')->expectsOutputToContain('to 1 sample')->assertSuccessful();
    expect($detailer->fresh()->experience_years)->toBe(0)
        ->and($detailer->fresh()->updated_at->equalTo($detailer->updated_at))->toBeTrue()
        ->and($detailer->fresh()->expires_at->equalTo($detailer->expires_at))->toBeTrue()
        ->and($technician->refresh()->guaranteed_hours)->toBe(39);
    $this->artisan('jobs:demo --details-only')->expectsOutputToContain('to 0 sample')->assertSuccessful();
});

test('all specified certifications and incentives are required and shift options are alternatives', function () {
    JobListing::factory()->published()->create($this->shop);
    JobListing::factory()->published()->create(['title' => 'Missing benefit', 'paid_training' => false] + $this->shop);
    JobListing::factory()->published()->create(['title' => 'Missing credential', 'manufacturer_certifications' => null] + $this->shop);
    JobListing::factory()->published()->create(['title' => 'Evening opportunity', 'work_schedule' => 'evening',
        'pay_basis' => 'hourly', 'pay_min_cents' => 3400, 'weekends' => 'occasional'] + $this->shop);
    JobListing::factory()->published()->create(['title' => 'Too senior', 'experience_years' => 3] + $this->shop);
    JobListing::factory()->published()->create(['title' => 'Too few hours', 'guaranteed_hours' => 34] + $this->shop);
    JobListing::factory()->create(['title' => 'Private draft'] + $this->shop);
    $all = ['benefits' => 'tool_allowance,uniform_allowance,paid_training,certification_reimbursement,sign_on_bonus,relocation_assistance'] + $this->filters;
    $this->get(route('jobs.index', $all))->assertOk()->assertSee('2 jobs found')
        ->assertSee('Evening opportunity')->assertSee('Shop technician')->assertDontSee('Private draft');
    $this->get(route('home', ['pay' => 'hourly-30'] + $all))->assertOk()->assertSee('1 job found')
        ->assertSee('Evening opportunity')->assertDontSee('Shop technician');
    $this->get(route('home', ['weekends' => 'rotating'] + $all))->assertSee('No jobs match');
});

test('unknown requirements stay distinct from entry level and pay basis also works for imported partner jobs', function () {
    JobListing::factory()->published()->create(['experience_years' => 0, 'title' => 'First role']);
    JobListing::factory()->published()->create(['title' => 'Unspecified', 'pay_basis' => 'commission']);
    $source = JobSource::factory()->create(['is_enabled' => true]);
    ExternalJob::factory()->for($source, 'source')->create(['title' => 'Dealer partner', 'pay_basis' => 'commission']);
    Livewire::test(JobBoard::class)->set('experience', '0')->assertSee('1 job found')
        ->assertSee('Remove No experience required')->assertSee('First role')->assertDontSee('Dealer partner')
        ->call('removeFilter', 'experience', '0')->set('compensation', 'commission')
        ->assertSee('2 jobs found')->assertSee('Unspecified')->assertSee('Dealer partner')
        ->set('weekends', 'none')->assertSee('No jobs match');
});

test('keywords search public automotive lists with literal wildcard characters', function () {
    JobListing::factory()->published()->create($this->shop);
    JobListing::factory()->published()->create(['title' => 'Generic role', 'specialties' => ['Repairs']]);
    $this->get(route('jobs.index', ['q' => 'ASE a6 lincoln diagnostic senior']))->assertOk()
        ->assertSee('1 job found')->assertSee('Shop technician')->assertDontSee('Generic role');
    $this->get(route('jobs.index', ['q' => 'A_']))->assertSee('No jobs match');
});

test('an advanced alert uses the same selections for preview, delivery, edit and return links', function () {
    Notification::fake();
    $candidate = User::factory()->create()->assignRole('candidate');
    $filters = ['q' => 'Lincoln', 'department' => 'technicians', 'program' => 'trainee'] + $this->filters;
    $response = $this->actingAs($candidate)->get(JobSearch::url($filters))->assertOk();
    $link = str($response->getContent())->after('href="'.route('candidate.alerts.create').'?')->before('"')->toString();
    parse_str(html_entity_decode($link), $query);
    expect($query)->toEqual($filters);
    $this->get(route('candidate.alerts.create', $query))->assertOk()->assertSee('Advanced filters')
        ->assertSee('value="paid_training" checked', false);
    $input = ['benefits' => ['sign_on_bonus', 'paid_training']] + $filters;
    $this->post(route('candidate.alerts.store'), $input + ['name' => 'My roles', 'frequency' => 'instant'])->assertSessionHasNoErrors();
    $alert = JobAlert::sole();
    expect($alert->filters)->toEqual($filters);
    $this->post(route('candidate.alerts.store'), $filters + ['name' => 'Duplicate', 'frequency' => 'daily'])->assertSessionHasErrors('name');
    $this->travel(2)->seconds();
    JobListing::factory()->published()->create($this->shop);
    JobListing::factory()->published()->create(['title' => 'Night role', 'work_schedule' => 'night'] + $this->shop);
    $this->postJson(route('candidate.alerts.preview'), $input)->assertExactJson(['count' => 1]);
    $this->get(route('candidate.alerts.edit', $alert))->assertOk()->assertSee('value="sign_on_bonus" checked', false);
    $this->get(route('candidate.alerts.index'))->assertSee('ASE required')->assertSee('35+ guaranteed hours')
        ->assertSee(JobSearch::url($alert->filters));
    $this->travel(1)->minute();
    (new SendJobAlert($alert->id))->handle();
    $notification = Notification::sent($candidate, JobAlertMatches::class)->sole();
    expect(array_column($notification->matches, 'title'))->toBe(['Shop technician'])
        ->and($notification->summary)->toContain('Sign-on bonus', 'Flat rate');
    $this->put(route('candidate.alerts.update', $alert), ['name' => 'New starters', 'frequency' => 'instant', 'experience' => '0'])
        ->assertSessionHasNoErrors();
    expect($alert->refresh()->filters)->toBe(['experience' => '0']);
});

test('invalid advanced alert filters cannot silently widen the search', function () {
    $this->actingAs(User::factory()->create()->assignRole('candidate'));
    foreach (['experience' => '1,2', 'hours' => '-1', 'certifications' => 'unknown', 'schedule' => 'day,bad',
        'benefits' => ['is_confidential'], 'weekends' => ['bad'], 'compensation' => 'salary', 'program' => 'unknown'] as $key => $value) {
        $this->postJson(route('candidate.alerts.preview'), [$key => $value])->assertJsonValidationErrors($key);
    }
});
