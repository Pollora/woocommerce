<?php

declare(strict_types=1);

/*
 * What the package answers `pollora/route/private_response`, against a real WordPress and WooCommerce.
 * The header the visitor receives is the framework's work and is not tested here.
 */
beforeAll(function (): void {
    $GLOBALS['shop'] = new Shop;
});

afterAll(function (): void {
    $GLOBALS['shop']->close();
});

it('leaves a visitor without cart or session to the shared cache', function (): void {
    $shop = $GLOBALS['shop'];

    expect($shop->get('')['private'])->toBe('no')
        ->and($shop->get('post_type=product&p='.$shop->ids['product'])['private'])->toBe('no');
});

it('marks the request that creates the session, then the visits that carry it', function (): void {
    $shop = $GLOBALS['shop'];

    $added = $shop->get('add-to-cart='.$shop->ids['product']);

    expect($added['private'])->toBe('yes')
        ->and(array_keys($added['cookies']))->toContain('woocommerce_items_in_cart', 'woocommerce_cart_hash')
        ->and(preg_grep('/^wp_woocommerce_session_/', array_keys($added['cookies'])))->toHaveCount(1)
        ->and($shop->get('', $added['cookies'])['private'])->toBe('yes');

    // The session cookie alone, as WooCommerce signed it.
    $session = array_filter($added['cookies'], static fn (string $name): bool => str_starts_with($name, 'wp_woocommerce_session_'), ARRAY_FILTER_USE_KEY);

    expect($shop->get('', $session)['private'])->toBe('yes');
});

it('marks the cart, checkout and account pages of a visitor without cookies', function (string $page): void {
    $shop = $GLOBALS['shop'];

    expect($shop->get('page_id='.$shop->ids[$page])['private'])->toBe('yes');
})->with(['cart', 'checkout', 'account']);
