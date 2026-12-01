<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Router\Router;
use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Support\RouterCacheKeyProbeLoader;

final class AttributeRouteCacheKeyTest extends FluteTestCase
{
    private string $directory;

    protected function setUp(): void
    {
        parent::setUp();

        $this->directory = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute_route_cache_key_' . uniqid();
        mkdir($this->directory . DIRECTORY_SEPARATOR . 'Nested', 0o777, true);
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/{,Nested/}*.php', GLOB_BRACE) ?: [] as $file) {
            unlink($file);
        }

        @rmdir($this->directory . DIRECTORY_SEPARATOR . 'Nested');
        @rmdir($this->directory);

        parent::tearDown();
    }

    public function test_cache_key_is_stable_while_the_controller_set_is_untouched(): void
    {
        $this->writeController('Alpha.php', 'index');

        self::assertSame($this->cacheKey(), $this->cacheKey());
    }

    public function test_cache_key_changes_when_a_controller_is_added(): void
    {
        $this->writeController('Alpha.php', 'index');
        $before = $this->cacheKey();

        $this->writeController('Nested' . DIRECTORY_SEPARATOR . 'Beta.php', 'show');

        self::assertNotSame($before, $this->cacheKey());
    }

    public function test_cache_key_changes_when_an_existing_controller_is_edited(): void
    {
        $this->writeController('Alpha.php', 'index');
        $before = $this->cacheKey();

        $this->writeController('Alpha.php', 'indexWithAnotherRouteMethod');

        self::assertNotSame($before, $this->cacheKey());
    }

    public function test_cache_key_changes_when_a_controller_is_removed(): void
    {
        $this->writeController('Alpha.php', 'index');
        $this->writeController('Beta.php', 'show');
        $before = $this->cacheKey();

        unlink($this->directory . DIRECTORY_SEPARATOR . 'Beta.php');
        clearstatcache();

        self::assertNotSame($before, $this->cacheKey());
    }

    private function writeController(string $relativePath, string $method): void
    {
        $path = $this->directory . DIRECTORY_SEPARATOR . $relativePath;
        file_put_contents($path, "<?php\nclass X { public function {$method}() {} }\n");
        clearstatcache(true, $path);
    }

    /**
     * A fresh loader per call, as each HTTP request builds its own.
     */
    private function cacheKey(): string
    {
        $loader = new RouterCacheKeyProbeLoader($this->createStub(Router::class));

        return $loader->cacheKey([$this->directory], 'Flute\\Tests\\Fixtures');
    }
}
