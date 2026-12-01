<?php

declare(strict_types=1);

namespace Pollora\WooCommerce\Infrastructure\Services;

use Pollora\WooCommerce\Infrastructure\Adapters\WordPressVisitorAdapter;

/**
 * Callback of the framework's `pollora/route/private_response` filter.
 *
 * The framework offers the pages of anonymous visitors to shared caches. A guest with a cart
 * is anonymous too: their pages are marked private. A framework without the filter never calls this.
 *
 * @internal
 */
final readonly class PrivateResponseFilter
{
    public function __construct(private WordPressVisitorAdapter $visitor) {}

    /**
     * Return `true` for a guest's personal response, and otherwise the value received,
     * so that the mark of another callback is never undone.
     */
    public function mark(mixed $private = false): mixed
    {
        if ((bool) $private || ! $this->visitor->isShopGuest()) {
            return $private;
        }

        return $this->visitor->footprint()->isPersonal() ? true : $private;
    }
}
