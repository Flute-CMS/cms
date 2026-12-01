<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Router\AttributeRouteLoader;
use Flute\Core\Router\Router;
use Flute\Tests\Support\FluteTestCase;

final class AttributeRouteLoaderTest extends FluteTestCase
{
    public function test_class_fingerprint_changes_when_file_content_changes_with_same_size_and_mtime(): void
    {
        $path = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'FluteRouteFingerprintFixture.php';
        $mtime = time() - 60;
        $first = "<?php\nclass FluteRouteFingerprintFixture { public function a() { return 'one'; } }\n";
        $second = "<?php\nclass FluteRouteFingerprintFixture { public function a() { return 'two'; } }\n";
        self::assertSame(strlen($first), strlen($second));

        file_put_contents($path, $first);
        touch($path, $mtime);
        require_once $path;
        $loader = new TestableAttributeRouteLoader($this->createStub(Router::class));
        $firstFingerprint = $loader->fingerprint(\FluteRouteFingerprintFixture::class);

        file_put_contents($path, $second);
        touch($path, $mtime);
        clearstatcache(true, $path);

        self::assertNotSame($firstFingerprint, $loader->fingerprint(\FluteRouteFingerprintFixture::class));
    }
}

final class TestableAttributeRouteLoader extends AttributeRouteLoader
{
    public function fingerprint(string $className): string
    {
        return $this->buildClassFingerprint($className);
    }
}
