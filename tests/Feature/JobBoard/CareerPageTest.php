<?php

use App\Actions\ReviewSubmission;
use App\Enums\EmployerStatus;
use App\Models\Employer;
use App\Models\JobListing;
use App\Models\PlatformSetting;
use App\Models\State;
use App\Models\SubscriptionPlan;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\CareerMedia;
use Database\Seeders\JobTaxonomySeeder;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->seed([RolesAndPermissionsSeeder::class, JobTaxonomySeeder::class]);
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    Notification::fake();
    Storage::fake('local');
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->candidate = User::factory()->create()->assignRole('candidate');
    $this->company = Employer::factory()->active()->for($this->owner)->create(['name' => 'Summit Motors']);
    $this->edit = route('employer.companies.careers', $this->company);
    $this->url = $this->company->publicUrl();
    $this->input = fn () => ['version' => ReviewSubmission::version($this->company->fresh()), 'keep_careers_live' => '1'];
    $this->upload = fn () => ['image' => UploadedFile::fake()->image('shop.png', 600, 400), 'caption' => 'Training bay'];
    $this->actingAs($this->owner);
});

test('employers can opt into a stable, followable page between openings without advertising confidential jobs', function () {
    $this->get($this->url)->assertNotFound();
    $this->get($this->edit)->assertOk()->assertSee('Keep this page public');
    $this->put($this->edit, ($this->input)() + [
        'career_growth' => 'Paid <b>ASE</b> training', 'locations' => [['name' => 'Parts center', 'zip' => '92555']],
        'profile_slug' => 'replacement',
    ])->assertSessionHasNoErrors()->assertRedirect($this->edit);
    JobListing::factory()->published()->for($this->company)->create(['title' => 'Private mechanic', 'is_confidential' => true]);
    $this->get(route('employer.companies.index'))->assertSee($this->url);
    $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertSee('No open positions right now')
        ->assertSee('Paid <b>ASE</b> training')->assertSee('Parts center')->assertSee('Moreno Valley, CA')
        ->assertSee('noindex, follow')->assertDontSee('92555')->assertDontSee('Private mechanic')->assertSee('Follow employer');
    $this->get($this->url.'?page=2')->assertNotFound();
    $this->get(route('companies.index'))->assertDontSee('Summit Motors');
    $this->get(route('sitemap'))->assertDontSee($this->url);
    $follow = route('candidate.following.store', $this->company);
    $this->get($follow)->assertRedirect($this->url);
    $this->put($follow, ['from' => 'profile'])->assertRedirect($this->url);
    $this->get(route('candidate.following.index'))->assertSee($this->url)->assertSee('0 open jobs');
    $this->owner->forceFill(['status' => 'suspended'])->save();
    $this->get($this->url)->assertNotFound();
    $this->put($follow)->assertNotFound();
    $this->owner->forceFill(['status' => 'active'])->save();
    $this->actingAs($this->owner)->put($this->edit, ['keep_careers_live' => 0] + ($this->input)())->assertSessionHasNoErrors();
    $this->get($this->url)->assertNotFound();
    JobListing::factory()->published()->for($this->company)->create();
    $this->get($this->url)->assertOk()->assertSee('Automotive Technician');
});

test('location filters use only public jobs, support remote positions and preserve pagination', function () {
    JobListing::factory()->count(13)->published()->for($this->company)->create();
    JobListing::factory()->remote()->published()->for($this->company)->create(['title' => 'Remote advisor']);
    $this->get($this->url.'?place=Remote')->assertOk()->assertSee('Remote advisor')->assertDontSee('Automotive Technician')
        ->assertSee('noindex, follow');
    $this->get($this->url.'?place=Moreno%20Valley%2C%20CA')->assertOk()->assertDontSee('Remote advisor')
        ->assertViewHas('jobs', fn ($jobs) => $jobs->total() === 13 && str_contains($jobs->nextPageUrl(), 'place='));
    $this->get($this->url.'?place=Unknown')->assertNotFound();
    $this->get($this->url.'?place[]=Remote')->assertNotFound();
});

test('new media is private until staff approval and is revoked on downgrade, suspension or removal', function () {
    $this->put($this->edit, ($this->input)() + ['uploads' => [($this->upload)()], 'career_video' => 'https://youtu.be/abcDEFG1234?si=tracking'])
        ->assertSessionHasNoErrors();
    $company = $this->company->refresh();
    expect($company->status)->toBe(EmployerStatus::Pending);
    $id = $company->career_photos[0]['id'];
    $path = CareerMedia::path($company, $id);
    Storage::disk('local')->assertExists($path);
    $public = route('companies.photo', [$company->profile_slug, $id]);
    $private = route('employer.companies.photo', [$company, $id]);
    $review = route('admin.companies.photo', [$company, $id]);
    $this->get($this->url)->assertNotFound();
    $this->get($public)->assertNotFound();
    $this->get($private)->assertOk()->assertHeader('Content-Type', 'image/jpeg');
    $this->get(route('employer.companies.preview', $company))->assertSee($private)->assertSee('Training bay');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($private)->assertForbidden();
    $this->actingAs(User::factory()->create()->assignRole('admin'))->get($review)->assertOk();
    $version = $this->get(route('admin.companies.show', $company))->assertOk()->assertSee($review)
        ->assertSee('Review introduction video')->viewData('version');
    $this->post(route('admin.companies.review', $company), ['action' => 'approve', 'version' => $version])->assertSessionHasNoErrors();
    $this->actingAs($this->candidate)->get($this->url)->assertOk()->assertSee($public)->assertSee('Training bay')
        ->assertSee('https://www.youtube-nocookie.com/embed/abcDEFG1234')->assertDontSee('?si=tracking');
    $this->get($public)->assertOk()->assertHeaderContains('Cache-Control', 'no-store');
    $company->forceFill(['status' => EmployerStatus::Suspended])->save();
    $this->get($public)->assertNotFound();
    $company->forceFill(['status' => EmployerStatus::Active])->save();
    PlatformSetting::findOrFail(1)->forceFill(['options' => ['enforce_plans' => true]])->save();
    $this->get($public)->assertNotFound();
    $this->get($this->url)->assertOk()->assertDontSee('Training bay')->assertDontSee('abcDEFG1234');
    $this->actingAs($this->owner)->put($this->edit, ($this->input)() + ['career_video' => 'https://vimeo.com/12345678'])->assertSessionHasErrors('uploads');
    $this->put($this->edit, ($this->input)() + ['uploads' => [($this->upload)()]])->assertSessionHasErrors('uploads');
    expect(Storage::disk('local')->allFiles('career-photos'))->toBe([$path]);
    $company->planGrants()->forceCreate(['subscription_plan_id' => SubscriptionPlan::whereName('Pro')->sole()->id,
        'starts_at' => now(), 'ends_at' => now()->addDay()]);
    $this->get($public)->assertOk();
    $this->put($this->edit, ($this->input)() + ['remove' => [$id], 'career_video' => ''])->assertSessionHasNoErrors();
    $this->get($public)->assertNotFound();
    Storage::disk('local')->assertMissing($path);
    $this->get($this->url)->assertOk()->assertDontSee('Training bay')->assertDontSee('abcDEFG1234');
});

test('career changes reject stale edits, invalid media, fake locations and unauthorized owners', function () {
    $data = ($this->input)();
    foreach (['https://youtube.com.bad.test/watch?v=abcDEFG1234', 'javascript:alert(1)', 'https://vimeo.com/123/extra'] as $video) {
        $this->put($this->edit, $data + ['career_video' => $video])->assertSessionHasErrors('career_video');
    }
    $this->put($this->edit, $data + ['locations' => [['name' => 'Other', 'zip' => '99999']]])->assertSessionHasErrors('locations.0.zip');
    $this->put($this->edit, $data + ['uploads' => [['image' => UploadedFile::fake()->image('shop.jpg', 600, 400)]]])->assertSessionHasErrors('uploads.0.caption');
    $this->put($this->edit, $data + ['uploads' => [['image' => UploadedFile::fake()->create('x.svg', 5, 'image/svg+xml'), 'caption' => 'Test']]])->assertSessionHasErrors('uploads.0.image');
    $this->company->forceFill(['career_growth' => 'Current'])->save();
    $this->put($this->edit, $data + ['uploads' => [($this->upload)()]])->assertSessionHasErrors('version');
    expect(Storage::disk('local')->allFiles('career-photos'))->toBe([]);
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->edit)->assertForbidden();
    $this->put($this->edit, ($this->input)())->assertForbidden();
    $this->actingAs($this->candidate)->get($this->edit)->assertForbidden();
    $this->company->forceFill(['status' => 'suspended'])->save();
    $this->actingAs($this->owner)->put($this->edit, ($this->input)())->assertForbidden();
    expect($this->company->fresh()->career_growth)->toBe('Current');
});

test('profile media follows the company through archival and is purged with the account', function () {
    $this->put($this->edit, ($this->input)() + ['uploads' => [($this->upload)()]])->assertSessionHasNoErrors();
    $company = $this->company->refresh();
    $path = CareerMedia::path($company, $company->career_photos[0]['id']);
    $company->delete();
    Storage::disk('local')->assertExists($path);
    $this->owner->delete();
    Storage::disk('local')->assertMissing($path);
});

test('reviewed photos can be captioned without losing approval and gallery capacity includes retained images', function () {
    $this->put($this->edit, ($this->input)() + ['uploads' => [($this->upload)()]])->assertSessionHasNoErrors();
    $company = $this->company->refresh();
    $company->forceFill(['status' => 'active'])->save();
    $id = $company->career_photos[0]['id'];
    $this->put($this->edit, ($this->input)() + ['captions' => [$id => 'Our <team>']])->assertSessionHasNoErrors();
    $this->get($this->url)->assertOk()->assertSee('Our <team>')->assertDontSee('Our <team>', false);
    $this->put($this->edit, ($this->input)() + ['uploads' => array_fill(0, 6, ($this->upload)())])->assertSessionHasErrors('uploads');
    $this->put($this->edit, ($this->input)() + ['remove' => [fake()->uuid()]])->assertSessionHasErrors('remove.0');
    Storage::disk('local')->assertExists(CareerMedia::path($company, $id));
});
