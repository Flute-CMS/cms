<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Optimize;

use Flute\Core\Optimize\OptimizeService;
use Flute\Tests\Support\FluteTestCase;

final class OptimizeServiceTest extends FluteTestCase
{
    public function test_imported_short_names_resolve_to_their_classes(): void
    {
        $root = sys_get_temp_dir() . '/flute-optimize-' . bin2hex(random_bytes(6));
        mkdir($root . '/bootstrap', 0o775, true);
        file_put_contents($root . '/bootstrap/app.php', implode("\n", [
            '<?php',
            'use Flute\Core\ServiceProviders\CacheServiceProvider;',
            'use Flute\Core\ServiceProviders\QueueServiceProvider as Queue;',
            '$app->serviceProvider(CacheServiceProvider::class)',
            '    ->serviceProvider(Queue::class)',
            '    ->serviceProvider(\Flute\Core\ServiceProviders\CronServiceProvider::class);',
        ]));

        $classes = ( new OptimizeService($root . '/') )->discoverProviderClasses();

        @unlink($root . '/bootstrap/app.php');
        @rmdir($root . '/bootstrap');
        @rmdir($root);

        self::assertSame(
            [
                'Flute\Core\ServiceProviders\CacheServiceProvider',
                'Flute\Core\ServiceProviders\QueueServiceProvider',
                'Flute\Core\ServiceProviders\CronServiceProvider',
            ],
            $classes,
        );
    }

    public function test_every_provider_of_the_real_bootstrap_is_found(): void
    {
        $classes = ( new OptimizeService(self::projectPath('') . '/') )->discoverProviderClasses();

        self::assertGreaterThan(50, count($classes));
        self::assertSame([], array_values(array_filter($classes, static fn(string $c): bool => !class_exists($c))));
    }
}
