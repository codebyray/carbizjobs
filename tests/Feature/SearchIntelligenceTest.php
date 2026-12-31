<?php

use App\Livewire\JobBoard;
use App\Models\EmployerProspect;
use App\Models\ExternalJob;
use App\Models\JobListing;
use App\Models\JobSource;
use App\Models\User;
use Database\Seeders\JobBoardSeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo('2026-12-21 14:00:00 UTC');
    $this->seed([RolesAndPermissionsSeeder::class, JobBoardSeeder::class]);
    $this->admin = User::factory()->create()->assignRole('admin');
    $this->url = route('admin.analytics.search');
    $this->totals = fn () => DB::table('search_daily_totals');
    $this->day = function (array $values = []) {
        ($this->totals)()->insert($values + [
            'day' => now()->toDateString(), 'department' => '', 'category' => '',
            'state_code' => '', 'city' => '', 'searches' => 1, 'no_results' => 0, 'limited' => 0, 'matches' => 3,
        ]);
    };
});

test('search intelligence requires verified admins with reporting access but no billing permission', function () {
    $this->get($this->url)->assertRedirect(route('login'));
    foreach (['candidate', 'employer'] as $role) {
        $this->actingAs(User::factory()->create()->assignRole($role))->get($this->url)->assertForbidden();
    }
    $this->actingAs(User::factory()->unverified()->create()->assignRole('admin'))->get($this->url)->assertRedirect();
    $role = $this->admin->roles()->first();
    $role->revokePermissionTo('subscriptions.manage');
    $this->actingAs($this->admin->fresh())->get(route('admin.analytics', ['days' => 7]))->assertOk()
        ->assertSee($this->url.'?days=7')->assertDontSee(route('admin.analytics.revenue'));
    $this->get($this->url)->assertOk()->assertSee('Underserved markets')->assertViewHas('days', 30)
        ->assertViewHas('metrics', fn ($metrics) => $metrics['searches']['total'] === 0);
    $this->getJson($this->url.'?days=12')->assertJsonValidationErrors('days');
    $role->revokePermissionTo('reports.view');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertForbidden();
});

test('a filtered visit counts actual matching cards across pages and omits duplicates and unavailable jobs', function () {
    $place = ['zip_code' => '80202', 'city' => 'Denver', 'state_code' => 'CO'];
    $source = JobSource::factory()->create(['is_enabled' => true]);
    $jobs = JobListing::factory()->published()->count(11)->create($place);
    JobListing::factory()->create($place);
    ExternalJob::factory()->for($source, 'source')->create($place + ['deduplication_key' => $jobs->first()->deduplication_key]);
    ExternalJob::factory()->for($source, 'source')->create($place + ['title' => 'Distinct partner job']);
    $this->get(route('jobs.index', ['location' => '80202', 'radius' => '0']))->assertOk()->assertSee('12 jobs found');
    $this->assertDatabaseHas('search_daily_totals', [
        'state_code' => 'CO', 'city' => 'Denver', 'matches' => 12, 'searches' => 1, 'limited' => 0, 'no_results' => 0,
    ]);
});

test('featured results count once and sorting and pagination do not record searches', function () {
    $this->artisan('jobs:demo')->assertSuccessful();
    $board = Livewire::test(JobBoard::class)->set('department', 'service,technicians')
        ->assertSee('6 jobs found')->set('sort', 'oldest')->call('setPage', 2, 'directPage')->call('$refresh');
    expect(($this->totals)()->numericAggregate('sum', ['searches']))->toBe(1)->and(($this->totals)()->numericAggregate('sum', ['matches']))->toBe(6);
    $board->set('type', 'contract')->assertSee('1 job found')->call('clearFilters');
    expect(($this->totals)()->numericAggregate('sum', ['searches']))->toBe(2)->and(($this->totals)()->numericAggregate('sum', ['limited']))->toBe(1);
});

test('submitted searches roll up atomically without storing raw text, ZIP codes or visitor details', function () {
    $candidate = User::factory()->create()->assignRole('candidate');
    $this->actingAs($candidate);
    $board = Livewire::test(JobBoard::class)->set('keywords', 'owner@example.com')->set('location', '80202');
    $this->assertDatabaseCount('search_daily_totals', 0);
    $board->call('search')->assertSee('No jobs match')->call('search');
    expect(($this->totals)()->numericAggregate('sum', ['searches']))->toBe(1);
    $board->set('keywords', 'private phone 202-555-0198')->call('search');
    $this->travelWithRedisCache(360);
    $board->call('search');
    $row = (array) ($this->totals)()->sole();
    expect($row)->toEqual([
        'day' => '2026-12-21', 'department' => '', 'category' => '', 'state_code' => 'CO', 'city' => 'Denver',
        'searches' => 3, 'no_results' => 3, 'limited' => 0, 'matches' => 0,
    ])->and($candidate->fresh()->recommendation_searches)->toBeNull();
});

test('only validated topics and unambiguous directory locations reach the counters', function () {
    $this->get(route('jobs.index', ['q' => 'Diesel Mechanic', 'location' => 'Shamong NJ', 'radius' => 0]))->assertOk();
    $this->assertDatabaseHas('search_daily_totals', [
        'category' => 'Diesel Technician', 'department' => 'Technicians', 'state_code' => 'NJ', 'city' => 'Southampton',
    ]);
    $this->get(route('jobs.department', 'sales'))->assertOk();
    $this->assertDatabaseHas('search_daily_totals', ['department' => 'Sales', 'category' => '']);
    $this->followingRedirects()->get(route('home', ['category' => 'service-advisor', 'states' => 'CO', 'q' => 'technician']))->assertOk();
    $this->assertDatabaseHas('search_daily_totals', ['category' => 'Service Advisor', 'department' => 'Service', 'state_code' => 'CO']);
    $this->get(route('jobs.index', ['location' => '123 private street, XX', 'category' => 'invented']))->assertOk();
    $this->get(route('jobs.index', ['location' => 'Springfield']))->assertOk();
    $this->assertDatabaseHas('search_daily_totals', [
        'department' => '', 'category' => '', 'state_code' => '', 'city' => '', 'searches' => 2,
    ]);
    $this->get(route('jobs.index', ['location' => 'Colorado']))->assertOk();
    $this->assertDatabaseHas('search_daily_totals', ['state_code' => 'CO', 'city' => '']);
});

test('empty browsing, page links, crawlers, prefetch, admin previews and invalid filters are ignored', function () {
    $this->get(route('home'))->assertOk();
    $this->get(route('jobs.index', ['sort' => 'oldest', 'type' => 'invalid']))->assertOk();
    $this->get(route('jobs.index', ['q' => 'sales', 'directPage' => 2]))->assertOk();
    $this->get(route('jobs.index', ['q' => 'test']), ['User-Agent' => 'Googlebot'])->assertOk();
    $this->get(route('jobs.index', ['q' => 'preview']), ['Purpose' => 'prefetch'])->assertOk();
    $this->head(route('jobs.index', ['q' => 'test']))->assertOk();
    $this->actingAs($this->admin)->get(route('jobs.department', 'sales'))->assertOk();
    $this->assertDatabaseCount('search_daily_totals', 0);
});

test('periods compare complete UTC dates and fill in missing days', function (int $days) {
    $first = now()->startOfDay()->subDays($days - 1);
    foreach ([-$days - 1, -$days, -1, 0, $days - 1, $days] as $i => $offset) {
        ($this->day)(['day' => $first->copy()->addDays($offset)->toDateString(), 'searches' => $i + 1, 'no_results' => 1, 'limited' => (int) ($i > 0)]);
    }
    $response = $this->actingAs($this->admin)->get($this->url.'?days='.$days)->assertOk()
        ->assertSee(route('admin.analytics', ['days' => $days]));
    $metrics = $response->viewData('metrics');
    expect($metrics['searches']['total'])->toBe(9)->and($metrics['searches']['previous'])->toBe(5)
        ->and($metrics['searches']['points'])->toHaveCount($days)
        ->and($metrics['searches']['points'][0])->toBe([4, 2])
        ->and($metrics['searches']['points'][1])->toBe([0, 0])
        ->and($metrics['no_results']['total'])->toBe(2)->and($metrics['limited']['total'])->toBe(2)
        ->and($metrics['many']['total'])->toBe(5);
})->with([7, 30, 90]);

test('rankings distinguish markets, combine state demand and suppress sparse role and city groups', function () {
    $role = ['category' => 'Service Advisor', 'department' => 'Service'];
    ($this->day)($role + ['state_code' => 'CO', 'city' => 'Denver', 'searches' => 10, 'no_results' => 5, 'matches' => 25]);
    ($this->day)(['state_code' => 'CO', 'city' => 'Denver', 'searches' => 10, 'limited' => 5, 'matches' => 32]);
    ($this->day)($role + ['state_code' => 'TX', 'city' => 'Denver', 'searches' => 11, 'limited' => 5]);
    ($this->day)(['state_code' => 'CO', 'city' => 'Aurora', 'searches' => 9, 'no_results' => 9]);
    ($this->day)(['state_code' => 'CO', 'category' => 'Accounting', 'city' => 'Pueblo', 'searches' => 4, 'no_results' => 4]);
    $response = $this->actingAs($this->admin)->get($this->url)->assertOk()
        ->assertSee('Denver, CO')->assertSee('Denver, TX')->assertSee('Colorado')->assertDontSee('Accounting')->assertDontSee('Pueblo');
    $rankings = $response->viewData('rankings');
    expect($rankings['Categories']->first()->volume)->toBe(21)
        ->and($rankings['States']->first()->volume)->toBe(33)
        ->and($response->viewData('markets')->sole()->volume)->toBe(20)
        ->and($response->viewData('gaps')->pluck('city')->all())->toBe(['Aurora', 'Denver']);
});

test('the daily prune retains just the two 90 day windows', function () {
    $this->travelTo('2026-12-21 03:45:00 UTC');
    foreach ([179, 180] as $age) {
        ($this->day)(['day' => now()->subDays($age)->toDateString()]);
    }
    $this->runScheduledCallbacks();
    expect(($this->totals)()->sole()->day)->toBe(now()->subDays(179)->toDateString());
});

test('regional opportunities pair underserved searches with current supply and authorized local prospects', function () {
    $denver = ['city' => 'Denver', 'state_code' => 'CO', 'department' => 'Technicians'];
    ($this->day)(['searches' => 12, 'limited' => 6] + $denver);
    ($this->day)(['searches' => 10, 'no_results' => 8, 'state_code' => 'NY']);
    ($this->day)(['searches' => 9, 'limited' => 9, 'department' => 'Service'] + $denver);
    ($this->day)(['searches' => 10, 'limited' => 4, 'department' => 'Parts'] + $denver);
    $location = ['city' => 'Denver', 'state_code' => 'CO', 'zip_code' => '80202'];
    JobListing::factory()->published()->create($location);
    $prospects = route('admin.prospects.index', ['state' => 'CO', 'city' => 'Denver']);
    $landing = route('jobs.department.place', ['technicians', 'colorado', 'denver']);
    $this->actingAs($this->admin)->get($this->url)->assertOk()
        ->assertSee('Regional employer opportunities')->assertSee($prospects)->assertSee($landing)
        ->assertViewHas('opportunities', fn ($rows) => $rows->pluck('area')->all() === ['New York', 'Denver, CO']
            && $rows->pluck('live')->all() === [0, 1] && $rows->first()->landing === null);

    foreach ([['CO', 'denver', 'Local Motors'], ['CO', 'Boulder', 'Elsewhere Auto'], ['NY', 'Denver', 'Wrong State Auto']] as $i => [$state, $city, $name]) {
        EmployerProspect::create(compact('name', 'city', 'state') + ['email' => "dealer$i@example.org", 'owner_id' => $this->admin->id]);
    }
    $this->get($prospects)->assertOk()->assertSee('Prospects in Denver, CO')->assertSee('Local Motors')
        ->assertDontSee('Elsewhere Auto')->assertDontSee('Wrong State Auto')
        ->assertSee('value="Regional search demand"', false)->assertSee('value="Denver"', false);
    $this->admin->roles()->first()->revokePermissionTo('prospects.manage');
    $this->actingAs($this->admin->fresh())->get($this->url)->assertSee($landing)->assertDontSee('Find prospects');
    $this->get($prospects)->assertForbidden();

    JobListing::factory()->published()->count(2)->create($location);
    $this->get($this->url)->assertViewHas('opportunities', fn ($rows) => $rows->pluck('area')->all() === ['New York']);
});
