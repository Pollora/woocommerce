<?php

declare(strict_types=1);

// Run as its own process: one product, WooCommerce's pages, a live store. Prints their ids as JSON.
require $argv[1].'/wp-load.php';

if (! function_exists('WC')) {
    fwrite(STDOUT, 'WooCommerce is not active.');
    exit(1);
}

WC_Install::create_pages();
update_option('woocommerce_coming_soon', 'no');

$product = new WC_Product_Simple;
$product->set_name('Probe product');
$product->set_regular_price('10');
$product->set_status('publish');

echo "\n".json_encode([
    'product' => $product->save(),
    'cart' => wc_get_page_id('cart'),
    'checkout' => wc_get_page_id('checkout'),
    'account' => wc_get_page_id('myaccount'),
]);
