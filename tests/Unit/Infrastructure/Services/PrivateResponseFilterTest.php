<?php

declare(strict_types=1);

use Brain\Monkey\Filters;
use Brain\Monkey\Functions;
use Pollora\WooCommerce\Infrastructure\Adapters\WordPressVisitorAdapter;
use Pollora\WooCommerce\Infrastructure\Services\PrivateResponseFilter;

/**
 * The filter, with the response headers PHP would send: `headers_list()` is empty in CLI.
 *
 * @param  list<string>  $headers
 */
function privateResponseFilter(array $headers = []): PrivateResponseFilter
{
    return new PrivateResponseFilter(new WordPressVisitorAdapter(fn (): array => $headers));
}

/**
 * A WooCommerce whose session answers `has_session()`.
 */
function shopWithSession(bool $hasSession): stdClass
{
    return (object) ['session' => new class($hasSession)
    {
        public function __construct(private readonly bool $hasSession) {}

        public function has_session(): bool
        {
            return $this->hasSession;
        }
    }];
}

describe('PrivateResponseFilter', function (): void {
    beforeEach(function (): void {
        if (! defined('COOKIEHASH')) {
            define('COOKIEHASH', 'abc');
        }

        $_COOKIE = [];
        $_GET = [];
        $this->wpOptions = [];

        Functions\when('is_user_logged_in')->justReturn(false);
        Functions\when('WC')->justReturn(shopWithSession(false));
        Functions\when('is_cart')->justReturn(false);
        Functions\when('is_checkout')->justReturn(false);
        Functions\when('is_account_page')->justReturn(false);
        Functions\when('get_option')->alias(fn (string $name): mixed => $this->wpOptions[$name] ?? false);
    });

    afterEach(function (): void {
        $_COOKIE = [];
        $_GET = [];
    });

    test('leaves an anonymous visitor without cart or session to the shared cache', function (): void {
        $_COOKIE = ['woocommerce_geo_hash' => 'f00', 'wordpress_test_cookie' => '1'];

        expect(privateResponseFilter(['Content-Type: text/html', 'Set-Cookie: other=1'])->mark(false))->toBeFalse();
    });

    test('marks the response of a guest who holds a WooCommerce cookie', function (string $cookie): void {
        $_COOKIE[$cookie] = '1';

        expect(privateResponseFilter()->mark(false))->toBeTrue();
    })->with(['woocommerce_items_in_cart', 'woocommerce_cart_hash', 'wp_woocommerce_session_abc', 'woocommerce_recently_viewed']);

    test('marks the response of the request that created the session', function (): void {
        Functions\when('WC')->justReturn(shopWithSession(true));

        expect(privateResponseFilter()->mark(false))->toBeTrue();
    });

    test('marks a response that sets or deletes a WooCommerce cookie', function (string $header): void {
        expect(privateResponseFilter(['X-Powered-By: PHP', $header])->mark(false))->toBeTrue();
    })->with([
        'set' => 'Set-Cookie: wp_woocommerce_session_abc=t_1%7C2; path=/; HttpOnly',
        'delete' => 'set-cookie: woocommerce_items_in_cart=0; expires=Thu, 01-Jan-1970 00:00:01 GMT',
    ]);

    test('follows a session cookie name the project filtered', function (): void {
        Filters\expectApplied('woocommerce_cookie')->with('wp_woocommerce_session_abc')->andReturn('my_session');
        $_COOKIE['my_session'] = 'x';

        expect(privateResponseFilter()->mark(false))->toBeTrue();
    });

    test('ignores a session cookie name that is not a string', function (): void {
        Filters\expectApplied('woocommerce_cookie')->andReturn(['nope']);

        expect(privateResponseFilter()->mark(false))->toBeFalse();
    });

    test('copes with a WooCommerce that has no session, or one it cannot ask', function (mixed $woocommerce): void {
        Functions\when('WC')->justReturn($woocommerce);

        expect(privateResponseFilter()->mark(false))->toBeFalse();
    })->with([
        'not loaded' => null,
        'no session' => fn (): stdClass => (object) ['session' => null],
        'custom session handler' => fn (): stdClass => (object) ['session' => new stdClass],
    ]);

    test('marks the cart, checkout and account pages', function (string $condition): void {
        Functions\when($condition)->justReturn(true);

        expect(privateResponseFilter()->mark(false))->toBeTrue();
    })->with(['is_cart', 'is_checkout', 'is_account_page']);

    test('marks a visit through the private link of a store coming soon', function (string $carriedBy): void {
        $this->wpOptions = ['woocommerce_coming_soon' => 'yes', 'woocommerce_private_link' => 'yes'];

        match ($carriedBy) {
            'link' => $_GET['woo-share'] = 'key',
            'cookie' => $_COOKIE['woo-share'] = 'key',
        };

        expect(privateResponseFilter()->mark(false))->toBeTrue();
    })->with(['link', 'cookie']);

    test('ignores the private link when it opens nothing', function (array $options): void {
        $this->wpOptions = $options;
        $_COOKIE['woo-share'] = 'key';

        expect(privateResponseFilter()->mark(false))->toBeFalse();
    })->with([
        'store live' => [['woocommerce_coming_soon' => 'no', 'woocommerce_private_link' => 'yes']],
        'private link off' => [['woocommerce_coming_soon' => 'yes', 'woocommerce_private_link' => 'no']],
    ]);

    test('leaves a logged-in user to the framework', function (): void {
        Functions\when('is_user_logged_in')->justReturn(true);
        Functions\when('WC')->justReturn(shopWithSession(true));
        $_COOKIE['woocommerce_items_in_cart'] = '1';

        expect(privateResponseFilter()->mark(false))->toBeFalse();
    });

    test('never undoes the mark of another callback', function (): void {
        expect(privateResponseFilter()->mark(true))->toBeTrue();
    });

    test('passes on the value it received', function (): void {
        expect(privateResponseFilter()->mark(null))->toBeNull()
            ->and(privateResponseFilter()->mark(0))->toBe(0)
            ->and(privateResponseFilter()->mark('1'))->toBe('1');
    });

    test('reads the headers PHP is about to send by default', function (): void {
        expect((new PrivateResponseFilter(new WordPressVisitorAdapter))->mark(false))->toBeFalse();
    });
});
