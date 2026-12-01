<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Admin;

use Exception;
use Flute\Admin\Packages\Marketplace\Services\MarketplaceService;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Exception\ConnectException;
use GuzzleHttp\Psr7\Request;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use ReflectionMethod;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MarketplaceOutageTest extends IntegrationTestCase
{
    public function test_an_unreachable_api_is_not_asked_again_right_away_but_a_missing_module_trips_nothing(): void
    {
        $this->bootApp('/admin');
        $key = 'marketplace_phpunit_' . bin2hex(random_bytes(3));
        $fetch = new ReflectionMethod(MarketplaceService::class, 'fetchOrFallback');
        $service = new MarketplaceService();
        $calls = 0;
        cache()->delete('marketplace_api_down');

        try {
            $fetch->invoke($service, $key, static function () use (&$calls): array {
                $calls++;

                throw new Exception('Client error: 404 Not Found');
            });
            $fetch->invoke($service, $key, static function () use (&$calls): array {
                $calls++;

                throw new Exception('cURL error 28: timed out');
            });
            $result = $fetch->invoke($service, $key, static function () use (&$calls): array {
                $calls++;

                return ['fresh'];
            });

            self::assertSame(2, $calls);
            self::assertSame([], $result);
        } finally {
            cache()->delete('marketplace_api_down');
            cache()->delete($key);
        }
    }

    public function test_an_unreachable_platform_trips_the_same_marker(): void
    {
        $this->bootApp('/admin');
        $key = 'marketplace_phpunit_' . bin2hex(random_bytes(3));
        $fetch = new ReflectionMethod(MarketplaceService::class, 'fetchOrFallback');
        cache()->delete('marketplace_api_down');

        try {
            $fetch->invoke(new MarketplaceService(), $key, static function (): array {
                throw new ConnectException(
                    'Connection refused',
                    new Request('GET', 'https://platform.test/v2/catalog'),
                );
            });

            self::assertTrue(cache()->get('marketplace_api_down'));
        } finally {
            cache()->delete('marketplace_api_down');
            cache()->delete($key);
        }
    }
}
