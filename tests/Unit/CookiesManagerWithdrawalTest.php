<?php

use JSzD\VanillaCookieConsent\Cookie;
use JSzD\VanillaCookieConsent\Cookies;
use JSzD\VanillaCookieConsent\Factories\CookiesRegistrarFactory;
use JSzD\VanillaCookieConsent\Services\CookiesManager;

it('expires cookies when a previously granted preference is withdrawn', function () {
    Cookies::boot();
    $cookieName = 'withdrawal_test_' . uniqid();
    $withdrawnCookieName = '_' . $cookieName;
    $categoryKey = 'withdrawal_category_' . uniqid();

    $registrar = CookiesRegistrarFactory::getInstance();
    $registrar->category($categoryKey);
    $registrar->{$categoryKey}()->cookie(function (Cookie $cookie) use ($cookieName, $withdrawnCookieName) {
        $cookie->name($cookieName)->duration(60)->withdrawCookies($withdrawnCookieName);
    });

    $_COOKIE[lcc_config('cookie.name')] = json_encode([
        'consent_at' => time(),
        $cookieName => true,
    ]);

    $response = (new CookiesManager())->accept(['essentials']);
    $responseCookieNames = array_map(fn($cookie) => $cookie->getName(), $response->getResponseCookies());

    expect($responseCookieNames)->toContain($withdrawnCookieName);
});