<?php

declare(strict_types=1);

use Pollora\WooCommerce\Domain\Models\VisitorFootprint;

describe('VisitorFootprint', function (): void {
    test('is not personal for a visitor who left nothing behind', function (): void {
        expect((new VisitorFootprint)->isPersonal())->toBeFalse()
            ->and((new VisitorFootprint(['wordpress_test_cookie', 'woocommerce_geo_hash'], 'wp_woocommerce_session_abc'))->isPersonal())->toBeFalse();
    });

    test('is personal with one of WooCommerce\'s personal cookies', function (string $cookie): void {
        expect((new VisitorFootprint(['other', $cookie], 'wp_woocommerce_session_abc'))->isPersonal())->toBeTrue();
    })->with([
        'woocommerce_items_in_cart',
        'woocommerce_cart_hash',
        'woocommerce_recently_viewed',
        'wp_woocommerce_session_abc',
    ]);

    test('is personal with a session, on a personal page or through the share link', function (VisitorFootprint $footprint): void {
        expect($footprint->isPersonal())->toBeTrue();
    })->with([
        'session' => fn (): VisitorFootprint => new VisitorFootprint(hasSession: true),
        'personal page' => fn (): VisitorFootprint => new VisitorFootprint(onPersonalPage: true),
        'share link' => fn (): VisitorFootprint => new VisitorFootprint(usesShareLink: true),
    ]);
});
