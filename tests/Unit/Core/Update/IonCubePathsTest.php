<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update;

use Flute\Core\Update\Package\IonCubePaths;
use Flute\Core\Update\Package\PackageRuntime;
use Flute\Tests\Support\FluteTestCase;

final class IonCubePathsTest extends FluteTestCase
{
    private string $root;

    protected function setUp(): void
    {
        parent::setUp();
        $this->root = sys_get_temp_dir() . '/flute-ioncube-' . bin2hex(random_bytes(8));
        foreach (['Current', 'Legacy', 'Plain'] as $module) {
            mkdir($this->root . '/' . $module, 0o700, true);
        }
        $this->root = (string) realpath($this->root);
        touch($this->root . '/Current/' . PackageRuntime::IONCUBE_MARKER);
        touch($this->root . '/Legacy/lic.txt');
    }

    protected function tearDown(): void
    {
        unlink($this->root . '/Current/' . PackageRuntime::IONCUBE_MARKER);
        unlink($this->root . '/Legacy/lic.txt');
        foreach (glob($this->root . '/*', GLOB_ONLYDIR) ?: [] as $directory) {
            rmdir($directory);
        }
        rmdir($this->root);
        parent::tearDown();
    }

    public function test_the_suggestion_lists_only_encoded_directories(): void
    {
        $value = $this->root . '/Current' . PATH_SEPARATOR . $this->root . '/Legacy';
        $line = IonCubePaths::iniLine($value);

        self::assertSame($line, IonCubePaths::recommendation($this->root, ''));
        self::assertSame($line, IonCubePaths::recommendation($this->root, $this->root . '/Legacy'));
        self::assertStringNotContainsString('/Plain', $line);
        self::assertNull(IonCubePaths::recommendation($this->root, $value));
        self::assertNull(IonCubePaths::recommendation($this->root, $this->root));
    }

    public function test_exclusions_take_effect_in_list_order(): void
    {
        $excluded = '+' . $this->root . PATH_SEPARATOR . '-' . $this->root . '/Current/Services';

        self::assertNotNull(IonCubePaths::recommendation($this->root, $excluded));
        self::assertNull(IonCubePaths::recommendation(
            $this->root,
            $excluded . PATH_SEPARATOR . '+' . $this->root . '/Current',
        ));
        self::assertNull(IonCubePaths::recommendation(
            $this->root,
            $this->root . PATH_SEPARATOR . '-' . $this->root . '/Plain',
        ));
    }

    public function test_managed_empty_scope_does_not_need_a_diagnostic(): void
    {
        $plain = $this->root . '/Plain';

        self::assertNull(IonCubePaths::recommendation($plain, $plain . PATH_SEPARATOR . '-' . $plain));
        self::assertSame(IonCubePaths::iniLine($plain), IonCubePaths::recommendation($plain, ''));
    }
}
