<?php

use App\Models\Employer;
use App\Models\State;
use App\Models\User;
use App\Models\ZipCode;
use App\Services\CareerMedia;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

test('mobile employers can remove a location and keep the right workplace details on the remaining site', function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    $owner = User::factory()->create()->assignRole('employer');
    $company = Employer::factory()->active()->for($owner)->create(['name' => 'Summit Motors']);
    $this->actingAs($owner);
    $page = visit('/companies')->on()->mobile()->click('Career page')
        ->check('input[name=keep_careers_live][type=checkbox]')
        ->click('#automotive-workplace summary')
        ->fill('input[name="workplace[service_bays]"]', '12')
        ->check('#automotive-workplace input[value=diagnostics]')
        ->fill('textarea[name="workplace[training_notes]"]', 'Paid classes on Fridays')
        ->press('Add location')->press('Add location')
        ->fill('input[name="locations[1][name]"]', 'Service center')
        ->fill('input[name="locations[1][zip]"]', '92555')
        ->click('fieldset:nth-of-type(2) summary')
        ->check('fieldset:nth-of-type(2) input[value=lockers]')
        ->fill('input[name="locations[1][workplace][technicians]"]', '8')
        ->click('fieldset:first-of-type button')
        ->assertScript('document.querySelector(\'input[name="locations[0][workplace][technicians]"]\').value === "8"')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
    // The in-process browser server only parses URL-encoded forms.
    $page->script('document.querySelector("form[enctype]").removeAttribute("enctype")');
    $page->press('Save career page')->assertSeeIn('.portal-toast', 'Career page saved.')
        ->click('#automotive-workplace summary')->assertChecked('#automotive-workplace input[value=diagnostics]')
        ->click('fieldset .facility-editor > summary')->assertChecked('fieldset input[value=lockers]')->assertNoJavaScriptErrors();
    expect($company->refresh()->career_locations[0]['workplace'])->toMatchArray(['technicians' => 8, 'features' => ['lockers']]);
    auth()->logout();
    visit('/companies/'.$company->profile_slug)->on()->mobile()->click('a[href="#facilities"]')
        ->assertSeeIn('#facilities', 'Paid classes on Fridays')->assertSeeIn('#facilities', 'Diagnostic scan tools')
        ->click('#facilities details:last-child summary')->assertSeeIn('#facilities', 'Employee lockers')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});

test('gallery tags survive a location rename and visitors can enlarge the photo from its workplace', function () {
    State::insert(['code' => 'CA', 'name' => 'California']);
    ZipCode::insert(['code' => '92555', 'state_code' => 'CA', 'city' => 'Moreno Valley', 'aliases' => '[]']);
    Storage::fake('local');
    $owner = User::factory()->create()->assignRole('employer');
    $photo = (string) Str::uuid();
    $site = Str::random(24);
    $company = Employer::factory()->active()->for($owner)->create([
        'keep_careers_live' => true,
        'career_locations' => [['id' => $site, 'name' => 'East shop', 'city' => 'Moreno Valley', 'state' => 'CA', 'zip' => '92555']],
        'career_photos' => [['id' => $photo, 'caption' => 'The alignment rack']],
    ]);
    Storage::disk('local')->put(CareerMedia::path($company, $photo), UploadedFile::fake()->image('shop.jpg', 500, 400)->get());
    $this->actingAs($owner);
    $selector = 'select[name="photo_sites['.$photo.']"]';
    $page = visit('/companies')->on()->mobile()->click('Career page')
        ->select($selector, $site)->fill('input[name="locations[0][name]"]', 'East service bays')
        ->press('Add photo')->select('select[name="uploads[1][site]"]', $site)
        ->assertScript('document.querySelector(\'select[name="uploads[1][site]"]\').selectedOptions[0].textContent.includes("East service bays")')
        ->press('Remove last upload');
    $page->script('document.querySelector("form[enctype]").removeAttribute("enctype")');
    $page->press('Save career page')->assertSeeIn('.portal-toast', 'Career page saved.')
        ->assertScript('document.querySelector(\'select[name^="photo_sites"]\').value === "'.$site.'"')
        ->press('Remove location')->assertScript('document.querySelector(\'select[name^="photo_sites"]\').value === ""')
        ->assertNoJavaScriptErrors();
    auth()->logout();
    visit('/companies/'.$company->profile_slug)->on()->mobile()
        ->assertSeeIn('.facility-photo-label', 'East service bays')
        ->click('.facility-thumbnails button')->assertSeeIn('dialog[open]', 'The alignment rack · East service bays')
        ->click('dialog[open] button')->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->assertNoJavaScriptErrors();
});
