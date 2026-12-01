<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Translation;

use Flute\Core\Modules\Translation\Services\WarmingConfigCacheFactory;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Config\ConfigCacheFactoryInterface;
use Symfony\Component\Config\ConfigCacheInterface;

final class WarmingConfigCacheFactoryTest extends FluteTestCase
{
    public function test_cache_builds_through_the_inner_factory_and_returns_its_cache(): void
    {
        $inner = new WarmingFactoryInnerSpy();
        $callable = static fn() => null;

        $result = ( new WarmingConfigCacheFactory($inner) )->cache('/cache/catalogue.ru.abc.php', $callable);

        self::assertSame(['/cache/catalogue.ru.abc.php', $callable], $inner->seen);
        self::assertSame($inner->cache, $result);
    }

    public function test_cache_leaves_a_missing_file_alone(): void
    {
        $inner = new WarmingFactoryInnerSpy();
        $missing = sys_get_temp_dir() . '/flute-warming-missing-' . bin2hex(random_bytes(4)) . '.php';

        $result = ( new WarmingConfigCacheFactory($inner) )->cache($missing, static fn() => null);

        self::assertSame($inner->cache, $result);
        self::assertFileDoesNotExist($missing);
    }
}

final class WarmingFactoryInnerSpy implements ConfigCacheFactoryInterface
{
    public readonly ConfigCacheInterface $cache;

    /** @var array{0: string, 1: callable}|null */
    public ?array $seen = null;

    public function __construct()
    {
        $this->cache = new class implements ConfigCacheInterface {
            public function getPath(): string
            {
                return '/cache/inner.php';
            }

            public function isFresh(): bool
            {
                return true;
            }

            public function write(string $content, ?array $metadata = null): void
            {
            }
        };
    }

    public function cache(string $file, callable $callable): ConfigCacheInterface
    {
        $this->seen = [$file, $callable];

        return $this->cache;
    }
}
