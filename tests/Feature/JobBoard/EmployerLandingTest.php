<?php

use App\Enums\PromotionType;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->url = route('employers');
});

test('employer information is discoverable on the public host and links to employer registration', function () {
    expect($this->url)->toBe('https://carbizjobs.test/employers');
    $this->get('https://app.carbizjobs.test/employers')->assertNotFound();
    $this->get('https://admin.carbizjobs.test/employers')->assertNotFound();
    foreach (['home', 'jobs.index', 'companies.index'] as $page) {
        $this->get(route($page))->assertOk()->assertSee('href="'.$this->url.'"', false)->assertSee('For employers')
            ->assertDontSee('hiring.showModal');
    }

    $register = route('register', ['role' => 'employer']);
    $this->get($this->url)->assertOk()->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('rel="canonical" href="'.$this->url.'"', false)->assertDontSee('noindex')
        ->assertSee('href="'.$register.'">Post a Job Free', false)
        ->assertSee('30 days')->assertSee('application or job details page')
        ->assertDontSee(route('employer.listings.create'));
    $this->get(route('sitemap'))->assertSee('<loc>'.$this->url.'</loc>', false);
    $form = HTMLDocument::createFromString($this->get($register)->assertOk()->getContent(), LIBXML_NOERROR);
    expect($form->querySelector('input[name="role"][checked]')?->getAttribute('value'))->toBe('employer');
});

test('the listing comparison follows checkout prices and availability without starting a purchase', function () {
    config([
        'promotions.prices' => ['highlighted' => 975, 'featured' => 1900, 'bump' => 500],
        'promotions.stripe_secret' => null,
    ]);
    $page = $this->get($this->url)->assertOk()->assertSee('Paid upgrades are currently unavailable')
        ->assertSee('value="standard" checked', false)->assertSee('$9.75')->assertSee('$19')->assertSee('$5');
    $doc = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
    expect($doc->querySelectorAll('form')->length)->toBe(1)
        ->and($doc->querySelector('#feedback-dialog form')?->getAttribute('action'))->toBe(route('feedback.store'));
    foreach (PromotionType::cases() as $type) {
        $page->assertSee('name="placement" value="'.$type->value.'"', false)
            ->assertSee($type->label())->assertSee($type->description());
    }

    config([
        'promotions.prices.bump' => 0,
        'promotions.stripe_secret' => 'sk_test_fixture',
        'promotions.webhook_secret' => 'whsec_fixture',
    ]);
    $this->get($this->url)->assertOk()->assertSee('Checkout is in test mode')
        ->assertSee('Unavailable')->assertDontSee('Paid upgrades are currently unavailable');
    $this->assertDatabaseCount('job_orders', 0);
    $this->assertDatabaseCount('listing_views', 0);
});

test('employers can go straight to the existing first job flow', function () {
    $this->actingAs(User::factory()->create()->assignRole('employer'));
    $this->get($this->url)->assertOk()
        ->assertSee('href="'.route('employer.listings.create').'">Post a Job Free', false)
        ->assertDontSee('Posting requires an employer account');
    $this->get(route('employer.listings.create'))->assertRedirect(route('employer.companies.create', ['posting' => 1]));
});

test('other accounts get guidance without a link to a restricted posting form', function (string $role) {
    $this->actingAs(User::factory()->create()->assignRole($role));
    $this->get($this->url)->assertOk()->assertSee('Posting requires an employer account')
        ->assertSee(route('logout'))->assertDontSee(route('employer.listings.create'))
        ->assertDontSee(route('register', ['role' => 'employer']));
})->with(['candidate', 'admin']);

test('the hiring tour connects each control to a fictional preview without creating recruiting activity', function () {
    $response = $this->get($this->url)->assertOk()
        ->assertSee('Example')->assertSee('Summit Motor Group')->assertSee('Hire as a team')
        ->assertSee('team notes')->assertSee('Browse candidates')->assertSee('Job views by day')
        ->assertSee('accepted your contact request')->assertSee('Offer extended')->assertSee('Resume attached')
        ->assertSee('Shop interview')->assertDontSee(route('employer.applicants.index'));
    $page = HTMLDocument::createFromString($response->getContent(), LIBXML_NOERROR);
    $controls = $page->querySelectorAll('#hiring-tools input[name="tool"]');
    expect($controls->length)->toBe(6)
        ->and($page->querySelector('#hiring-tools input[checked]')->getAttribute('value'))->toBe('pipeline');

    foreach ($controls as $control) {
        $id = $control->getAttribute('aria-controls');
        expect($id)->toBe('tour-'.$control->getAttribute('value'))
            ->and($page->getElementById($id)->getAttribute('aria-label'))->toBe(trim($control->parentNode->textContent));
    }
    foreach (['application_submissions', 'pipeline_entries', 'contact_requests', 'private_messages', 'interviews', 'listing_views'] as $table) {
        $this->assertDatabaseCount($table, 0);
    }
});

test('employer plan pricing comes from the lowest visible paid plan only when subscriptions are available', function () {
    config([
        'promotions.subscriptions' => true,
        'promotions.stripe_secret' => 'sk_test_fixture',
        'promotions.webhook_secret' => 'whsec_fixture',
    ]);
    SubscriptionPlan::whereName('Pro')->update(['available' => false]);
    SubscriptionPlan::whereName('Premium')->update(['monthly_cents' => 7150]);
    $this->get($this->url)->assertOk()->assertSee('$71.50 per month')
        ->assertDontSee('$29 per month')->assertSee(route('pricing'));
    config(['promotions.subscriptions' => false]);
    $this->get($this->url)->assertOk()->assertDontSee('Paid plans start at')->assertSee(route('pricing'));
    config(['promotions.subscriptions' => true]);
    SubscriptionPlan::where('is_free', false)->update(['available' => false]);
    $this->get($this->url)->assertOk()->assertDontSee('Paid plans start at')->assertSee('Post a Job Free');
    $this->assertDatabaseCount('plan_billings', 0);
});

test('the landing page respects directory, upgrade and registration switches while existing employers can still post', function () {
    $settings = PlatformSetting::findOrFail(1);
    $settings->forceFill(['options' => ['candidate_directory' => false, 'paid_upgrades' => false, 'employer_registration' => false]])->save();
    $this->get($this->url)->assertOk()->assertDontSee('Candidate search')->assertDontSee('tour-search')
        ->assertDontSee(route('candidates.index'))->assertDontSee('name="placement"', false)
        ->assertDontSee('Post a Job Free')->assertDontSee(route('register', ['role' => 'employer']))
        ->assertSee('Employer registration is temporarily paused')->assertSee(route('login'))->assertSee('Quick Apply');
    $this->actingAs(User::factory()->create()->assignRole('employer'))->get($this->url)
        ->assertSee('Post a Job Free')->assertSee(route('employer.listings.create'));
    $settings->forceFill(['options' => ['posting' => false]])->save();
    $this->get($this->url)->assertOk()->assertSee('New job postings are temporarily paused')
        ->assertDontSee('Post a Job Free')->assertDontSee(route('employer.listings.create'))
        ->assertSee(route('info.contact'))->assertSee(route('pricing'));
});
