<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ModulesManager;

use Flute\Core\Database\Entities\Theme;
use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\ModuleDependencies;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Support\Collection;

final class ModuleDependenciesTest extends FluteTestCase
{
    public function test_theme_dependency_rejects_mismatched_active_theme_key(): void
    {
        $this->expectException(ModuleDependencyException::class);
        $this->expectExceptionMessage('Theme other version 1.0.0 or higher is required.');

        ( new ModuleDependencies() )->checkDependencies(
            ['theme' => ['other' => '1.0.0']],
            new Collection(),
            $this->theme('standard', '2.0.0'),
        );
    }

    public function test_theme_dependency_rejects_lower_active_theme_version(): void
    {
        $this->expectException(ModuleDependencyException::class);
        $this->expectExceptionMessage('Theme standard version 2.0.0 or higher is required.');

        ( new ModuleDependencies() )->checkDependencies(
            ['theme' => (object) ['standard' => '2.0.0']],
            new Collection(),
            $this->theme('standard', '1.5.0'),
        );
    }

    public function test_theme_dependency_accepts_matching_key_and_version(): void
    {
        ( new ModuleDependencies() )->checkDependencies(
            ['theme' => ['standard' => '1.0.0']],
            new Collection(),
            $this->theme('standard', '1.2.0'),
        );

        self::addToAssertionCount(1);
    }

    public function test_constraints_with_operators_are_enforced(): void
    {
        $modules = new Collection(['Example' => (object) ['version' => '1.0.0']]);
        $refused = [
            ['flute' => '>=99.0.0'],
            ['flute' => '&gt;=99.0.0'],
            ['flute' => '^99.0'],
            ['php' => '>=9.0'],
            ['php' => '~9.1'],
            ['modules' => ['Example' => '>=9.0.0']],
            ['modules' => ['Example' => '^2.0']],
            ['theme' => ['standard' => '>=3.0.0']],
        ];

        foreach ($refused as $dependencies) {
            try {
                ( new ModuleDependencies() )->checkDependencies(
                    $dependencies,
                    $modules,
                    $this->theme('standard', '1.2.0'),
                );
                self::fail('accepted: ' . json_encode($dependencies));
            } catch (ModuleDependencyException) {
                self::addToAssertionCount(1);
            }
        }

        ( new ModuleDependencies() )->checkDependencies(
            [
                'flute' => '>=1.0.0',
                'php' => '&gt;=8.2',
                'modules' => ['Example' => '^1.0'],
                'theme' => ['standard' => '~1.1'],
            ],
            $modules,
            $this->theme('standard', '1.2.0'),
        );
    }

    private function theme(string $key, string $version): Theme
    {
        $theme = new Theme();
        $theme->key = $key;
        $theme->version = $version;

        return $theme;
    }
}
