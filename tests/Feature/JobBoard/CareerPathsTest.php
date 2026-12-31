<?php

use App\Models\Department;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\User;
use App\Services\SalaryInsights;
use App\Support\CareerPaths;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;

beforeEach(function () {
    $this->seed([JobTaxonomySeeder::class, RolesAndPermissionsSeeder::class]);
    config(['app.public_indexing' => true]);
    $this->hub = route('careers.index');
    $this->technicians = route('careers.show', 'technicians');
});

test('each active department has a guide with real job categories and valid next positions', function () {
    $guides = CareerPaths::guides();
    $hub = $this->get($this->hub)->assertOk()->assertHeaderMissing('X-Robots-Tag')->assertSee('Automotive career paths');
    $map = $this->get(route('sitemap'))->assertOk()->assertSee('<loc>'.$this->hub.'</loc>', false);
    expect(array_keys($guides))->toEqualCanonicalizing(Department::pluck('slug')->all());
    $roles = [];
    foreach ($guides as $slug => $guide) {
        $url = route('careers.show', $slug);
        $hub->assertSee($url);
        $map->assertSee('<loc>'.$url.'</loc>', false);
        $page = $this->get($url)->assertOk()->assertSee('Career paths in '.$guide['name'])
            ->assertSee(route('jobs.department', $slug))->assertHeaderMissing('X-Robots-Tag')
            ->assertSee('<link rel="canonical" href="'.$url.'">', false);
        foreach ($guide['roles'] as $key => $role) {
            expect($roles)->not->toHaveKey($key);
            $roles[$key] = $role;
            $page->assertSee('id="'.$key.'"', false)->assertSee($role['experience'])->assertSee($role['training'])
                ->assertSee(route('salaries.show', $role['category']->slug))
                ->assertSee(route('jobs.index', ['category' => $role['category']->slug]));
        }
    }
    expect(array_diff(JobCategory::pluck('slug')->all(), array_keys($roles)))->toBeEmpty();
    foreach ($roles as $key => $role) {
        expect(array_diff($role['next'], array_keys($roles)))->toBeEmpty()
            ->and($role['next'])->not->toContain($key);
    }
});

test('search finds a credential or role, and search pages stay out of the index', function () {
    $this->get($this->hub.'?q=ase+L3')->assertOk()->assertSee($this->technicians.'#ev-technician')
        ->assertDontSee($this->technicians.'#diesel-technician')->assertHeader('X-Robots-Tag', 'noindex, follow')
        ->assertSee('<link rel="canonical" href="'.$this->hub.'">', false);
    $this->get($this->hub.'?q=parts+counter')->assertSee(route('careers.show', 'parts').'#parts-counter');
    $this->get($this->hub.'?q=EV')->assertSee($this->technicians.'#ev-technician')->assertDontSee('#vehicle-sales');
    $this->get($this->hub.'?q=F%26I')->assertSee('#fi-support');
    $this->get($this->hub.'?q=nomatches')->assertSee('No matching paths');
    $this->get($this->technicians.'?ref=1')->assertHeader('X-Robots-Tag', 'noindex, follow');
    $this->get($this->hub.'/unknown')->assertNotFound();
    config(['app.public_indexing' => false]);
    $this->get($this->technicians)->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

test('career navigation stays public, links to the right category and respects disabled paths', function () {
    $job = JobListing::factory()->published()->remote()->create();
    $target = $this->technicians.'#automotive-technician';
    $this->get(route('jobs.department', 'technicians'))->assertOk()->assertSee($this->technicians);
    $this->get($job->publicUrl())->assertOk()->assertSee($target);
    $this->get(route('jobs.index', ['category' => 'automotive-technician']))->assertOk()->assertSee($target);
    $this->get(route('salaries.show', 'automotive-technician'))->assertOk()->assertSee($target);
    $this->get($this->technicians)->assertSee('ASE A5')->assertSee(route('careers.show', 'service').'#service-advisor')
        ->assertDontSee('My certifications');
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($this->technicians)
        ->assertSee(route('candidate.certifications.index'))->assertSee('My certifications');

    JobCategory::whereSlug('ev-technician')->update(['is_active' => false]);
    Department::whereSlug('service')->update(['is_active' => false]);
    $this->get($this->technicians)->assertDontSee('#ev-technician')->assertDontSee('ASE L3')->assertDontSee('#service-advisor');
    $this->get($this->hub.'/service')->assertNotFound();
    $this->get(route('sitemap'))->assertDontSee('<loc>'.$this->hub.'/service</loc>', false);
    Department::whereSlug('technicians')->sole()->categories()->update(['is_active' => false]);
    $this->get($this->technicians)->assertNotFound();
    $this->get($this->hub)->assertDontSee($this->technicians);
});

test('career pay uses national salary medians by category, pay type and distinct owner', function () {
    $jobs = JobListing::factory()->published()->remote()->state(['pay_basis' => 'hourly', 'pay_min_cents' => 2900, 'pay_max_cents' => 4100]);
    $auto = $jobs->count(5)->create()->first();
    $diesel = JobCategory::whereSlug('diesel-technician')->sole();
    $ev = JobCategory::whereSlug('ev-technician')->sole();
    $jobs->count(5)->create(['job_category_id' => $diesel->id, 'pay_basis' => 'flat_rate', 'pay_min_cents' => 4500, 'pay_max_cents' => 6500]);
    $low = ['job_category_id' => $ev->id, 'pay_min_cents' => 1234];
    $jobs->count(4)->create($low);
    $jobs->create($low + ['is_confidential' => true]);
    $jobs->create($low + ['pay_basis' => 'flat_rate']);
    $page = $this->get($this->technicians)->assertOk()->assertSee('$29 – $41')->assertSee('$45 – $65')
        ->assertSee('per clock hour')->assertSee('per flagged hour')->assertDontSee('$12.34')->assertDontSee($auto->employer->name);
    $pay = $page->viewData('pay');
    expect($pay)->toHaveCount(2)
        ->and($pay[$auto->job_category_id])->toBe(SalaryInsights::markets($auto->job_category_id)['US']['ranges'])
        ->and($pay[$diesel->id])->toBe(SalaryInsights::markets($diesel->id)['US']['ranges']);
});
