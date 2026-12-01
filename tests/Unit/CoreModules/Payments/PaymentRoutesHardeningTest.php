<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments;

use Flute\Core\Kernel\PageCacheStore;
use Flute\Core\Modules\Payments\Providers\PaymentServiceProvider;
use Flute\Core\Router\FailClosedRoutes;
use Flute\Core\Router\Middlewares\RateLimiterMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

/**
 * Money routes keep their protection whatever the saved config says, and are never page-cached.
 */
final class PaymentRoutesHardeningTest extends FluteTestCase
{
    /** @return iterable<string, array{0: string}> */
    public static function moneyPaths(): iterable
    {
        yield 'canonical webhook' => ['api/payments/ExampleGateway/webhook'];
        yield 'legacy webhook' => ['api/lk/handle/ExampleGateway'];
        yield 'payment start' => ['payment/tx_100'];
    }

    #[DataProvider('moneyPaths')]
    public function test_money_route_fails_closed_without_any_config_line(string $path): void
    {
        $registry = new FailClosedRoutes();
        $registry->register(...PaymentServiceProvider::FAIL_CLOSED_ROUTES);

        // A site whose config was saved before these routes existed.
        $config = ['fail_closed' => ['enabled' => true, 'routes' => ['login'], 'keys' => []]];

        self::assertTrue($this->limiter($registry, $path)->failClosed($config));
        self::assertFalse($this->limiter(new FailClosedRoutes(), $path)->failClosed($config));
    }

    /** @return iterable<string, array{0: string}> */
    public static function uncachedPages(): iterable
    {
        yield 'payment page' => ['/payment/tx_100'];
        yield 'payer return' => ['/lk/success?invoice=tx_100&sign=abc'];
        yield 'failed return' => ['/lk/fail?invoice=tx_100'];
        yield 'legacy return address' => ['/ik/success'];
        yield 'GET notification' => ['/api/payments/ExampleGateway/webhook?MERCHANT_ORDER_ID=tx_100'];
        yield 'GET notification, old address' => ['/api/lk/handle/ExampleGateway?MERCHANT_ORDER_ID=tx_100'];
    }

    #[DataProvider('uncachedPages')]
    public function test_payment_pages_and_notifications_have_no_page_cache_key(string $uri): void
    {
        self::assertNull(( new PageCacheStore() )->buildKey(FluteRequest::create($uri)));
    }

    private function limiter(FailClosedRoutes $registry, string $path): object
    {
        $factory = new RateLimiterFactory([
            'id' => 'test',
            'policy' => 'fixed_window',
            'limit' => 1,
            'interval' => '1 minute',
        ], new InMemoryStorage());

        return new class($factory, $registry, $path) extends RateLimiterMiddleware {
            public function __construct(
                RateLimiterFactory $factory,
                private FailClosedRoutes $registry,
                private string $path,
            ) {
                parent::__construct($factory);
            }

            public function failClosed(array $config): bool
            {
                return $this->shouldFailClosed(FluteRequest::create('/' . $this->path), [], $config);
            }

            protected function registeredFailClosed(): array
            {
                return $this->registry->all();
            }

            protected function routeNameOrPath(): string
            {
                return 'route_' . md5($this->path);
            }
        };
    }
}
