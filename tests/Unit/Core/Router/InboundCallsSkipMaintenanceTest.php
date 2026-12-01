<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Bots\Controllers\DiscordController;
use Flute\Core\Modules\Notifications\Controllers\TelegramController;
use Flute\Core\Modules\Payments\Controllers\PaymentsApiController;
use Flute\Core\Modules\Payments\Controllers\PaymentsViewController;
use Flute\Core\Router\Annotations\Route;
use Flute\Tests\Support\FluteTestCase;
use ReflectionAttribute;
use ReflectionClass;

final class InboundCallsSkipMaintenanceTest extends FluteTestCase
{
    public function test_gateway_and_bot_callbacks_are_answered_in_maintenance_mode(): void
    {
        $seen = [];
        foreach ([
            PaymentsApiController::class,
            PaymentsViewController::class,
            TelegramController::class,
            DiscordController::class,
        ] as $class) {
            foreach (( new ReflectionClass($class) )->getMethods() as $method) {
                foreach ($method->getAttributes(Route::class, ReflectionAttribute::IS_INSTANCEOF) as $attribute) {
                    $route = $attribute->newInstance();
                    if (!in_array('csrf', $route->getWithoutMiddleware(), true)) {
                        continue;
                    }

                    $seen[] = $route->getUri();
                    self::assertContains('maintenance', $route->getWithoutMiddleware(), $route->getUri());
                }
            }
        }

        self::assertContains('/api/payments/{gateway}/webhook', $seen);
        self::assertContains('/telegram/webhook', $seen);
        self::assertContains('/discord/interactions', $seen);
    }
}
