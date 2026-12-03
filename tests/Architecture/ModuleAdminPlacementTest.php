<?php

declare(strict_types = 1);

namespace Flute\Tests\Architecture;

use Flute\Tests\Support\FluteTestCase;

/**
 * A module takes one sidebar row in one core area and keeps its settings on its own page.
 */
final class ModuleAdminPlacementTest extends FluteTestCase
{
    private const AREAS = [
        'content',
        'community',
        'servers',
        'monetization',
        'activities',
        'settings',
        'maintenance',
        'developer',
    ];

    public function test_every_module_sits_in_one_core_area(): void
    {
        $wrong = [];
        foreach ($this->modules() as $module => $dir) {
            $groups = [];
            foreach ($this->sources($dir) as $source) {
                preg_match_all("~new NavContribution\((?:\s|//[^\n]*)*(?:group:\s*)?'([^']+)'~", $source, $m);
                $groups = [...$groups, ...$m[1]];
            }
            $groups = array_values(array_unique($groups));
            if (count($groups) > 1 || array_diff($groups, self::AREAS) !== []) {
                $wrong[] = $module . ': ' . implode(', ', $groups);
            }
        }

        self::assertSame([], $wrong, 'One area per module, from: ' . implode(', ', self::AREAS));
    }

    public function test_module_settings_stay_out_of_site_settings(): void
    {
        $wrong = [];
        foreach ($this->modules() as $module => $dir) {
            $manifest = json_decode((string) file_get_contents($dir . '/module.json'), true);
            if (str_contains((string) ( $manifest['settings'] ?? '' ), '/admin/main-settings')) {
                $wrong[] = $module . ': module.json settings';
            }
            foreach ($this->sources($dir) as $file => $source) {
                if (str_contains($source, '->navGroup(')) {
                    $wrong[] = $module . ': ' . basename($file);
                }
            }
        }

        self::assertSame([], $wrong, 'Module settings belong on /admin/modules/{key}/settings.');
    }

    /** @return array<string, string> */
    private function modules(): array
    {
        $modules = [];
        foreach (glob(self::projectPath('app/Modules/*/module.json')) ?: [] as $manifest) {
            $modules[basename(dirname($manifest))] = dirname($manifest);
        }

        return $modules;
    }

    /** @return array<string, string> */
    private function sources(string $dir): array
    {
        $sources = [];
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($files as $file) {
            $path = (string) $file;
            if (str_ends_with($path, '.php') && !str_contains($path, '/Tests/') && !str_contains($path, '/vendor/')) {
                $sources[$path] = (string) file_get_contents($path);
            }
        }

        return $sources;
    }
}
