<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Composer;

use Flute\Core\Composer\ComposerManager;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Filesystem\Filesystem;
use ZipArchive;

final class UnlockedRequirementsTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-unlocked-' . bin2hex(random_bytes(6));
        ( new Filesystem() )->dumpFile(
            $this->dir . '/composer.lock',
            (string) json_encode([
                'packages' => [['name' => 'vendor/locked']],
                'packages-dev' => [['name' => 'vendor/dev-locked']],
            ]),
        );
    }

    protected function tearDown(): void
    {
        ( new Filesystem() )->remove($this->dir);
    }

    public function test_only_packages_missing_from_the_lock_are_returned(): void
    {
        $this->module([
            'php' => '>=8.2',
            'ext-curl' => '*',
            'Vendor/Locked' => '^1.0',
            'vendor/dev-locked' => '*',
            'vendor/new' => '^2.3',
        ]);

        self::assertSame(['vendor/new'], $this->unlocked());
    }

    public function test_a_module_whose_packages_are_all_locked_needs_no_update(): void
    {
        $this->module(['vendor/locked' => '^1.0']);

        self::assertSame([], $this->unlocked());
    }

    public function test_a_broken_module_composer_file_asks_for_nothing(): void
    {
        ( new Filesystem() )->dumpFile($this->dir . '/module/composer.json', '{"require": ');

        self::assertSame([], $this->unlocked());
    }

    public function test_a_dev_package_is_missing_from_a_vendor_installed_without_dev(): void
    {
        $this->module(['vendor/locked' => '^1.0', 'vendor/dev-locked' => '*']);

        self::assertSame(
            ['vendor/dev-locked'],
            ComposerManager::unlockedRequirements(
                $this->dir . '/module/composer.json',
                $this->dir . '/composer.lock',
                withDev: false,
            ),
        );
    }

    public function test_an_unreadable_lock_holds_nothing(): void
    {
        $this->module(['vendor/locked' => '^1.0']);

        self::assertSame(
            ['vendor/locked'],
            ComposerManager::unlockedRequirements($this->dir . '/module/composer.json', $this->dir . '/missing.lock'),
        );
    }

    public function test_the_lock_is_read_from_inside_a_release_archive(): void
    {
        $this->module(['vendor/locked' => '^1.0', 'vendor/new' => '^2.3']);
        $zip = new ZipArchive();
        self::assertTrue($zip->open($this->dir . '/release.zip', ZipArchive::CREATE));
        $zip->addFile($this->dir . '/composer.lock', 'composer.lock');
        $zip->close();

        self::assertSame(
            ['vendor/new'],
            ComposerManager::unlockedRequirements(
                $this->dir . '/module/composer.json',
                'zip://' . $this->dir . '/release.zip#composer.lock',
                withDev: false,
            ),
        );
    }

    /** @param array<string, string> $require */
    private function module(array $require): void
    {
        ( new Filesystem() )->dumpFile(
            $this->dir . '/module/composer.json',
            (string) json_encode(['require' => $require]),
        );
    }

    /** @return list<string> */
    private function unlocked(): array
    {
        return ComposerManager::unlockedRequirements(
            $this->dir . '/module/composer.json',
            $this->dir . '/composer.lock',
        );
    }
}
