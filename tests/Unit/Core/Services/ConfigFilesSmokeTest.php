<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Finder\Finder;

/**
 * Config files must not call Laravel's env(): it is registered before Flute's and needs PhpOption.
 */
final class ConfigFilesSmokeTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        if (!defined('BASE_PATH')) {
            define('BASE_PATH', self::projectPath());
        }

        require_once self::projectPath('app/Helpers/Utils.php');
    }

    public function test_all_repository_config_files_load_without_laravel_env(): void
    {
        $configDir = self::projectPath('config');

        $files = (new Finder())
            ->files()
            ->in($configDir)
            ->name('*.php')
            ->sortByName();

        self::assertGreaterThan(0, $files->count());

        foreach ($files as $file) {
            $loaded = require $file->getRealPath();

            self::assertIsArray($loaded, sprintf('Config file %s must return an array.', $file->getFilename()));
        }
    }
}
