<?php

use JSzD\VanillaCookieConsent\Consent;
use JSzD\VanillaCookieConsent\Cookie;
use JSzD\VanillaCookieConsent\Cookies;
use JSzD\VanillaCookieConsent\Factories\CookiesManagerFactory;
use JSzD\VanillaCookieConsent\Factories\CookiesRegistrarFactory;
use JSzD\VanillaCookieConsent\Factories\SingletonFactory;
use JSzD\VanillaCookieConsent\Http\Controllers\ResetController;
use JSzD\VanillaCookieConsent\Http\HttpResponse;

beforeEach(function () {
    static $server;
    static $cookies;

    $server ??= $_SERVER;
    $cookies ??= $_COOKIE;

    $instances = new ReflectionProperty(SingletonFactory::class, 'instances');
    $instances->setValue(null, []);

    $_SERVER = $server;
    $_COOKIE = $cookies;
});

it('runs withdrawal callbacks and expires their cookies when resetting consent', function () {
    $callbackWasCalled = false;
    $cookieName = 'reset_test_' . uniqid();
    $withdrawnCookieName = '_' . $cookieName;

    Cookies::boot();

    $registrar = CookiesRegistrarFactory::getInstance();
    $categoryKey = 'reset_category_' . uniqid();
    $registrar->category($categoryKey);
    $registrar->{$categoryKey}()->cookie(function (Cookie $cookie) use (&$callbackWasCalled, $cookieName, $withdrawnCookieName) {
        $cookie->name($cookieName)->duration(60)->withdrawn(function (Consent $consent) use (&$callbackWasCalled, $withdrawnCookieName) {
            $callbackWasCalled = true;
            $consent->forgetCookie($withdrawnCookieName);
        });
    });

    $_SERVER['HTTP_ACCEPT'] = 'application/json';
    $response = (new ResetController())->handle();

    $responseCookiesProperty = new ReflectionProperty(HttpResponse::class, 'cookies');
    $responseCookies = [];
    foreach ($responseCookiesProperty->getValue($response) as $paths) {
        foreach ($paths as $cookies) {
            foreach ($cookies as $cookie) {
                $responseCookies[] = $cookie;
            }
        }
    }

    $responseCookieNames = array_map(fn($cookie) => $cookie->getName(), $responseCookies);
    $withdrawnCookie = array_values(array_filter($responseCookies, fn($cookie) => $cookie->getName() === $withdrawnCookieName))[0] ?? null;

    expect($callbackWasCalled)->toBeTrue()
        ->and($responseCookieNames)->toContain($withdrawnCookieName)
        ->and($responseCookieNames)->toContain(lcc_config('cookie.name'))
        ->and($withdrawnCookie?->getMinutes())->toBeLessThan(0);
});