<?php

declare(strict_types=1);

/*
 * Runs apart from the unit tests (phpunit.integration.xml): nothing here is doubled.
 * WP_PATH names a throwaway WordPress with WooCommerce active; the suite changes its options and content.
 */
require_once __DIR__.'/fixtures/Shop.php';
