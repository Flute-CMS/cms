<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Storage;

use Flute\Core\ModulesManager\ModuleInformation;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Storage\Backup\BackupExclusions;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Support\Collection;

final class BackupExclusionsTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-exclusions-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function test_installed_modules_exclude_their_tables_with_prefix(): void
    {
        $exclusions = BackupExclusions::fromModules($this->modules([
            'Example' => [ModuleManager::ACTIVE, ['example_logs', 'example_cache']],
            'Other' => [ModuleManager::NOTINSTALLED, ['other_logs']],
            'Broken' => [ModuleManager::DISABLED, ['bad name; DROP', 'broken_stats']],
        ]), 'flute_');

        self::assertTrue($exclusions->excludes('flute_example_logs'));
        self::assertTrue($exclusions->excludes('flute_example_cache'));
        self::assertTrue($exclusions->excludes('flute_broken_stats'));
        self::assertFalse($exclusions->excludes('example_logs'));
        self::assertFalse($exclusions->excludes('flute_other_logs'), 'a module not installed excludes nothing');
        self::assertFalse($exclusions->excludes('flute_bad name; DROP'));
    }

    public function test_module_without_backup_section_excludes_nothing(): void
    {
        $exclusions = BackupExclusions::fromModules($this->modules(['Example' => [ModuleManager::ACTIVE, null]]));

        self::assertFalse($exclusions->excludes('example_logs'));
    }

    /** @param array<string, array{string, list<string>|null}> $modules */
    private function modules(array $modules): ModuleManager
    {
        $infos = [];
        $paths = [];
        foreach ($modules as $key => [$status, $exclude]) {
            $json = ['name' => $key] + ( $exclude === null ? [] : ['backup' => ['exclude' => $exclude]] );
            $paths[$key] = $this->dir . '/' . $key . '.json';
            file_put_contents($paths[$key], json_encode($json));
            $info = new ModuleInformation((string) json_encode($json), $key);
            $info->status = $status;
            $infos[$key] = $info;
        }

        $manager = $this->createStub(ModuleManager::class);
        $manager->method('getModules')->willReturn(new Collection($infos));
        $manager->method('getModuleJson')->willReturnCallback(static fn(string $key): string => $paths[$key]);

        return $manager;
    }
}
