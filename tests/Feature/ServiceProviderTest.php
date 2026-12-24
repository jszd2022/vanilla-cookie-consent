<?php

use JSzD\VanillaCookieConsent\Cookies;
use JSzD\VanillaCookieConsent\CookiesRegistrar;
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

it('provides the cookies registrar singleton', function() {
    Cookies::boot();

    Cookies::essentials()->session();

    expect($categories = (CookiesRegistrarFactory::getInstance())->getCategories())->toHaveLength(1)
        ->and($category = $categories[0])->toBeInstanceOf(EssentialCookiesCategory::class)
        ->and($category->getCookies())->toHaveLength(2);
});
