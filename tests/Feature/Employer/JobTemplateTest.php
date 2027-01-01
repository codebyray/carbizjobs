<?php

use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\EmploymentType;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\JobTemplate;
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
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->fields = [
        'name' => 'Weekend service desk',
        'title' => 'Weekend Advisor',
        'job_category_id' => JobCategory::whereSlug('service-advisor')->sole()->id,
        'employment_type_id' => EmploymentType::whereSlug('part-time')->sole()->id,
        'summary' => 'Help drivers on Saturdays.',
        'description' => "Write service orders.\nReview invoices.",
        'benefits' => 'Paid training',
        'is_confidential' => true,
    ];
});

test('only verified employers with posting access can use a private library', function () {
    $url = route('employer.templates.index');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->unverified()->create()->assignRole('employer'))
        ->get($url)->assertRedirect(route('verification.notice'));
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($url)->assertForbidden();
    $this->post(route('employer.templates.store'), $this->fields)->assertForbidden();
    $this->assertDatabaseCount('job_templates', 0);
});

test('a template is an independent snapshot with no destination, pay, company or publication data', function () {
    $company = Employer::factory()->active()->for($this->owner)->create();
    $other = Employer::factory()->active()->for($this->owner)->create();
    $source = JobListing::factory()->for($company)->published()->create([
        'apply_url' => 'https://example.com/old-job', 'pay_min_cents' => 4200,
        ...collect($this->fields)->except('name')->all(),
    ]);
    $this->actingAs($this->owner)->get(route('employer.listings.show', $source))->assertSee('Save as template');
    $this->get(route('employer.templates.create', ['listing' => $source->id]))
        ->assertOk()->assertSee('Weekend Advisor')->assertSee('Paid training')->assertDontSee('https://example.com/old-job');
    $this->assertDatabaseCount('job_templates', 0);
    $this->post(route('employer.templates.store'), $this->fields + ['user_id' => 999, 'status' => 'published', 'apply_url' => 'https://example.com/old-job'])
        ->assertSessionHasNoErrors()->assertRedirect(route('employer.templates.index'));
    $template = $this->owner->jobTemplates()->sole();
    $this->get(route('employer.templates.index'))->assertOk()->assertSee($template->name);
    $this->get(route('employer.listings.create', ['template' => $template->id]))
        ->assertOk()->assertSee($other->name)->assertViewHas('listing', fn ($job) => ! $job->exists
            && $job->only(JobTemplate::FIELDS) === $source->only(JobTemplate::FIELDS)
            && $job->status === ListingStatus::Draft && ! $job->apply_url && ! $job->pay_min_cents
            && ! $job->employer_id && ! $job->zip_code && ! $job->published_at);
    $this->assertDatabaseCount('job_listings', 1);

    $this->post(route('employer.listings.store'), $template->only(JobTemplate::FIELDS))
        ->assertSessionHasErrors(['employer_id', 'workplace', 'link_type', 'apply_url']);
    $this->post(route('employer.listings.store'), [
        'title' => 'New advisor job', 'employer_id' => $other->id, 'workplace' => 'remote',
        'link_type' => 'apply', 'apply_url' => 'https://example.com/new-job',
    ] + $template->only(JobTemplate::FIELDS))->assertSessionHasNoErrors();
    $job = $other->jobListings()->sole();
    expect($job->status)->toBe(ListingStatus::Draft)->and($template->refresh()->title)->toBe('Weekend Advisor');
    $this->get(route('employer.templates.edit', $template))->assertOk()->assertSee('Weekend service desk');
    $this->put(route('employer.templates.update', $template), ['title' => 'Updated'] + collect($this->fields)->except('is_confidential')->all())
        ->assertSessionHasNoErrors()->assertSessionHas('notice');
    expect($template->refresh()->is_confidential)->toBeFalse()->and($template->title)->toBe('Updated');
    $this->delete(route('employer.templates.destroy', $template))->assertSessionHas('notice');
    $this->assertDatabaseCount('job_templates', 0);
    expect($source->refresh()->status)->toBe(ListingStatus::Published)->and($job->refresh()->title)->toBe('New advisor job');
    $this->post(route('employer.listings.submit', $job))->assertSessionHasNoErrors();
    expect($job->refresh()->status)->toBe(ListingStatus::Pending);
    $this->assertDatabaseCount('job_orders', 0);
});

test('automotive details survive the template round trip and distinguish omitted details from zero and no', function () {
    $company = Employer::factory()->active()->for($this->owner)->create();
    $details = [
        'ase_certifications' => 'A5, A6', 'manufacturer_certifications' => 'Ford Senior Master',
        'preferred_ase_certifications' => 'L1', 'preferred_manufacturer_certifications' => 'Toyota Master',
        'vehicle_brands' => 'Ford, Lincoln', 'specialties' => 'Diagnostics, Electrical',
        'required_skills' => 'Welding, Diagnostics', 'preferred_skills' => 'Estimating',
        'required_specialties' => 'Diesel', 'preferred_specialties' => 'EV service',
        'required_equipment' => 'Scan tools', 'preferred_equipment' => 'Alignment rack',
        'experience_years' => '0', 'guaranteed_hours' => '35', 'pay_basis' => 'flat_rate',
        'work_schedule' => 'four_tens', 'weekends' => 'none',
        'tool_allowance' => '500', 'uniform_allowance' => '175', 'sign_on_bonus' => '2500',
        'program_type' => 'trainee', 'mentorship' => 'yes', 'program_months' => '6', 'advancement_path' => 'Become a service advisor',
        'paid_training' => '1', 'certification_reimbursement' => '0', 'relocation_assistance' => null,
    ];
    $this->actingAs($this->owner)->post(route('employer.templates.store'), $this->fields + $details)
        ->assertSessionHasNoErrors();
    $template = JobTemplate::sole();
    expect($template->ase_certifications)->toBe(['A5', 'A6'])->and($template->paid_training)->toBeTrue()
        ->and($template->certification_reimbursement)->toBeFalse()->and($template->relocation_assistance)->toBeNull();
    $this->get(route('employer.templates.index'))->assertSee('Four 10-hour days')->assertSee('$2,500');
    $this->get(route('employer.listings.create', ['template' => $template->id]))->assertOk()
        ->assertSee('Alignment rack')->assertSee('EV service')->assertSee('Toyota Master')->assertSee('Ford, Lincoln')->assertSee('value="flat_rate" selected', false);
    $input = $this->fields + $details + [
        'employer_id' => $company->id, 'workplace' => 'onsite', 'zip_code' => '92555', 'link_type' => 'onsite',
        'minimum' => '32', 'maximum' => '44',
    ];
    $this->post(route('employer.listings.store'), $input)->assertSessionHasNoErrors();
    $job = JobListing::sole();
    expect($job->only(JobTemplate::FIELDS))->toBe($template->only(JobTemplate::FIELDS));
    $this->get(route('employer.templates.create', ['listing' => $job->id]))->assertSee('A5, A6')->assertSee('Ford Senior Master');
    $this->get(route('employer.listings.show', $job))->assertSee('35 per week')->assertSee('No experience required')
        ->assertSee('Trainee')->assertSee('6 months')->assertSee('Become a service advisor')
        ->assertSee('No weekends')->assertSee('$175 per year')->assertSee('Certification reimbursement')
        ->assertDontSee('Relocation assistance');
    $this->put(route('employer.listings.update', $job), ['vehicle_brands' => '', 'sign_on_bonus' => '', 'paid_training' => '0', 'program_type' => '']
        + Arr::except($input, ['program_months', 'advancement_path']))
        ->assertSessionHasNoErrors();
    expect($job->refresh()->vehicle_brands)->toBeNull()->and($job->sign_on_bonus)->toBeNull()
        ->and($job->program_type)->toBeNull()->and($job->program_months)->toBeNull()
        ->and($job->advancement_path)->toBeNull()->and($job->mentorship)->toBeTrue()
        ->and($job->paid_training)->toBeFalse()->and($template->refresh()->sign_on_bonus)->toBe(2500);
});

test('job and template validation reject malformed automotive details without saving', function () {
    $company = Employer::factory()->active()->for($this->owner)->create();
    $invalid = [
        'preferred_ase_certifications' => 'ASE A6', 'ase_certifications' => 'A6, a6', 'manufacturer_certifications' => [['invalid']],
        'required_skills' => 'Welding, welding', 'preferred_skills' => 'Welding',
        'required_equipment' => 'Scan tools, Scan tools', 'preferred_equipment' => 'SCAN  tools',
        'required_specialties' => ['<b>'], 'preferred_specialties' => str_repeat('x', 81),
        'vehicle_brands' => range(1, 21), 'specialties' => '<script>bad</script>', 'experience_years' => -1,
        'guaranteed_hours' => 169, 'work_schedule' => 'bad', 'weekends' => 'bad', 'paid_training' => 'maybe',
        'program_type' => 'registered', 'program_months' => 121, 'advancement_path' => '<script>', 'mentorship' => 'unsure',
        'tool_allowance' => 0, 'uniform_allowance' => '100.75', 'sign_on_bonus' => '1e9',
    ];
    $this->actingAs($this->owner)->post(route('employer.templates.store'), $this->fields + $invalid)
        ->assertSessionHasErrors(array_keys($invalid));
    $this->get(route('employer.templates.create'))->assertOk()->assertDontSee('<script>bad</script>', false);
    $this->post(route('employer.listings.store'), $this->fields + $invalid + [
        'employer_id' => $company->id, 'workplace' => 'remote', 'link_type' => 'onsite',
    ])->assertSessionHasErrors(array_keys($invalid));
    $this->assertDatabaseCount('job_templates', 0);
    $this->assertDatabaseCount('job_listings', 0);
});

test('other employers cannot access templates or use someone else’s listing as a source', function () {
    $template = $this->owner->jobTemplates()->create($this->fields);
    $source = JobListing::factory()->for(Employer::factory()->active()->for($this->owner))->create();
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other)->get(route('employer.templates.index'))->assertDontSee($template->name);
    $this->get(route('employer.templates.create', ['listing' => $source->id]))->assertForbidden();
    $this->get(route('employer.templates.edit', $template))->assertNotFound();
    $this->get(route('employer.listings.create', ['template' => $template->id]))->assertNotFound();
    $this->put(route('employer.templates.update', $template), $this->fields)->assertNotFound();
    $this->delete(route('employer.templates.destroy', $template))->assertNotFound();
    $this->post(route('employer.templates.store'), $this->fields)->assertSessionHasNoErrors();
    $this->assertDatabaseCount('job_templates', 2);
});

test('only current starters can seed a job and suggested benefits require an explicit choice', function () {
    Employer::factory()->active()->for($this->owner)->create();
    $this->actingAs($this->owner)->get(route('employer.templates.index'))->assertOk()->assertSee('Automotive starters');
    foreach (config('job-templates') as $slug => $role) {
        $this->get(route('employer.listings.create', ['template' => $slug]))
            ->assertOk()->assertSee($role['ideas'][0])
            ->assertViewHas('listing', fn ($job) => $job->title === $role['title'] && ! $job->benefits
                && str_contains($job->description, 'Responsibilities') && str_contains($job->description, 'Qualifications')
                && $job->job_category_id === JobCategory::whereSlug($slug)->sole()->id);
    }
    $this->get(route('employer.templates.create', ['starter' => 'service-advisor']))->assertOk()->assertSee('Service Advisor');
    $this->assertDatabaseCount('job_templates', 0);
    $this->assertDatabaseCount('job_listings', 0);
    JobCategory::whereSlug('service-advisor')->update(['is_active' => false]);
    $this->get(route('employer.listings.create', ['template' => 'service-advisor']))->assertNotFound();
    $this->get(route('employer.listings.create', ['template' => ['malformed']]))->assertNotFound();
    $this->post(route('employer.templates.store'), ['description' => str_repeat('a', 15001)] + $this->fields)
        ->assertSessionHasErrors(['job_category_id', 'description']);
});

test('a template survives first company setup and paused posting cannot be bypassed', function () {
    $this->actingAs($this->owner)->get(route('employer.templates.create'))->assertOk();
    $this->post(route('employer.templates.store'), $this->fields)->assertSessionHasNoErrors();
    $this->post(route('employer.templates.store'), $this->fields)->assertSessionHasErrors('name');
    $key = ['template' => $this->owner->jobTemplates()->sole()->id];
    $setup = route('employer.companies.create', ['posting' => 1] + $key);
    $this->get(route('employer.listings.create', $key))->assertRedirect($setup);
    $this->get($setup)->assertOk()->assertSee('name="template" value="'.$key['template'].'"', false);
    $response = $this->post(route('employer.companies.store'), ['name' => 'Pacific Cars', 'zip_code' => '92555', 'posting' => 1] + $key);
    $response->assertRedirect(route('employer.listings.create', ['company' => $this->owner->employers()->sole()->id] + $key));
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['posting' => false]])->save();
    $this->get(route('employer.templates.index'))->assertOk()->assertDontSee('Use template');
    $this->get(route('employer.listings.create', $key))->assertForbidden();
    $this->post(route('employer.listings.store'), $this->fields)->assertForbidden();
});
