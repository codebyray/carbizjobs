<?php

use App\Jobs\SubscribeToNewsletter;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;

beforeEach(function () {
    config(['services.emailoctopus.api_key' => 'test-only', 'services.emailoctopus.list_id' => '4dad1234-e49a-443f-968e-c549ac41fffe']);
});

test('the responsive footer keeps visitors on the job board while they subscribe', function () {
    Http::fake(['https://api.emailoctopus.com/*' => Http::response([], 201)]);
    $page = visit('/jobs')->assertVisible('#newsletter-email')
        ->assertAttribute('.board-footer .footer-credit', 'href', 'https://codebyray.com/');
    foreach ([1536, 1081, 820, 768, 390, 320] as $width) {
        $page->resize($width, 1200)
            ->assertScript('document.querySelector(".board-footer").scrollWidth <= window.innerWidth');
    }
    $page->fill('#newsletter-email', 'reader@example.org')->press('Subscribe')
        ->assertSeeIn('.portal-toast', 'We received your newsletter request')->assertValue('#newsletter-email', '')
        ->assertPathIs('/jobs')->assertNoJavaScriptErrors();
    Http::assertSentCount(1);
});

test('newsletter failure leaves the submitted address available for retry', function () {
    Http::fake(['https://api.emailoctopus.com/*' => Http::response([], 503)]);
    visit('/employers')->on()->mobile()->fill('#newsletter-email', 'reader@example.org')->press('Subscribe')
        ->assertSeeIn('.portal-toast', 'unavailable')->assertValue('#newsletter-email', 'reader@example.org')
        ->assertPathIs('/employers')->assertNoJavaScriptErrors();
});

test('the optional newsletter checkbox survives registration validation', function () {
    Notification::fake();
    Queue::fake();
    visit('/register?role=candidate')->on()->mobile()
        ->assertNotChecked('newsletter')->check('newsletter')->fill('name', 'Avery Example')
        ->fill('email', 'avery@example.org')->fill('password', 'password')->fill('password_confirmation', 'different')
        ->click('[data-test=register-user-button]')->assertSee('confirmation')->assertChecked('newsletter')
        ->fill('password', 'password')->fill('password_confirmation', 'password')
        ->click('[data-test=register-user-button]')->assertSee('Resend verification email')
        ->assertNoJavaScriptErrors();
    Queue::assertPushed(SubscribeToNewsletter::class, 1);
});
