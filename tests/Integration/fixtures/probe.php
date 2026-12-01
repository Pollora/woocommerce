<?php

declare(strict_types=1);
use Pollora\WooCommerce\Infrastructure\Adapters\WordPressVisitorAdapter;
use Pollora\WooCommerce\Infrastructure\Services\PrivateResponseFilter;

/*
 * Loaded as a must-use plugin: registers the package's callback, then answers each page with what
 * the framework would be told, in a header. The package's classes used here need nothing else.
 */
spl_autoload_register(static function (string $class): void {
    if (str_starts_with($class, 'Pollora\\WooCommerce\\')) {
        $file = dirname(__DIR__, 3).'/src/'.str_replace('\\', '/', substr($class, strlen('Pollora\\WooCommerce\\'))).'.php';

        if (is_file($file)) {
            require $file;
        }
    }
});

add_filter('pollora/route/private_response', (new PrivateResponseFilter(
    new WordPressVisitorAdapter,
))->mark(...), 10, 1);

add_filter('redirect_canonical', '__return_false');
// An empty cart is otherwise sent away from the checkout page before the probe answers.
add_filter('woocommerce_checkout_redirect_empty_cart', '__return_false');

// After WooCommerce's own template_redirect callbacks, the last of which runs at 999.
add_action('template_redirect', static function (): void {
    header('X-Private-Response: '.(apply_filters('pollora/route/private_response', false) === true ? 'yes' : 'no'));
    exit;
}, 2000);
