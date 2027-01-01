<?php

use App\Models\Employer;
use App\Models\JobListing;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\CareerMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

beforeEach(function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $this->owner = User::factory()->create()->assignRole('employer');
    $this->company = Employer::factory()->active()->for($this->owner)->create([
        'name' => 'Summit Motors', 'culture' => 'Work alongside a master technician from your first day.',
        'benefits' => "Paid ASE exams\nTool allowance", 'description' => 'We service passenger cars and light trucks in Southern California.',
    ]);
});

test('an owner can set up a career page in the mobile company editor', function () {
    $this->actingAs($this->owner);
    $page = visit('/companies')->on()->mobile()->click('Career page')
        ->check('input[type=checkbox][name=keep_careers_live]')->fill('career_growth', 'Apprentice to shop lead')
        ->press('Add location')->press('Add location')
        ->fill('input[name="locations[1][name]"]', 'Service center')
        ->fill('input[name="locations[1][zip]"]', '92555')->assertSee('Moreno Valley, CA')
        ->click('fieldset:first-of-type button')
        ->assertScript('document.querySelector(\'input[name="locations[0][name]"]\').value === "Service center"')
        ->press('Add photo')->assertSee('Photo description')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth');
    // Pest's in-process browser server cannot parse multipart requests. Exercise the
    // text-only save here and the actual uploads in the HTTP feature tests.
    $page->script('document.querySelector("form[enctype]").removeAttribute("enctype")');
    $page->press('Save career page')->assertSeeIn('.portal-toast', 'Career page saved.')
        ->assertSee('Public')->assertNoJavaScriptErrors();
    expect($this->company->refresh()->career_locations[0]['name'])->toBe('Service center');
});

test('mobile visitors can explore a gallery and filter openings by location', function () {
    Storage::fake('local');
    $photo = (string) Str::uuid();
    Storage::disk('local')->put(CareerMedia::path($this->company, $photo), UploadedFile::fake()->image('shop.jpg', 600, 400)->get());
    $this->company->forceFill(['career_photos' => [['id' => $photo, 'caption' => 'Our service team']],
        'career_video' => 'https://vimeo.com/12345678', 'career_growth' => 'Paid certification training',
        'career_locations' => [['name' => 'Service center', 'zip' => '92555', 'city' => 'Moreno Valley', 'state' => 'CA']]])->save();
    JobListing::factory()->published()->for($this->company)->create();
    JobListing::factory()->remote()->published()->for($this->company)->create(['title' => 'Remote advisor']);
    visit('/companies/'.$this->company->profile_slug)->on()->mobile()
        ->assertSee('Watch introduction')->assertScript('document.querySelector("#workplace iframe") === null')
        ->assertSee('Remote advisor')->assertSee('Work locations')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertScript('document.querySelector(".careers-photos > button img").naturalWidth > 0')
        ->click('.careers-photos > button')->assertSeeIn('dialog[open]', 'Our service team')
        ->click('dialog[open] button')->assertScript('document.querySelector("dialog[open]") === null')
        ->click('#locations a')->assertSee('Automotive Technician')->assertDontSee('Remote advisor')
        ->assertNoJavaScriptErrors();
});
