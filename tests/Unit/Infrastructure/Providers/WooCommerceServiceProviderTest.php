<?php

declare(strict_types=1);

use Illuminate\Config\Repository;
use Illuminate\Contracts\Container\Container;
use Illuminate\Contracts\Container\ContextualBindingBuilder;
use Illuminate\Contracts\Events\Dispatcher as EventDispatcher;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Pollora\Hook\Domain\Contract\Action;
use Pollora\Hook\Domain\Contract\Filter;
use Pollora\Hook\Domain\Contract\HookInterface;
use Pollora\View\Domain\Contracts\TemplateFinderInterface;
use Pollora\WooCommerce\Application\UseCases\RegisterWooCommerceHooksUseCase;
use Pollora\WooCommerce\Domain\Contracts\ComingSoonHandlerInterface;
use Pollora\WooCommerce\Domain\Contracts\TemplateResolverInterface;
use Pollora\WooCommerce\Domain\Contracts\WooCommerceEnvironmentInterface;
use Pollora\WooCommerce\Domain\Contracts\WooCommerceIntegrationInterface;
use Pollora\WooCommerce\Domain\Contracts\WooCommerceServiceInterface;
use Pollora\WooCommerce\Domain\Services\WooCommerceService;
use Pollora\WooCommerce\Events\WooCommerceEventDispatcher;
use Pollora\WooCommerce\Infrastructure\Adapters\WordPressWooCommerceAdapter;
use Pollora\WooCommerce\Infrastructure\Contracts\WooCommerceAdapterInterface;
use Pollora\WooCommerce\Infrastructure\Providers\WooCommerceServiceProvider;
use Pollora\WooCommerce\Infrastructure\Services\WooCommerce;
use Pollora\WooCommerce\Infrastructure\Services\WooCommerceTemplateResolver;

/**
 * The session groups the provider excludes. One test defines WC_SESSION_CACHE_GROUP, which stays defined for
 * the rest of the process: in a random order, the tests that run after it see the renamed group too.
 *
 * @return list<mixed>
 */
function excludedSessionGroups(): array
{
    return [
        'wc_session_id',
        'wc_cache_*',
        ...(defined('WC_SESSION_CACHE_GROUP') ? [constant('WC_SESSION_CACHE_GROUP')] : []),
    ];
}

describe('WooCommerceServiceProvider', function (): void {
    beforeEach(function (): void {
        $this->container = new WooCommerceTestContainer;
        $this->container->instance('config', new Repository);
        $this->provider = new WooCommerceServiceProvider($this->container);
    });

    test('keeps the shopper session groups out of the object cache prefetch', function (): void {
        $this->provider->register();

        expect($this->container->get('config')->get('pollora.object-cache.prefetch.exclude_groups'))
            ->toBe(excludedSessionGroups());
    });

    test('adds to the groups the object cache already excludes, without repeating one', function (): void {
        $this->container->get('config')->set('pollora.object-cache.prefetch.exclude_groups', ['userlogins', 'wc_session_id']);

        $this->provider->register();
        (new WooCommerceServiceProvider($this->container))->register();

        expect($this->container->get('config')->get('pollora.object-cache.prefetch.exclude_groups'))
            ->toBe(['userlogins', ...excludedSessionGroups()]);
    });

    test('drops what is not a group name from the setting', function (): void {
        $this->container->get('config')->set('pollora.object-cache.prefetch.exclude_groups', [['nested'], 'userlogins']);

        $this->provider->register();

        expect($this->container->get('config')->get('pollora.object-cache.prefetch.exclude_groups'))
            ->toBe(['userlogins', ...excludedSessionGroups()]);
    });

    test('replaces a setting that is not a list', function (): void {
        $this->container->get('config')->set('pollora.object-cache.prefetch.exclude_groups', 'userlogins');

        $this->provider->register();

        expect($this->container->get('config')->get('pollora.object-cache.prefetch.exclude_groups'))
            ->toBe(excludedSessionGroups());
    });

    test('reports a config binding that is not a repository', function (): void {
        $this->container->instance('config', new stdClass);

        expect(fn () => $this->provider->register())
            ->toThrow(LogicException::class, 'The "config" binding of the application is not a configuration repository.');
    });

    test('can register domain services', function (): void {
        $this->provider->register();

        expect($this->container->has(WooCommerceService::class))->toBeTrue();
    });

    test('can register infrastructure services', function (): void {
        $this->container->instance(TemplateFinderInterface::class, Mockery::mock(TemplateFinderInterface::class));
        $this->container->instance(ViewFactory::class, Mockery::mock(ViewFactory::class));

        $this->provider->register();

        expect($this->container->has(WordPressWooCommerceAdapter::class))->toBeTrue();
        expect($this->container->has(WooCommerceIntegrationInterface::class))->toBeTrue();
        expect($this->container->has(TemplateResolverInterface::class))->toBeTrue();
    });

    test('binds the environment port to the WordPress adapter', function (): void {
        $this->provider->register();

        expect($this->container->get(WooCommerceEnvironmentInterface::class))
            ->toBeInstanceOf(WordPressWooCommerceAdapter::class)
            ->toBe($this->container->get(WordPressWooCommerceAdapter::class));
    });

    test('binds each contract to the class it replaces, and the environment to the adapter contract', function (): void {
        $this->provider->register();

        expect($this->container->get(WooCommerceServiceInterface::class))->toBe($this->container->get(WooCommerceService::class))
            ->and($this->container->get(WooCommerceAdapterInterface::class))->toBe($this->container->get(WordPressWooCommerceAdapter::class))
            ->and($this->container->get(WooCommerceEnvironmentInterface::class))->toBe($this->container->get(WooCommerceAdapterInterface::class));
    });

    test('can register application services', function (): void {
        $this->container->instance(Action::class, Mockery::mock(Action::class));
        $this->container->instance(Filter::class, Mockery::mock(Filter::class));
        $this->container->instance(WooCommerceIntegrationInterface::class, Mockery::mock(WooCommerceIntegrationInterface::class));
        $this->container->instance(TemplateResolverInterface::class, Mockery::mock(TemplateResolverInterface::class));

        $this->provider->register();

        expect($this->container->has(RegisterWooCommerceHooksUseCase::class))->toBeTrue();
    });

    test('maintains backward compatibility bindings', function (): void {
        $this->container->instance(TemplateFinderInterface::class, Mockery::mock(TemplateFinderInterface::class));
        $this->container->instance(ViewFactory::class, Mockery::mock(ViewFactory::class));

        $this->provider->register();

        expect($this->container->has('Pollora\\ThirdParty\\WooCommerce\\WooCommerce'))->toBeTrue();
        expect($this->container->has('Pollora\\ThirdParty\\WooCommerce\\View\\WooCommerceTemplateResolver'))->toBeTrue();
    });

    test('can resolve woocommerce integration service', function (): void {
        $this->container->instance(TemplateFinderInterface::class, Mockery::mock(TemplateFinderInterface::class));
        $this->container->instance(ViewFactory::class, Mockery::mock(ViewFactory::class));
        $this->container->instance(WooCommerceService::class, new WooCommerceService);
        $this->container->instance(WordPressWooCommerceAdapter::class, new WordPressWooCommerceAdapter);

        $this->provider->register();

        $service = $this->container->get(WooCommerceIntegrationInterface::class);
        expect($service)->toBeInstanceOf(WooCommerce::class);
    });

    test('can resolve template resolver service', function (): void {
        $this->container->instance(TemplateFinderInterface::class, Mockery::mock(TemplateFinderInterface::class));
        $this->container->instance(ViewFactory::class, Mockery::mock(ViewFactory::class));
        $this->container->instance(WooCommerceService::class, new WooCommerceService);

        $this->provider->register();

        $service = $this->container->get(TemplateResolverInterface::class);
        expect($service)->toBeInstanceOf(WooCommerceTemplateResolver::class);
    });

    test('can resolve use case with all dependencies', function (): void {
        $this->container->instance(Action::class, Mockery::mock(Action::class));
        $this->container->instance(Filter::class, Mockery::mock(Filter::class));
        $this->container->instance(TemplateFinderInterface::class, Mockery::mock(TemplateFinderInterface::class));
        $this->container->instance(ViewFactory::class, Mockery::mock(ViewFactory::class));
        $this->container->instance(WooCommerceService::class, new WooCommerceService);
        $this->container->instance(WordPressWooCommerceAdapter::class, new WordPressWooCommerceAdapter);

        $this->provider->register();

        $useCase = $this->container->get(RegisterWooCommerceHooksUseCase::class);
        expect($useCase)->toBeInstanceOf(RegisterWooCommerceHooksUseCase::class);
    });

    test('registers the WordPress hooks before any service provider boots', function (): void {
        $this->provider->register();

        $hooks = [];
        $action = Mockery::mock(Action::class);
        $action->shouldReceive('add')->andReturnUsing(function (string $hook) use (&$hooks): HookInterface {
            $hooks[] = $hook;

            return Mockery::mock(HookInterface::class);
        });

        $this->container->instance(Action::class, $action);
        $filters = [];
        $filter = Mockery::mock(Filter::class);
        $filter->shouldReceive('add')->andReturnUsing(function (string $hook) use (&$filters): HookInterface {
            $filters[] = $hook;

            return Mockery::mock(HookInterface::class);
        });
        $this->container->instance(Filter::class, $filter);
        $this->container->singleton(WooCommerceEventDispatcher::class, fn (): WooCommerceEventDispatcher => new WooCommerceEventDispatcher(Mockery::mock(EventDispatcher::class), $action));
        $this->container->instance(TemplateFinderInterface::class, Mockery::mock(TemplateFinderInterface::class));
        $this->container->instance(ViewFactory::class, Mockery::mock(ViewFactory::class));
        $this->container->instance(WooCommerceIntegrationInterface::class, Mockery::mock(WooCommerceIntegrationInterface::class));
        $this->container->instance(TemplateResolverInterface::class, Mockery::mock(TemplateResolverInterface::class));
        $this->container->instance(ComingSoonHandlerInterface::class, Mockery::mock(ComingSoonHandlerInterface::class));

        $this->container->fireBootingCallbacks();

        expect($hooks)->toContain('plugins_loaded', 'woocommerce_order_status_changed')
            ->and($filters)->toBe(['pollora/route/private_response']);
    });

    test('registers the dispatcher of the WooCommerce events', function (): void {
        $this->provider->register();

        expect($this->container->has(WooCommerceEventDispatcher::class))->toBeTrue();
    });

    test('gives Route::wp the WooCommerce conditions', function (): void {
        $this->provider->register();

        $conditions = $this->container->get('config')->get('wordpress.plugin_conditions.woocommerce');

        expect($conditions)->toMatchArray([
            'is_shop' => 'shop',
            'is_cart' => 'cart',
            'is_checkout' => 'checkout',
            'is_wc_endpoint_url' => 'wc_endpoint',
        ]);
    });

    test('gives Route::wp every default WooCommerce condition and no other', function (): void {
        $this->provider->register();

        expect($this->container->get('config')->get('wordpress.plugin_conditions.woocommerce'))->toBe([
            'is_shop' => 'shop',
            'is_product' => 'product',
            'is_cart' => 'cart',
            'is_checkout' => 'checkout',
            'is_account_page' => 'account',
            'is_product_category' => 'product_category',
            'is_product_tag' => 'product_tag',
            'is_wc_endpoint_url' => 'wc_endpoint',
        ]);
    });

    test('keeps the defaults when the project\'s own conditions are set to null', function (): void {
        $this->container->get('config')->set('wordpress.plugin_conditions.woocommerce', null);

        $this->provider->register();

        expect($this->container->get('config')->get('wordpress.plugin_conditions.woocommerce'))
            ->toHaveKey('is_shop', 'shop')
            ->toHaveCount(8);
    });

    test('lets a project\'s own WooCommerce conditions win', function (): void {
        $this->container->get('config')->set('wordpress.plugin_conditions.woocommerce', [
            'is_shop' => 'boutique',
            'is_subscription' => 'subscription',
        ]);

        $this->provider->register();

        $conditions = $this->container->get('config')->get('wordpress.plugin_conditions.woocommerce');

        expect($conditions['is_shop'])->toBe('boutique')
            ->and($conditions['is_subscription'])->toBe('subscription')
            ->and($conditions['is_cart'])->toBe('cart');
    });

    test('follows a session group the project renamed', function (): void {
        if (! defined('WC_SESSION_CACHE_GROUP')) {
            define('WC_SESSION_CACHE_GROUP', 'my_session_group');
        }

        $this->provider->register();

        expect($this->container->get('config')->get('pollora.object-cache.prefetch.exclude_groups'))
            ->toBe(['wc_session_id', 'wc_cache_*', constant('WC_SESSION_CACHE_GROUP')]);
    });
});

// Extend TestContainer to support singleton behavior for service provider tests
class WooCommerceTestContainer extends TestContainer implements Container
{
    private array $singletons = [];

    private array $services = [];

    /** @var list<callable> */
    private array $bootingCallbacks = [];

    public function booting(callable $callback): void
    {
        $this->bootingCallbacks[] = $callback;
    }

    public function fireBootingCallbacks(): void
    {
        foreach ($this->bootingCallbacks as $callback) {
            $callback($this);
        }
    }

    public function singleton($abstract, $concrete = null): void
    {
        if ($concrete instanceof Closure) {
            $this->singletons[$abstract] = $concrete;
        } elseif ($concrete === null) {
            $this->singletons[$abstract] = (fn ($container): object => new $abstract);
        } else {
            $this->services[$abstract] = $concrete;
        }
    }

    public function get(string $serviceClass): ?object
    {
        if (isset($this->singletons[$serviceClass])) {
            if (! isset($this->services[$serviceClass])) {
                $factory = $this->singletons[$serviceClass];
                $this->services[$serviceClass] = $factory($this);
            }

            return $this->services[$serviceClass];
        }

        return parent::get($serviceClass);
    }

    public function make($abstract, array $parameters = []): ?object
    {
        if (is_string($abstract)) {
            return $this->get($abstract);
        }

        return null;
    }

    public function has(string $serviceClass): bool
    {
        return isset($this->services[$serviceClass]) || isset($this->singletons[$serviceClass]);
    }

    public function bound($abstract): bool
    {
        return $this->has($abstract);
    }

    public function alias($abstract, $alias): void {}

    public function tag($abstracts, $tags): void {}

    public function tagged($tag): iterable
    {
        return [];
    }

    public function bind($abstract, $concrete = null, $shared = false): void
    {
        if ($shared) {
            $this->singleton($abstract, $concrete);
        } else {
            $this->services[$abstract] = $concrete;
        }
    }

    public function bindIf($abstract, $concrete = null, $shared = false): void
    {
        if (! $this->bound($abstract)) {
            $this->bind($abstract, $concrete, $shared);
        }
    }

    public function scoped($abstract, $concrete = null): void
    {
        $this->singleton($abstract, $concrete);
    }

    public function scopedIf($abstract, $concrete = null): void
    {
        if (! $this->bound($abstract)) {
            $this->scoped($abstract, $concrete);
        }
    }

    public function singletonIf($abstract, $concrete = null): void
    {
        if (! $this->bound($abstract)) {
            $this->singleton($abstract, $concrete);
        }
    }

    public function extend($abstract, Closure $closure): void {}

    public function when($concrete): ContextualBindingBuilder
    {
        throw new Exception('when() not implemented in test container');
    }

    public function factory($abstract): Closure
    {
        return fn (): ?object => $this->make($abstract);
    }

    public function flush(): void
    {
        $this->services = [];
        $this->singletons = [];
    }

    public function resolved($abstract): bool
    {
        return isset($this->services[$abstract]);
    }

    public function resolving($abstract, ?Closure $callback = null): void {}

    public function afterResolving($abstract, ?Closure $callback = null): void {}

    public function call($callback, array $parameters = [], $defaultMethod = null)
    {
        if (is_callable($callback)) {
            return call_user_func_array($callback, $parameters);
        }

        throw new Exception('call() not fully implemented in test container');
    }

    public function bindMethod($method, $callback): void {}

    public function addContextualBinding($concrete, $abstract, $implementation): void {}

    public function beforeResolving($abstract, $callback = null): void {}
}
