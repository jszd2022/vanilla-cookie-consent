<?php

namespace JSzD\VanillaCookieConsent\Services;

use InvalidArgumentException;
use JSzD\VanillaCookieConsent\ConsentResponse;
use JSzD\VanillaCookieConsent\Cookie;
use JSzD\VanillaCookieConsent\Cookies;
use JSzD\VanillaCookieConsent\CookiesGroup;
use JSzD\VanillaCookieConsent\CookiesRegistrar;
use JSzD\VanillaCookieConsent\Factories\CookiesRegistrarFactory;
use JSzD\VanillaCookieConsent\Http\HttpRequest;
use JSzD\VanillaCookieConsent\Http\HttpCookie as HttpCookie;
use function filemtime;

/**
 * @mixin CookiesRegistrar
 */
class CookiesManager {


    /**
     * The user's current consent preferences.
     */
    protected ?array $preferences = null;

    /**
     * Create a new Service Manager instance.
     */
    public function __construct() {
        $request = new HttpRequest();
        CookiesRegistrarFactory::getInstance()->essentials()->consent();
        $this->preferences = $this->getCurrentConsentSettings($request);
    }

    /**
     * Retrieve the eventual existing cookie data.
     */
    protected function getCurrentConsentSettings(HttpRequest $request): ?array {
        $preferences = ($raw = $request->cookie(lcc_config('cookie.name')))
            ? json_decode($raw, true)
            : null;

        if (!$preferences || !is_int($preferences['consent_at'] ?? null)) {
            return null;
        }

        // Check duration in case application settings have changed since the cookie was set.
        if ($preferences['consent_at'] + (lcc_config('cookie.duration') * 60) < time()) {
            return null;
        }

        return $preferences;
    }

    /**
     * Create fresh cookie data for the given consented categories.
     */
    protected function makeConsentSettings(array $categories): array {
        return array_reduce(CookiesRegistrarFactory::getInstance()
            ->getCategories(), function ($values, $category) use ($categories) {
            $state = in_array($category->key(), $categories);
            return array_reduce($category->getCookies(), function ($values, $cookie) use ($state) {
                $values[$cookie->name] = $state;
                return $values;
            }, $values);
        }, ['consent_at' => time()]);
    }

    /**
     * Transfer all undefined method calls to the registrar.
     */
    public function __call(string $method, array $arguments) {
        return CookiesRegistrarFactory::getInstance()->$method(...$arguments);
    }

    /**
     * Check if the current preference settings are enough. If not,
     * the cookie preferences notice should be displayed again.
     */
    public function shouldDisplayNotice(): bool {
        if (!$this->preferences) {
            return true;
        }

        // Check if each defined cookie hasn't been shown to the user yet.
        return array_reduce(CookiesRegistrarFactory::getInstance()->getCategories(), function ($state, $category) {
            return $state || array_reduce($category->getCookies(), function (bool $state, Cookie $cookie) {
                    return $state || !array_key_exists($cookie->name, $this->preferences);
                }, false);
        }, false);
    }

    /**
     * Check if the user has given explicit consent for a specific cookie.
     */
    public function hasConsentFor(string $key): bool {
        if (!$this->preferences) {
            return false;
        }

        $groups = array_reduce(CookiesRegistrarFactory::getInstance()
            ->getCategories(), function ($results, $category) use ($key) {
            return array_reduce($category->getDefined(), function (array $results, Cookie|CookiesGroup $instance) use ($key) {
                if (is_a($instance, CookiesGroup::class) && $instance->name === $key) {
                    $results[] = $instance;
                }
                return $results;
            }, $results);
        }, []);

        $cookies = $groups
            ? array_unique(array_reduce($groups, fn($cookies, $group) => array_merge($cookies, array_map(fn($cookie) => $cookie->name, $group->getCookies())), []))
            : [$key];

        foreach ($cookies as $cookie) {
            if (!$this->preferences[$cookie] ?? false) return false;
        }

        return true;
    }

    /**
     * Handle the incoming consent preferences accordingly.
     */
    public function accept(string|array $categories = '*'): ConsentResponse {
        if (!is_array($categories) || !$categories) {
            $categories = array_map(fn($category) => $category->key(), CookiesRegistrarFactory::getInstance()
                ->getCategories());
        }

        $previousPreferences = $this->preferences;
        $this->preferences = $this->makeConsentSettings($categories);

        $response = $this->getConsentResponse();
        if ($previousPreferences) {
            $withdrawalResponse = $this->getWithdrawalResponseFor($previousPreferences, $this->preferences);
            $response->attachCookies($withdrawalResponse->getResponseCookies());
        }
        $response->attachCookie($this->makeConsentCookie());

        return $response;
    }

    /**
     * Call all registered withdrawal callbacks and gather their cookies.
     */
    public function getWithdrawalResponse(): ConsentResponse {
        return array_reduce(CookiesRegistrarFactory::getInstance()->getCategories(), function ($response, $category) {
            return array_reduce($category->getDefined(), function (ConsentResponse $response, Cookie|CookiesGroup $instance) {
                return $response->handleWithdrawal($instance);
            }, $response);
        }, new ConsentResponse());
    }

    /**
     * Call withdrawal callbacks for items whose consent changed from granted to denied.
     */
    protected function getWithdrawalResponseFor(array $previousPreferences, array $newPreferences): ConsentResponse {
        return array_reduce(CookiesRegistrarFactory::getInstance()->getCategories(), function ($response, $category) use ($previousPreferences, $newPreferences) {
            return array_reduce($category->getDefined(), function (ConsentResponse $response, Cookie|CookiesGroup $instance) use ($previousPreferences, $newPreferences) {
                $cookies = $instance instanceof CookiesGroup ? $instance->getCookies() : [$instance];

                $wasConsented = $cookies && array_reduce($cookies, fn($consented, $cookie) => $consented && boolval($previousPreferences[$cookie->name] ?? false), true);
                $isConsented = $cookies && array_reduce($cookies, fn($consented, $cookie) => $consented && boolval($newPreferences[$cookie->name] ?? false), true);

                return $wasConsented && !$isConsented
                    ? $response->handleWithdrawal($instance)
                    : $response;
            }, $response);
        }, new ConsentResponse());
    }

    /**
     * Call all the consented cookie callbacks and gather their
     * scripts and/or cookies that should be returned along the
     * current request's response.
     */
    protected function getConsentResponse(): ConsentResponse {
        return array_reduce(CookiesRegistrarFactory::getInstance()->getCategories(), function ($response, $category) {
            return array_reduce($category->getDefined(), function (ConsentResponse $response, Cookie|CookiesGroup $instance) {
                return $this->hasConsentFor($instance->name)
                    ? $response->handleConsent($instance)
                    : $response;
            }, $response);
        }, new ConsentResponse());
    }

    /**
     * Create a new cookie instance for the given consented categories.
     */
    protected function makeConsentCookie(): HttpCookie {
        return HttpCookie::make(
            name: lcc_config('cookie.name'),
            value: json_encode($this->preferences),
            minutes: lcc_config('cookie.duration'),
            domain: lcc_config('cookie.domain'),
            secure: lcc_config('cookie.secure'),
        );
    }

    /**
     * Output all the scripts for the current consent state.
     */
    public function renderScripts(bool $withDefault = true): string {
        $output = $this->shouldDisplayNotice()
            ? $this->getNoticeScripts($withDefault)
            : $this->getConsentedScripts($withDefault);

        if (strlen($output)) {
            $output = '<!-- Cookie Consent -->' . $output;
        }

        return $output;
    }

    public function getNoticeScripts(bool $withDefault): string {
        return $withDefault ? $this->getDefaultScriptTag() : '';
    }

    protected function getConsentedScripts(bool $withDefault): string {
        $output = $this->getNoticeScripts($withDefault);

        foreach ($this->getConsentResponse()->getResponseScripts() ?? [] as $tag) {
            $output .= $tag;
        }

        return $output;
    }

    protected function getDefaultScriptTag(): string {
        return '<script '
            . 'src="' . lcc_route('script') . '?id='
            . md5(filemtime(LCC_ROOT . '/resources/js/script.js')) . '" '
            . 'defer'
            . '></script>';
    }

    /**
     * Output the consent alert/modal for the current consent state.
     */
    public function renderView(): string {
        return $this->shouldDisplayNotice()
            ? $this->getNoticeMarkup()
            : '';
    }

    public function getNoticeMarkup(): string {
        return lcc_render_view('cookies', [
            'cookies' => CookiesRegistrarFactory::getInstance(),
            'policy'  => lcc_config('policy'),
        ]);
    }

    /**
     * Output a single cookie consent action button.
     */
    public function renderButton(string $action, ?string $label = null, array $attributes = []): string {
        $url = match ($action) {
            'accept-all' => lcc_route('accept-all'),
            'accept-essentials' => lcc_route('accept-essentials'),
            'accept-configuration' => lcc_route('accept-configuration'),
            'reset' => lcc_route('reset'),
            default => null,
        };

        if (!$url) {
            throw new InvalidArgumentException('Cookie consent action "' . $action . '" does not exist. Try one of these: "accept-all", "accept-essentials", "accept-configuration", "reset".');
        }

        $attributes = array_merge([
            'method'             => 'post',
            'data-cookie-action' => $action,
        ], $attributes);

        if (!($attributes['class'] ?? null)) {
            $attributes['class'] = 'cookiebtn';
        }

        $basename = explode(' ', $attributes['class'])[0];

        $attributes = implode(
            ' ',
            array_map(
                fn($value, $attribute) => $attribute . '="' . $value . '"',
                $attributes,
                array_keys($attributes)
            )
        );

        return lcc_render_view('button', [
            'url'        => $url,
            'label'      => $label ?? $action,
            'attributes' => $attributes,
            'basename'   => $basename,
        ]);
    }

    /**
     * Output a table with all the cookie infos.
     */
    public function renderInfo(): string {
        return lcc_render_view('info', [
            'cookies' => CookiesRegistrarFactory::getInstance(),
        ]);
    }

    public function replaceInfoTag(string $wysiwyg): string {
        $cookieConsentInfo = lcc_render_view('info', [
            'cookies' => CookiesRegistrarFactory::getInstance(),
        ]);

        $formattedString = preg_replace(
            [
                '/\<(\w)[^\>]+\>\@cookieconsentinfo\<\/\1\>/',
                '/\@cookieconsentinfo/',
            ],
            $cookieConsentInfo,
            $wysiwyg,
        );

        return $formattedString;
    }
}