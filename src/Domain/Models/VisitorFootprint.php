<?php

declare(strict_types=1);

namespace Pollora\WooCommerce\Domain\Models;

/**
 * What a guest's visit says about the page being answered: is it theirs alone?
 *
 * @internal
 */
final readonly class VisitorFootprint
{
    /**
     * Cookies whose presence makes WooCommerce render something of the visitor's own.
     */
    private const array PERSONAL_COOKIES = [
        'woocommerce_items_in_cart',
        'woocommerce_cart_hash',
        // Read by the "Recently viewed products" widget; set only while it is active.
        'woocommerce_recently_viewed',
    ];

    /**
     * @param  list<string>  $cookies  Names of the cookies the request holds and of those the response sets or deletes
     * @param  string  $sessionCookie  Name of WooCommerce's session cookie, empty when unknown
     * @param  bool  $hasSession  WooCommerce holds a session, possibly one this request created
     * @param  bool  $onPersonalPage  Cart, checkout or account page
     * @param  bool  $usesShareLink  Sees a store hidden by Coming Soon mode through its private link
     */
    public function __construct(
        private array $cookies = [],
        private string $sessionCookie = '',
        private bool $hasSession = false,
        private bool $onPersonalPage = false,
        private bool $usesShareLink = false,
    ) {}

    /**
     * Whether the response must be kept out of shared caches.
     */
    public function isPersonal(): bool
    {
        return $this->hasSession
            || $this->onPersonalPage
            || $this->usesShareLink
            || array_intersect($this->cookies, [...self::PERSONAL_COOKIES, $this->sessionCookie]) !== [];
    }
}
