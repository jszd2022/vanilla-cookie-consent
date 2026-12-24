<?php

use JSzD\VanillaCookieConsent\Cookies;
use JSzD\VanillaCookieConsent\EssentialCookiesCategory;
use JSzD\VanillaCookieConsent\Factories\CookiesRegistrarFactory;
use JSzD\VanillaCookieConsent\Factories\SingletonFactory;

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

it('transfers method calls to the registrar', function() {
    Cookies::boot();

    Cookies::essentials()->session();
    Cookies::essentials()->name('foo')->duration(120);

    expect($categories = (CookiesRegistrarFactory::getInstance())->getCategories())->toHaveLength(1)
        ->and($category = $categories[0])->toBeInstanceOf(EssentialCookiesCategory::class)
        // // session, foo & cookie_consent cookie
        ->and($category->getCookies())->toHaveLength(3);
});
