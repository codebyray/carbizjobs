<?php

use App\Actions\ReviewSubmission;
use App\Models\Employer;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    Notification::fake();
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->edit = route('employer.companies.careers.update', $this->company);
    $this->input = fn () => ['version' => ReviewSubmission::version($this->company->fresh()), 'keep_careers_live' => '1'];
    $this->site = ['name' => 'East shop', 'zip' => '92555'];
    $this->actingAs($this->owner);
});

test('owners publish distinct main and satellite workplace details and can clear them independently', function () {
    $this->put($this->edit, ($this->input)() + [
        'workplace' => [
            'service_bays' => '0', 'technicians' => '6', 'climate' => 'both',
            'features' => ['diagnostics', 'manufacturer_training', 'diagnostics', 'tool_storage'],
            'equipment_notes' => 'Two <b>scan tools</b>',
        ],
        'locations' => [$this->site + ['workplace' => ['features' => ['uniforms', 'ase_support'], 'training_notes' => 'Exam fees covered']]],
    ])->assertSessionHasNoErrors();
    expect($this->company->refresh()->workplace_profile)->toMatchArray([
        'service_bays' => 0, 'technicians' => 6, 'features' => ['diagnostics', 'manufacturer_training', 'tool_storage'],
    ]);
    $this->get($this->company->publicUrl())->assertOk()->assertSee('href="#facilities"', false)
        ->assertSeeInOrder(['Main workplace', 'Heated and air-conditioned', 'Diagnostic scan tools', 'Secure tool storage', 'Manufacturer training', 'East shop', 'ASE exam reimbursement', 'Uniforms provided', 'Exam fees covered'])
        ->assertSee('Two <b>scan tools</b>')->assertDontSee('<b>scan tools</b>', false)->assertDontSee('92555');
    $this->put($this->edit, ($this->input)() + ['workplace' => ['service_bays' => '', 'climate' => null]])->assertSessionHasNoErrors();
    expect($this->company->refresh()->workplace_profile)->toBeNull();
    $this->get($this->company->publicUrl())->assertDontSee('Main workplace')->assertSee('Exam fees covered');
    $this->put($this->edit, ($this->input)() + ['locations' => [$this->site + ['workplace' => ['equipment_notes' => ' ']]]])->assertSessionHasNoErrors();
    expect($this->company->refresh()->career_locations[0])->not->toHaveKey('workplace');
    $this->get($this->company->publicUrl())->assertDontSee('Automotive workplace')->assertDontSee('#facilities')->assertSee('East shop');
});

test('workplace details respect page visibility and remain reviewable by the owner and staff', function () {
    $this->put($this->edit, [
        'version' => ReviewSubmission::version($this->company->fresh()), 'keep_careers_live' => '0',
        'workplace' => ['features' => ['adas']],
    ])->assertSessionHasNoErrors();
    $this->get(route('employer.companies.preview', $this->company))->assertOk()->assertSee('ADAS calibration equipment');
    $this->get($this->company->publicUrl())->assertNotFound();
    $this->withSession(['comparison.companies' => [$this->company->id]])->get(route('companies.compare'))->assertOk()->assertDontSee('ADAS calibration equipment');
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get(route('admin.companies.show', $this->company))->assertOk()->assertSee('ADAS calibration equipment');
});

test('invalid, unauthorized and stale workplace changes do not overwrite saved data', function () {
    $input = ($this->input)();
    $this->put($this->edit, $input + [
        'workplace' => ['service_bays' => -1, 'technicians' => 10000, 'climate' => 'warm', 'features' => ['unlisted']],
        'locations' => [$this->site + ['workplace' => ['features' => ['unknown'], 'equipment_notes' => str_repeat('a', 301), 'street' => 'Unknown']]],
    ])->assertSessionHasErrors(['workplace.service_bays', 'workplace.technicians', 'workplace.climate', 'workplace.features.0', 'locations.0.workplace', 'locations.0.workplace.features.0', 'locations.0.workplace.equipment_notes']);
    $this->put($this->edit, $input + ['workplace' => ['service_bays' => 5]])->assertSessionHasNoErrors();
    $this->put($this->edit, $input + ['workplace' => ['service_bays' => 9]])->assertSessionHasErrors('version');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->put($this->edit, ($this->input)() + ['workplace' => ['service_bays' => 4]])->assertForbidden();
    expect($this->company->refresh()->workplace_profile)->toBe(['service_bays' => 5]);
});

test('employer comparisons preserve missing values, zero counts and separate location facts', function () {
    $this->put($this->edit, ($this->input)() + [
        'workplace' => ['service_bays' => 0, 'features' => ['lifts']],
        'locations' => [$this->site + ['workplace' => ['climate' => 'cooled', 'features' => ['lockers']]]],
    ])->assertSessionHasNoErrors();
    $other = Employer::factory()->active()->create(['keep_careers_live' => true]);
    $groups = $this->withSession(['comparison.companies' => [$other->id, $this->company->id]])
        ->get(route('companies.compare'))->assertOk()->assertSee('Vehicle lifts')->assertDontSee('92555')
        ->assertSeeInOrder(['Workplace by location', 'East shop', 'Air-conditioned only', 'Employee lockers'])->viewData('groups');
    expect($groups['Main workplace']['Service bays'])->toBe([$other->id => null, $this->company->id => '0'])
        ->and($groups['Main workplace'])->not->toHaveKey('Shop climate')->not->toHaveKey('Technicians');
});

test('workplace photos use the review and plan gates and a deleted site never transfers its photo to another shop', function () {
    Storage::fake('local');
    $site = Str::random(24);
    $upload = fn ($tag) => ['image' => UploadedFile::fake()->image('shop.jpg', 600, 400), 'caption' => 'Paint booth', 'site' => $tag];
    $this->put($this->edit, ($this->input)() + ['uploads' => [$upload($site)]])->assertSessionHasErrors('photo_sites');
    expect(Storage::disk('local')->allFiles())->toBeEmpty();
    $this->put($this->edit, ($this->input)() + [
        'locations' => [$this->site + ['id' => $site]],
        'uploads' => [$upload($site)],
    ])->assertSessionHasNoErrors();
    $photo = $this->company->refresh()->career_photos[0]['id'];
    expect($this->company->career_photos[0]['site'])->toBe($site);
    $this->get($this->company->publicUrl())->assertNotFound();
    $admin = User::factory()->create()->assignRole('admin');
    $version = $this->actingAs($admin)->get(route('admin.companies.show', $this->company))->assertOk()
        ->assertSeeInOrder(['Paint booth', 'East shop'])->viewData('version');
    $this->post(route('admin.companies.review', $this->company), ['version' => $version, 'action' => 'approve'])->assertSessionHasNoErrors();
    $this->actingAs($this->owner)->get($this->company->publicUrl())->assertOk()->assertSee('facility-thumbnails')->assertSee('Paint booth')->assertDontSee($site);
    $this->put($this->edit, ($this->input)() + ['photo_sites' => [$photo => 'main']])->assertSessionHasNoErrors();
    $this->get($this->company->publicUrl())->assertOk()->assertSee('Main workplace');
    $this->put($this->edit, ($this->input)() + ['photo_sites' => [$photo => $site]])->assertSessionHasNoErrors();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['enforce_plans' => true]])->save();
    $this->get($this->company->publicUrl())->assertOk()->assertDontSee('facility-thumbnails')->assertDontSee('Paint booth');
    $this->put($this->edit, ($this->input)() + ['photo_sites' => [$photo => 'main']])->assertSessionHasErrors('uploads');
    $this->put($this->edit, ($this->input)() + [
        'locations' => [['name' => 'Replacement', 'zip' => '92555', 'workplace' => ['technicians' => 5]]],
    ])->assertSessionHasNoErrors();
    expect($this->company->refresh()->career_photos[0])->toBeArray()->not->toHaveKey('site')
        ->and($this->company->career_photos[0]['id'])->toBe($photo);
    $this->get($this->company->publicUrl())->assertSee('Technicians')->assertDontSee('Paint booth');
});
