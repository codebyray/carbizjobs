<?php

use App\Models\Employer;
use App\Models\PlatformSetting;
use App\Models\SubscriptionPlan;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    $this->url = route('pricing');
    config([
        'promotions.subscriptions' => true,
        'promotions.stripe_secret' => 'sk_test_fixture',
        'promotions.webhook_secret' => 'whsec_fixture',
    ]);
});

test('public employer pricing is discoverable and compares monthly and annual terms without starting checkout', function () {
    expect($this->url)->toBe('https://carbizjobs.test/pricing');
    foreach (['app', 'admin'] as $host) {
        $this->get("https://$host.carbizjobs.test/pricing")->assertNotFound();
    }
    $this->get(route('employers'))->assertSee('href="'.$this->url.'">Compare plans', false);
    $this->get(route('home'))->assertSee('href="'.$this->url.'">Employer pricing', false);
    $page = $this->get($this->url)->assertOk()->assertHeaderMissing('X-Robots-Tag')
        ->assertSee('rel="canonical" href="'.$this->url.'"', false)
        ->assertSee('name="interval" value="month" checked', false)->assertSee('name="interval" value="year"', false)
        ->assertSeeInOrder(['$0', '$29', '$290', 'Save $58', '$79', '$790', 'Save $158'])
        ->assertSee('6 monthly promotion credits')->assertSee('20 monthly promotion credits')
        ->assertSee('Do unused promotion credits roll over?')->assertSee('Checkout is in test mode')
        ->assertSee('href="'.route('register', ['role' => 'employer']).'">Post a job free', false)
        ->assertDontSee('sk_test_fixture')->assertDontSee('whsec_fixture');
    $doc = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
    expect($doc->querySelectorAll('form')->length)->toBe(1)
        ->and($doc->querySelector('#feedback-dialog form')?->getAttribute('action'))->toBe(route('feedback.store'));
    expect($doc->querySelectorAll('.pricing-card')->length)->toBe(3)
        ->and($doc->querySelectorAll('table thead th')->length)->toBe(4);
    $this->assertDatabaseCount('plan_billings', 0);
    $this->assertDatabaseCount('job_orders', 0);
});

test('catalog changes control prices, savings, features, allowances and placement terms', function () {
    SubscriptionPlan::whereName('Premium')->update(['available' => false]);
    $plan = SubscriptionPlan::whereName('Pro')->sole();
    $plan->forceFill([
        'name' => 'Dealer & Shop', 'monthly_cents' => 2415, 'annual_cents' => 24999,
        'featured_credits' => 9, 'team_seats' => 7, 'monthly_contacts' => 53, 'bulk_actions' => true,
    ])->save();
    PlatformSetting::findOrFail(1)->forceFill(['options' => [
        'enforce_plans' => true, 'listing_days' => 45, 'featured_cents' => 1775, 'featured_days' => 12,
    ]])->save();
    $page = $this->get($this->url)->assertOk()->assertDontSee('Premium')->assertSee('Dealer & Shop')
        ->assertSee('$24.15')->assertSee('$249.99')->assertSee('Save $39.81')->assertSee('14 monthly promotion credits')
        ->assertSee('7 additional team seats')->assertSee('53 candidate contacts')->assertSee('free for 45 days')
        ->assertSee('$17.75')->assertSee('results for 12 days')->assertDontSee('temporarily waived');
    $doc = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
    expect($doc->querySelectorAll('table thead th')->length)->toBe(3)
        ->and($doc->querySelector('tbody:first-of-type tr:last-child td:last-child')->textContent)->toContain('Included')
        ->and(trim($doc->querySelector('tbody:last-of-type tr:nth-child(3) td:last-child')->textContent))->toBe('9');
    $plan->forceFill(['annual_cents' => 30000])->save();
    $this->get($this->url)->assertOk()->assertSee('$300')->assertDontSee('Save $');
});

test('paused settings and a free-only catalog do not offer unavailable purchases or registration', function () {
    PlatformSetting::findOrFail(1)->forceFill(['options' => [
        'employer_registration' => false, 'posting' => false, 'paid_upgrades' => false, 'candidate_directory' => false,
    ]])->save();
    config(['promotions.subscriptions' => false]);
    $this->get($this->url)->assertOk()->assertSee('New subscriptions are currently paused')
        ->assertSee('Employer registration is temporarily paused')->assertSee('New job postings are temporarily paused')
        ->assertSee('temporarily waived')->assertDontSee('Advanced candidate search')
        ->assertDontSee('promotion credit')->assertDontSee('Promote a live job')->assertDontSee('Checkout is in test mode')
        ->assertDontSee(route('register', ['role' => 'employer']))->assertDontSee('Create employer account');
    SubscriptionPlan::where('is_free', false)->update(['available' => false]);
    $this->get($this->url)->assertOk()->assertSee('No credit card required')->assertDontSee('name="interval"', false)
        ->assertDontSee('How does annual billing work?')->assertDontSee('Premium')->assertDontSee('New subscriptions');
});

test('promotion credits remain visible when card payments are unavailable', function () {
    config(['promotions.stripe_secret' => null]);
    $this->get($this->url)->assertOk()->assertSee('New subscriptions are currently paused')
        ->assertSee('One-time purchases are currently paused')->assertSee('Monthly promotion credits')
        ->assertDontSee('Create employer account')->assertDontSee('Featured · $')->assertSee('Post a job free');
});

test('employers can review the same plan and interval in their account without billing side effects', function () {
    $owner = User::factory()->create()->assignRole('employer');
    Employer::factory()->active()->for($owner)->create(['name' => 'Private company']);
    $plan = SubscriptionPlan::whereName('Pro')->sole();
    $review = route('employer.plan', ['interval' => 'year']);
    $this->actingAs($owner)->get($this->url)->assertOk()->assertSee(route('employer.listings.create'))
        ->assertSee($review.'#plan-'.$plan->id)->assertDontSee('Private company')->assertDontSee('Create employer account');
    $this->get($review)->assertOk()->assertSee('id="plan-'.$plan->id.'"', false)->assertSee('annual: true');
    $this->get(route('employer.plan'))->assertOk()->assertSee('annual: false');
    $this->assertDatabaseCount('plan_billings', 0);
});

test('other signed in accounts get guidance without access to employer billing', function (string $role) {
    $this->actingAs(User::factory()->create()->assignRole($role))->get($this->url)->assertOk()
        ->assertSee('Posting and plan management require an employer account')
        ->assertDontSee(route('employer.plan'))->assertDontSee(route('employer.listings.create'))
        ->assertDontSee(route('register', ['role' => 'employer']));
})->with(['candidate', 'admin']);
