<?php

use App\Enums\PromotionType;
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
        ->assertSee('value="standard" checked', false)->assertSee('$9.75')->assertSee('$19')->assertSee('$5')
        ->assertDontSee('<form', false);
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
