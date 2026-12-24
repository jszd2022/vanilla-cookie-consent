<?php

use JSzD\VanillaCookieConsent\Cookie;
use JSzD\VanillaCookieConsent\Cookies;
use JSzD\VanillaCookieConsent\CookiesGroup;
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
    $responseCookies = $response->getResponseCookies();
    $responseCookieNames = array_map(fn($cookie) => $cookie->getName(), $responseCookies);
    $withdrawnCookie = array_values(array_filter($responseCookies, fn($cookie) => $cookie->getName() === $withdrawnCookieName))[0] ?? null;

    expect($responseCookieNames)->toContain($withdrawnCookieName)
        ->and($withdrawnCookie?->getMinutes())->toBeLessThan(0);
});

it('does not withdraw cookies before consent has previously been recorded', function () {
    Cookies::boot();
    unset($_COOKIE[lcc_config('cookie.name')]);

    $cookieName = 'initial_consent_test_' . uniqid();
    $withdrawnCookieName = '_' . $cookieName;
    $categoryKey = 'initial_consent_category_' . uniqid();

    $registrar = CookiesRegistrarFactory::getInstance();
    $registrar->category($categoryKey);
    $registrar->{$categoryKey}()->cookie(function (Cookie $cookie) use ($cookieName, $withdrawnCookieName) {
        $cookie->name($cookieName)->duration(60)->withdrawCookies($withdrawnCookieName);
    });

    $response = (new CookiesManager())->accept(['essentials']);
    $responseCookieNames = array_map(fn($cookie) => $cookie->getName(), $response->getResponseCookies());

    expect($responseCookieNames)->not->toContain($withdrawnCookieName);
});

it('does not withdraw cookies while their preference remains granted', function () {
    Cookies::boot();
    $cookieName = 'continued_consent_test_' . uniqid();
    $withdrawnCookieName = '_' . $cookieName;
    $categoryKey = 'continued_consent_category_' . uniqid();

    $registrar = CookiesRegistrarFactory::getInstance();
    $registrar->category($categoryKey);
    $registrar->{$categoryKey}()->cookie(function (Cookie $cookie) use ($cookieName, $withdrawnCookieName) {
        $cookie->name($cookieName)->duration(60)->withdrawCookies($withdrawnCookieName);
    });

    $_COOKIE[lcc_config('cookie.name')] = json_encode([
        'consent_at' => time(),
        $cookieName => true,
    ]);

    $response = (new CookiesManager())->accept([$categoryKey]);
    $responseCookieNames = array_map(fn($cookie) => $cookie->getName(), $response->getResponseCookies());

    expect($responseCookieNames)->not->toContain($withdrawnCookieName);
});

it('withdraws cookies for a group when its previously granted preferences are denied', function () {
    Cookies::boot();
    $firstCookieName = 'group_withdrawal_first_' . uniqid();
    $secondCookieName = 'group_withdrawal_second_' . uniqid();
    $withdrawnCookieName = '_group_withdrawal_' . uniqid();
    $categoryKey = 'group_withdrawal_category_' . uniqid();

    $registrar = CookiesRegistrarFactory::getInstance();
    $registrar->category($categoryKey);
    $registrar->{$categoryKey}()->group(function (CookiesGroup $group) use ($firstCookieName, $secondCookieName, $withdrawnCookieName) {
        $group->name('group')
            ->cookie(fn(Cookie $cookie) => $cookie->name($firstCookieName)->duration(60))
            ->cookie(fn(Cookie $cookie) => $cookie->name($secondCookieName)->duration(60))
            ->withdrawCookies($withdrawnCookieName);
    });

    $_COOKIE[lcc_config('cookie.name')] = json_encode([
        'consent_at' => time(),
        $firstCookieName => true,
        $secondCookieName => true,
    ]);

    $response = (new CookiesManager())->accept(['essentials']);
    $responseCookies = $response->getResponseCookies();
    $withdrawnCookie = array_values(array_filter($responseCookies, fn($cookie) => $cookie->getName() === $withdrawnCookieName))[0] ?? null;

    expect($withdrawnCookie)->not->toBeNull()
        ->and($withdrawnCookie?->getMinutes())->toBeLessThan(0);
});

it('does not withdraw a group when not all of its preferences were previously granted', function () {
    Cookies::boot();
    $firstCookieName = 'partial_group_withdrawal_first_' . uniqid();
    $secondCookieName = 'partial_group_withdrawal_second_' . uniqid();
    $withdrawnCookieName = '_partial_group_withdrawal_' . uniqid();
    $categoryKey = 'partial_group_withdrawal_category_' . uniqid();

    $registrar = CookiesRegistrarFactory::getInstance();
    $registrar->category($categoryKey);
    $registrar->{$categoryKey}()->group(function (CookiesGroup $group) use ($firstCookieName, $secondCookieName, $withdrawnCookieName) {
        $group->name('group')
            ->cookie(fn(Cookie $cookie) => $cookie->name($firstCookieName)->duration(60))
            ->cookie(fn(Cookie $cookie) => $cookie->name($secondCookieName)->duration(60))
            ->withdrawCookies($withdrawnCookieName);
    });

    $_COOKIE[lcc_config('cookie.name')] = json_encode([
        'consent_at' => time(),
        $firstCookieName => true,
        $secondCookieName => false,
    ]);

    $response = (new CookiesManager())->accept(['essentials']);
    $responseCookieNames = array_map(fn($cookie) => $cookie->getName(), $response->getResponseCookies());

    expect($responseCookieNames)->not->toContain($withdrawnCookieName);
});