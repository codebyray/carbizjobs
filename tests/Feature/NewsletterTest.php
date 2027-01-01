<?php

use App\Jobs\SubscribeToNewsletter;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Dom\HTMLDocument;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    $this->seed(RolesAndPermissionsSeeder::class);
    Http::preventStrayRequests();
    Notification::fake();
    Queue::fake();
    $this->list = '4dad1234-e49a-443f-968e-c549ac41fffe';
    config(['services.emailoctopus.api_key' => 'test-secret', 'services.emailoctopus.list_id' => $this->list]);
    $this->endpoint = "https://api.emailoctopus.com/lists/{$this->list}/contacts";
    $this->url = route('newsletter.store');
    $this->fields = ['role' => 'candidate', 'name' => 'Alex Rivera', 'email' => 'Alex@example.com',
        'password' => 'password', 'password_confirmation' => 'password'];
});

test('the public form uses a local endpoint and registration starts unchecked', function () {
    foreach (['home', 'jobs.index', 'employers', 'pricing'] as $route) {
        $page = $this->get(route($route))->assertOk()->assertDontSee('test-secret')->assertDontSee($this->list);
        $doc = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR);
        expect($doc->querySelector('footer.board-footer form[data-newsletter]')?->getAttribute('action'))->toBe($this->url);
    }
    $page = $this->get(route('register'))->assertOk()->assertDontSee('test-secret');
    $check = HTMLDocument::createFromString($page->getContent(), LIBXML_NOERROR)->querySelector('input[name="newsletter"]');
    expect($check->hasAttribute('checked'))->toBeFalse()->and($check->hasAttribute('required'))->toBeFalse()
        ->and($check->hasAttribute('disabled'))->toBeFalse();
});

test('the form submits once and lets the list decide whether to require confirmation', function () {
    Http::fake([$this->endpoint => Http::response(['status' => 'pending'], 201)]);
    $this->postJson($this->url, ['newsletter_email' => 'wrong'])->assertJsonValidationErrors('newsletter_email');
    $this->postJson($this->url, ['newsletter_email' => 'Alex@example.com', 'status' => 'subscribed'])->assertOk()->assertJsonStructure(['message']);
    $this->from(route('jobs.index'))->post($this->url, ['newsletter_email' => 'alex@example.com'])
        ->assertRedirect(route('jobs.index'))->assertSessionHas('notice');
    Http::assertSentCount(1);
    Http::assertSent(fn (Request $request) => $request->method() === 'POST' && $request->url() === $this->endpoint
        && $request->hasHeader('Authorization', 'Bearer test-secret') && $request->data() === ['email_address' => 'alex@example.com']);
    $this->assertGuest();
});

test('existing addresses receive the same result without updating their preferences', function () {
    Http::fake([$this->endpoint => Http::sequence()->push([], 201)->push(['type' => 'https://emailoctopus.com/api-documentation/v2#already-exists'], 422)->push([], 409)]);
    $new = $this->postJson($this->url, ['newsletter_email' => 'new@example.org'])->assertOk();
    foreach (['existing', 'unsubscribed'] as $address) {
        $this->postJson($this->url, ['newsletter_email' => $address.'@example.org'])->assertOk()->assertExactJson($new->json());
    }
    Http::assertSentCount(3);
    Http::assertNotSent(fn (Request $request) => $request->method() !== 'POST');
});

test('private provider errors are retriable and the public endpoint is throttled', function () {
    Http::fake([$this->endpoint => Http::sequence()->push(['detail' => 'private failure'], 500)->push([], 201)]);
    $data = ['newsletter_email' => 'alex@example.org'];
    $this->postJson($this->url, $data)->assertStatus(503)->assertDontSee('private failure');
    $this->postJson($this->url, $data)->assertOk();
    for ($i = 0; $i < 3; $i++) {
        $this->postJson($this->url, $data)->assertOk();
    }
    $this->postJson($this->url, $data)->assertTooManyRequests();
    Http::assertSentCount(2);
});

test('only completed registrations with affirmative consent request the newsletter', function (string $role) {
    Http::fake([$this->endpoint => Http::response([], 201)]);
    $this->post(route('register.store'), ['newsletter' => '1', 'password_confirmation' => 'bad'] + $this->fields)->assertSessionHasErrors('password');
    Queue::assertNotPushed(SubscribeToNewsletter::class);
    $this->post(route('register.store'), ['role' => $role, 'newsletter' => '1'] + $this->fields)->assertSessionHasNoErrors();
    Http::assertNothingSent();
    $job = Queue::pushed(SubscribeToNewsletter::class)->sole();
    $job->handle();
    Http::assertSent(fn (Request $request) => $request->data() === ['email_address' => 'alex@example.com']);
    $this->assertAuthenticated();
})->with(['candidate', 'employer']);

test('the default choice never signs a user up', function () {
    $this->post(route('register.store'), $this->fields)->assertSessionHasNoErrors();
    Queue::assertNotPushed(SubscribeToNewsletter::class);
    Http::assertNothingSent();
});

test('queued consent does not transfer to a different email or list', function () {
    $this->post(route('register.store'), ['newsletter' => 1] + $this->fields)->assertSessionHasNoErrors();
    $job = Queue::pushed(SubscribeToNewsletter::class)->sole();
    config(['services.emailoctopus.list_id' => 'ed7ae113-e49a-443f-968e-c549ac41fffe']);
    $job->handle();
    config(['services.emailoctopus.list_id' => $this->list]);
    User::sole()->forceFill(['email' => 'different@example.com'])->save();
    $job->handle();
    Http::assertNothingSent();
});

test('missing credentials never interrupt signup or send requests', function () {
    config(['services.emailoctopus.api_key' => '']);
    $this->get(route('register'))->assertOk()->assertDontSee('name="newsletter"', false);
    $this->get(route('home'))->assertOk()->assertDontSee('data-newsletter', false);
    $this->postJson($this->url, ['newsletter_email' => 'pat@example.org'])->assertStatus(503);
    $this->post(route('register.store'), ['newsletter' => 1] + $this->fields)->assertSessionHasNoErrors();
    Queue::assertNotPushed(SubscribeToNewsletter::class);
    Http::assertNothingSent();
});
