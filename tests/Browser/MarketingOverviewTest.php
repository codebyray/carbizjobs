<?php

test('visitors can preview candidate tools on mobile and start a free candidate account', function () {
    visit('/')->on()->mobile()->click('.board-join a:first-child')
        ->assertPathIs('/for-candidates')
        ->assertVisible('#preview-matches')
        ->click('label:has([value=applications])')->assertVisible('#preview-applications')
        ->click('label:has([value=interviews])')->assertVisible('#preview-interviews')
        ->click('label:has([value=offers])')->assertVisible('#preview-offers')
        ->assertScript('document.documentElement.scrollWidth <= window.innerWidth')
        ->click('.hiring-start .board-button')->assertQueryStringHas('role', 'candidate')
        ->assertChecked('input[type=radio][value=candidate]')->assertNoJavaScriptErrors();
});

test('the public navigation links to free accounts and an expanded employer tour', function () {
    visit('/')->resize(1440, 900)->assertSee('Free candidate account')
        ->click('#public-navigation a[href$="/for-candidates"]')->assertVisible('.candidate-preview')
        ->click('.board-actions .board-button')->assertPathIs('/employers')
        ->assertSee('Free employer account')->assertSee('Compare finalists')
        ->click('.hiring-actions a:first-child')->assertQueryStringHas('role', 'employer')
        ->assertChecked('input[type=radio][value=employer]')->assertNoJavaScriptErrors();
});
