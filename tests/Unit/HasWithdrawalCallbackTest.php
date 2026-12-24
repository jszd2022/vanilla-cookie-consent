<?php

use JSzD\VanillaCookieConsent\Consent;
use JSzD\VanillaCookieConsent\Cookie;

it('can define a withdrawal callback', function () {
    $callbackWasCalled = false;
    $cookie = new Cookie();
    $cookie->withdrawn(function (Consent $consent) use (&$callbackWasCalled) {
        $callbackWasCalled = true;
        $consent->forgetCookie('_custom_tracker');
    });

    $cookies = $cookie->getWithdrawalResult()->getCookies();

    expect($cookie->hasWithdrawalCallback())->toBeTrue()
        ->and($callbackWasCalled)->toBeTrue()
        ->and($cookies[0]->getName())->toBe('_custom_tracker')
        ->and($cookies[0]->getMinutes())->toBeLessThan(0);
});

it('can expire configured cookies when consent is withdrawn', function () {
    $cookie = new Cookie();
    $cookie->withdrawCookies(['_tracker', '_analytics'], '/tracking', '.example.com');

    $cookies = $cookie->getWithdrawalResult()->getCookies();

    expect(array_map(fn($cookie) => $cookie->getName(), $cookies))->toBe(['_tracker', '_analytics'])
        ->and($cookies[0]->getPath())->toBe('/tracking')
        ->and($cookies[0]->getDomain())->toBe('.example.com')
        ->and($cookies[0]->getMinutes())->toBeLessThan(0);
});