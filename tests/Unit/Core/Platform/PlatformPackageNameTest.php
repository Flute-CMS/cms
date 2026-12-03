<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use Flute\Core\Platform\Exceptions\PackageVerificationException;
use Flute\Core\Platform\Update\PlatformUpdaterService;
use Flute\Core\Update\Package\PackageManifest;
use Flute\Core\Update\Package\PackageRuntime;
use Flute\Tests\Support\FluteTestCase;
use ReflectionClass;

final class PlatformPackageNameTest extends FluteTestCase
{
    public function test_a_module_lands_in_the_folder_its_package_names_only_when_that_is_the_slug_in_another_case(): void
    {
        $dir = sys_get_temp_dir() . '/flute-package-' . bin2hex(random_bytes(4));
        mkdir($dir);

        try {
            file_put_contents($dir . '/module.json', '{"name":"Example"}');

            self::assertSame('Example', $this->localName('module', 'example', $dir));
            self::assertSame('other', $this->localName('module', 'other', $dir));
            self::assertSame('example', $this->localName('theme', 'example', $dir));
        } finally {
            unlink($dir . '/module.json');
            rmdir($dir);
        }
    }

    public function test_the_manifest_inside_the_package_is_read_and_compared_with_the_signed_digest(): void
    {
        $dir = sys_get_temp_dir() . '/flute-package-' . bin2hex(random_bytes(4));
        mkdir($dir);
        $file = $dir . '/flute-release.json';
        $json = json_encode([
            'format' => 1,
            'type' => 'module',
            'slug' => 'example',
            'key' => 'Example',
            'version' => '1.0.0',
            'channel' => 'stable',
            'requires' => ['flute' => '^2.0', 'php' => '>=8.2', 'modules' => (object) []],
            'files' => ['module.json' => str_repeat('a', 64)],
            'migrations' => [],
        ], JSON_THROW_ON_ERROR);
        file_put_contents($file, $json);

        try {
            $this->recordRuntime($dir, PackageManifest::fromJson($json)->sha256());
            $this->expectException(PackageVerificationException::class);
            $this->recordRuntime($dir, str_repeat('0', 64));
        } finally {
            unlink($file);
            rmdir($dir);
        }
    }

    private function recordRuntime(string $dir, string $digest): void
    {
        $class = new ReflectionClass(PlatformUpdaterService::class);
        $class->getMethod('recordPackageRuntime')->invoke(
            $class->newInstanceWithoutConstructor(),
            $dir,
            $dir . '/Example',
            ['manifest_sha256' => $digest],
            PackageRuntime::current(),
            0,
        );
    }

    private function localName(string $type, string $slug, string $dir): string
    {
        $class = new ReflectionClass(PlatformUpdaterService::class);

        return $class->getMethod('localName')->invoke($class->newInstanceWithoutConstructor(), $type, $slug, $dir);
    }
}
