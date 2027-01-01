<?php

use App\Enums\ListingStatus;
use App\Models\Employer;
use App\Models\JobCategory;
use App\Models\JobListing;
use App\Models\ListingImport;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert([['code' => 'CA', 'name' => 'California'], ['code' => 'AZ', 'name' => 'Arizona'], ['code' => 'MA', 'name' => 'Massachusetts']]);
    ZipCode::insert([
        ['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]'],
        ['code' => '02108', 'state_code' => 'MA', 'city' => 'Boston', 'aliases' => '[]'],
    ]);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create();
    $this->header = "title,category,employment_type,workplace,link_type,zip_code,apply_url\n";
    $this->advisor = "Service Advisor,service-advisor,Full Time,hybrid,apply,02108,https://example.com/apply\n";
    $this->upload = fn (string $csv) => $this->post(route('employer.imports.preview'), [
        'employer_id' => $this->company->id,
        'csv' => UploadedFile::fake()->createWithContent('jobs.csv', $csv),
    ]);
});

test('the downloaded sample imports as two independent private drafts with the normal moderation workflow', function () {
    $this->actingAs($this->owner)->get(route('employer.imports.index'))->assertOk()->assertSee('Download sample CSV');
    $sample = $this->get(route('employer.imports.sample'))->assertDownload('job-listings.csv')->streamedContent();
    $preview = ($this->upload)($sample)->assertOk()->assertSee('Import 2 drafts')->assertSee('35 per week')->assertSee('A5, A6');
    $this->assertDatabaseCount('job_listings', 0);
    $this->assertDatabaseCount('listing_imports', 0);
    $confirm = route('employer.imports.store', $preview->viewData('token'));
    $response = $this->post($confirm, ['status' => 'published', 'employer_id' => 999, 'title' => 'Injected']);
    $batch = ListingImport::sole();
    $response->assertRedirect(route('employer.imports.show', $batch))->assertSessionHas('notice');
    $this->get(route('employer.imports.show', $batch))->assertOk()->assertSee('Automotive Technician')->assertSee('BDC Representative');
    $this->get(route('employer.imports.index'))->assertSee(route('employer.imports.show', $batch));
    [$shop, $remote] = $batch->listings()->orderBy('id')->get();
    expect($shop->status)->toBe(ListingStatus::Draft)->and($shop->city)->toBe('Moreno Valley')
        ->and($shop->employer_id)->toBe($this->company->id)->and($shop->published_at)->toBeNull()
        ->and($shop->ase_certifications)->toBe(['A5', 'A6'])->and($shop->vehicle_brands)->toBe(['Ford', 'Lincoln'])
        ->and($shop->preferred_ase_certifications)->toBe(['L1'])
        ->and($shop->required_equipment)->toBe(['Scan tools'])->and($shop->preferred_skills)->toBe(['Welding'])
        ->and($shop->sign_on_bonus)->toBe(2000)->and($shop->relocation_assistance)->toBeFalse()
        ->and($remote->paid_training)->toBeNull()->and($remote->experience_years)->toBeNull()
        ->and($shop->pay_max_cents)->toBe(3850)->and($shop->apply_url)->toBe('https://example.com/jobs/technician')
        ->and($remote->eligible_states)->toBe(['CA', 'AZ'])->and($remote->acceptsOnSite())->toBeTrue()
        ->and($remote->application_questions)->toBe(['Which shifts are you available to work?'])
        ->and($remote->apply_url)->toBeNull()->and(JobListing::visible()->count())->toBe(0);
    $this->post($confirm)->assertSessionHasErrors('csv');
    $this->assertDatabaseCount('job_listings', 2);
    $this->assertDatabaseCount('job_orders', 0);
    $this->post(route('employer.listings.submit', $shop))->assertSessionHasNoErrors();
    expect($shop->refresh()->status)->toBe(ListingStatus::Pending);
});

test('invalid automotive entries skip just their CSV row', function () {
    $this->actingAs($this->owner);
    $csv = trim($this->header).",experience_years,paid_training,vehicle_brands,program_type,program_months,advancement_path,mentorship\n"
        .trim($this->advisor).",0,no,Toyota|Lexus,apprenticeship,12,Move to service,yes\n"
        .trim($this->advisor).",-1,unknown,Ford||Honda,,12,,no\n";
    $preview = ($this->upload)($csv)->assertOk()->assertSee('Import 1 draft')->assertSee('Toyota, Lexus')
        ->assertSee('No experience required')->assertSee('vehicle brands')->assertSee('paid training');
    $this->post(route('employer.imports.store', $preview->viewData('token')))->assertSessionHasNoErrors();
    expect(JobListing::sole()->paid_training)->toBeFalse()
        ->and(JobListing::sole()->program_type)->toBe('apprenticeship')
        ->and(JobListing::sole()->program_months)->toBe(12)->and(JobListing::sole()->mentorship)->toBeTrue();
});

test('mixed CSV rows preserve leading zeros, escaped quotes and line breaks and only ready rows import', function () {
    $this->actingAs($this->owner);
    JobListing::factory()->for($this->company)->published()->create();
    $csv = "\xEF\xBB\xBF".trim($this->header).",description,is_confidential\n"
        ."\"Advisor, shop\",service-advisor,full-time,On-site,details,02108,https://example.com/job,\"Talk to \"\"drivers\"\".\nWrite orders.\",yes\n"
        ."Advisor shop,service-advisor,full-time,onsite,details,02108,https://example.com/second,,no\n"
        ."Automotive Technician,automotive-technician,full-time,onsite,apply,92555,https://example.com/jobs,,no\n"
        ."=BAD(),unknown,full-time,onsite,apply,00000,https://localhost/jobs,,no\n"
        ."Missing,columns\n";
    $preview = ($this->upload)($csv)->assertOk()->assertSee('Import 1 draft')->assertSee('Matches row 2')
        ->assertSee('already has a listing')->assertSee('Column count differs')->assertSee('Choose a current job category');
    $token = $preview->viewData('token');
    $report = $this->get(route('employer.imports.report', $token))->assertDownload('skipped-jobs.csv')->streamedContent();
    expect($report)->toContain('3,Duplicate', '4,Duplicate', '5,Invalid', '6,Invalid')->not->toContain('=BAD()');
    $this->post(route('employer.imports.store', $token))->assertSessionHasNoErrors();
    $batch = ListingImport::sole();
    $job = $batch->listings()->sole();
    expect($batch->duplicate_count)->toBe(2)->and($batch->invalid_count)->toBe(2)
        ->and($job->zip_code)->toBe('02108')->and($job->is_confidential)->toBeTrue()
        ->and($job->description)->toBe("Talk to \"drivers\".\nWrite orders.");
    ($this->upload)($csv)->assertSee('No jobs are ready')->assertDontSee('Import 1 draft');
});

test('access, company ownership, posting and preview ownership are checked on the server', function () {
    $url = route('employer.imports.index');
    $this->get($url)->assertRedirect(route('login'));
    $this->actingAs(User::factory()->create()->assignRole('candidate'))->get($url)->assertForbidden();
    ($this->upload)($this->header.$this->advisor)->assertForbidden();
    $this->actingAs($this->owner);
    $token = ($this->upload)($this->header.$this->advisor)->viewData('token');
    $store = route('employer.imports.store', $token);
    $other = User::factory()->create()->assignRole('employer');
    $this->actingAs($other);
    ($this->upload)($this->header.$this->advisor)->assertNotFound();
    $this->post($store)->assertSessionHasErrors('csv');
    $this->get(route('employer.imports.report', $token))->assertRedirect($url);
    $this->actingAs($this->owner);
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['posting' => false]])->save();
    ($this->upload)($this->header.$this->advisor)->assertForbidden();
    $this->post($store)->assertForbidden();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['posting' => true]])->save();
    $this->company->forceFill(['status' => 'suspended'])->save();
    $this->post($store)->assertNotFound();
    $this->assertDatabaseCount('job_listings', 0);
    $this->company->forceFill(['status' => 'active'])->save();
    $this->post($store)->assertSessionHasNoErrors();
    $this->actingAs($other)->get(route('employer.imports.show', ListingImport::sole()))->assertNotFound();
    $this->get($url)->assertDontSee($this->company->name);
});

test('a stale preview cannot create partial imports or silently include a newly eligible row', function () {
    $this->actingAs($this->owner);
    $csv = $this->header.$this->advisor."Parts Clerk,parts-counter,full-time,remote,quick_apply,,\n";
    $token = ($this->upload)($csv)->viewData('token');
    $existing = JobListing::factory()->for($this->company)->remote()->create(['title' => 'Parts Clerk']);
    $this->post(route('employer.imports.store', $token))->assertSessionHasErrors('csv');
    $this->assertDatabaseCount('listing_imports', 0);
    $this->assertDatabaseCount('job_listings', 1);
    $token = ($this->upload)($csv)->viewData('token');
    $existing->delete();
    $this->post(route('employer.imports.store', $token))->assertSessionHasNoErrors();
    expect(JobListing::sole()->title)->toBe('Service Advisor');

    $token = ($this->upload)($csv)->viewData('token');
    JobCategory::whereSlug('parts-counter')->update(['is_active' => false]);
    $this->post(route('employer.imports.store', $token))->assertSessionHasErrors('csv');
    $this->assertDatabaseCount('listing_imports', 1);
});

test('bad files and rows never create drafts', function () {
    $this->actingAs($this->owner);
    foreach ([
        "title,category\nbad,csv", $this->header, trim($this->header).",title\n",
        trim($this->header).",status\n", $this->header."bad\x00value\n", $this->header.'"unfinished',
        $this->header.str_repeat($this->advisor, 101),
    ] as $csv) {
        ($this->upload)($csv)->assertSessionHasErrors('csv');
    }
    $bad = ($this->upload)(trim($this->header).",minimum,maximum,pay_basis,eligible_states,application_questions\n"
        ."Advisor,service-advisor,full-time,onsite,apply,02108,javascript:alert(1),40,20,hourly,MA,Questions\n"
        ."Remote,service-advisor,full-time,remote,quick_apply,02108,https://example.com,10,20,,XX,A|B|C|D\n")
        ->assertSee('No jobs are ready')->assertSee('Enter a public web address')->assertSee('Leave ZIP blank')
        ->assertSee('Leave the external link blank')->assertSee('Eligible states are only')->assertSee('Screening questions are only');
    $this->post(route('employer.imports.store', $bad->viewData('token')))->assertSessionHasErrors('csv');
    $this->assertDatabaseCount('job_listings', 0);
});

test('one hundred remote jobs can be imported in one confirmation', function () {
    $this->actingAs($this->owner);
    $csv = $this->header;
    foreach (range(1, 100) as $i) {
        $csv .= "Parts Specialist $i,parts-counter,full-time,remote,quick_apply,,\n";
    }

    $preview = ($this->upload)($csv)->assertOk()->assertSee('Import 100 drafts');
    $this->post(route('employer.imports.store', $preview->viewData('token')))->assertSessionHasNoErrors();
    expect(ListingImport::sole()->listings()->where('status', ListingStatus::Draft)->count())->toBe(100);
});

test('previews expire without keeping a permanent upload', function () {
    $this->actingAs($this->owner);
    $token = ($this->upload)($this->header.$this->advisor)->viewData('token');
    $this->travelWithRedisCache(21 * 60);
    $this->post(route('employer.imports.store', $token))->assertSessionHasErrors('csv');
    $this->assertDatabaseCount('listing_imports', 0);
});
