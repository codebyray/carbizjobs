<?php

use App\Models\PlatformSetting;
use App\Support\PublicInformation;

test('public information uses shared navigation and draft policies stay out of search', function () {
    $map = $this->get(route('sitemap'))->assertOk();
    foreach (config('information') as $slug => $page) {
        $url = route('info.'.$slug);
        $response = $this->get($url)->assertOk()->assertSee($page['title'])->assertSee(route('guest.support.create'))->assertSee('board-footer');
        if (PublicInformation::isDraft($slug)) {
            $response->assertSee('Draft for review')->assertHeader('X-Robots-Tag', 'noindex, nofollow');
            $map->assertDontSee($url);
        } else {
            $response->assertDontSee('Draft for review');
            $map->assertSee($url);
        }
    }
});

test('contact shows only explicitly provided public details alongside the support form', function () {
    PlatformSetting::whereKey(1)->update(['options' => ['contact_email' => 'help@example.com', 'contact_phone' => '(555) 555-1234']]);
    $this->get(route('info.contact'))->assertOk()->assertSee('mailto:help@example.com')->assertSee('tel:5555551234')->assertSee(route('guest.support.create'));
});
