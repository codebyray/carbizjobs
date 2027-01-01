<?php

use App\Models\PlatformSetting;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->url = route('for-candidates');
});

test('the free candidate overview is public and leads to preselected registration', function () {
    expect($this->url)->toBe('https://carbizjobs.test/for-candidates');
    $this->get('https://app.carbizjobs.test/for-candidates')->assertNotFound();
    $this->get('https://admin.carbizjobs.test/for-candidates')->assertNotFound();
    $this->get(route('sitemap'))->assertSee('<loc>'.$this->url.'</loc>', false);
    $this->get(route('home'))->assertOk()->assertSee('Free candidate account')->assertSee('Post jobs for free');
    $signup = route('register', ['role' => 'candidate']);
    $this->get($this->url)->assertOk()->assertSee('rel="canonical" href="'.$this->url.'"', false)
        ->assertSee('href="'.$signup.'">Create free account', false)->assertSee('Private profile by default')
        ->assertSee('Quick Apply')->assertSee('Compare offers')->assertSee(route('events.index'));
    $form = HTMLDocument::createFromString($this->get($signup)->assertOk()->assertSee('Registration is free')->getContent(), LIBXML_NOERROR);
    expect($form->querySelector('input[name="role"][checked]')?->getAttribute('value'))->toBe('candidate');
});

test('candidate registration follows its own switches independently of employer signups and the directory', function () {
    $settings = PlatformSetting::findOrFail(1);
    $settings->forceFill(['options' => ['candidate_directory' => false, 'candidate_invite_only' => true]])->save();
    $this->get($this->url)->assertOk()->assertSee('Join candidate waitlist')
        ->assertSee(route('early-access', ['role' => 'candidate']))->assertDontSee(route('register', ['role' => 'candidate']))
        ->assertDontSee(route('candidates.index'));
    $settings->forceFill(['options' => ['candidate_registration' => false]])->save();
    $this->get($this->url)->assertOk()->assertSee('Candidate registration is temporarily paused')
        ->assertDontSee('Join candidate waitlist')->assertDontSee(route('register', ['role' => 'candidate']));
    $this->get(route('employers'))->assertSee(route('register', ['role' => 'employer']));
});

test('members see relevant actions without being asked to register again', function (string $role) {
    $this->actingAs(User::factory()->create()->assignRole($role));
    $page = $this->get($this->url)->assertOk()->assertDontSee('Create free account')
        ->assertDontSee(route('register', ['role' => 'candidate']))->assertSee('Browse jobs');
    if ($role === 'candidate') {
        $page->assertSee('Open my dashboard')->assertSee(route('dashboard'));
    } else {
        $page->assertDontSee('Open my dashboard');
    }
})->with(['candidate', 'employer', 'admin']);

test('employers can distinguish free hiring tools from plan features and optional placements', function () {
    $this->get(route('employers'))->assertOk()->assertSee('Free employer account')
        ->assertSee('Free accounts include job posting')->assertSee('Quick Apply')
        ->assertSee('Build a career page')->assertSee('Promote a hiring event')->assertSee('Compare finalists')
        ->assertSee('onboarding tasks')->assertSee('Paid placements are optional')->assertSee(route('pricing'));
});
