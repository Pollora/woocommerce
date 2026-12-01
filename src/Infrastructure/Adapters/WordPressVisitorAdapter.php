<?php

declare(strict_types=1);

namespace Pollora\WooCommerce\Infrastructure\Adapters;

use Closure;
use Pollora\WooCommerce\Domain\Models\VisitorFootprint;

/**
 * Reads, from WordPress and WooCommerce, what makes the current visit personal.
 *
 * @internal
 */
final readonly class WordPressVisitorAdapter
{
    /**
     * Query parameter and cookie WooCommerce's private link carries the share key in.
     */
    private const string SHARE_KEY_NAME = 'woo-share';

    /**
     * @param  (Closure(): array<int, string>)|null  $sentHeaders  The headers PHP is about to send; `headers_list()` by default
     */
    public function __construct(private ?Closure $sentHeaders = null) {}

    /**
     * Whether WooCommerce is loaded and the visitor is not logged in.
     *
     * A logged-in user is left to the framework, which never offers their pages to a shared cache.
     */
    public function isShopGuest(): bool
    {
        return function_exists('WC') && function_exists('is_user_logged_in') && ! is_user_logged_in();
    }

    /**
     * Describe the current visit. Only meaningful once the response has been built.
     */
    public function footprint(): VisitorFootprint
    {
        return new VisitorFootprint(
            cookies: [...array_map(strval(...), array_keys($_COOKIE)), ...$this->pendingCookieNames()],
            sessionCookie: $this->sessionCookieName(),
            hasSession: $this->hasSession(),
            onPersonalPage: $this->onPersonalPage(),
            usesShareLink: $this->usesShareLink(),
        );
    }

    /**
     * Names of the cookies the response sets or deletes: a cache must not replay them to others.
     *
     * @return list<string>
     */
    private function pendingCookieNames(): array
    {
        $names = [];

        foreach ($this->sentHeaders instanceof Closure ? ($this->sentHeaders)() : headers_list() as $header) {
            if (preg_match('/^Set-Cookie:\s*([^=;]+)=/i', $header, $matches) === 1) {
                $names[] = $matches[1];
            }
        }

        return $names;
    }

    /**
     * The session cookie's name, built as WC_Session_Handler builds it.
     */
    private function sessionCookieName(): string
    {
        $hash = defined('COOKIEHASH') ? constant('COOKIEHASH') : null;

        if (! is_string($hash)) {
            return '';
        }

        $name = apply_filters('woocommerce_cookie', 'wp_woocommerce_session_'.$hash);

        return is_string($name) ? $name : '';
    }

    /**
     * Ask WooCommerce's session, which also knows a session created during this request:
     * its cookie is then only in the response.
     */
    private function hasSession(): bool
    {
        $woocommerce = WC();
        // Read as a value: the stubs declare the property always set, which it is not outside the front end.
        $session = is_object($woocommerce) ? (get_object_vars($woocommerce)['session'] ?? null) : null;

        return is_object($session) && method_exists($session, 'has_session') && (bool) $session->has_session();
    }

    private function onPersonalPage(): bool
    {
        foreach (['is_cart', 'is_checkout', 'is_account_page'] as $condition) {
            if (function_exists($condition) && $condition()) {
                return true;
            }
        }

        return false;
    }

    /**
     * Whether the visit carries the private link of a store in Coming Soon mode.
     *
     * The key is not compared: a wrong one only costs its sender a cached page.
     */
    private function usesShareLink(): bool
    {
        if (! isset($_GET[self::SHARE_KEY_NAME]) && ! isset($_COOKIE[self::SHARE_KEY_NAME])) {
            return false;
        }

        return get_option('woocommerce_coming_soon') === 'yes' && get_option('woocommerce_private_link') === 'yes';
    }
}
