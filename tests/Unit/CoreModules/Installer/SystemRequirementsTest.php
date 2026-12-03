<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Core\Modules\Installer\Services\SystemRequirements;
use Flute\Tests\Support\FluteTestCase;

final class SystemRequirementsTest extends FluteTestCase
{
    public function test_the_wizard_checks_the_list_the_root_setup_page_reads(): void
    {
        $shared = require self::projectPath('bootstrap/required-extensions.php');
        $checked = array_column(( new SystemRequirements($this->tempDir()) )->checkExtensionRequirements(), 'name');

        self::assertSame($shared, array_values(array_diff($checked, ['pdo_mysql'])));

        // Packages in composer.lock require these three; a build without one cannot load vendor/.
        self::assertSame([], array_diff(['ctype', 'filter', 'iconv'], $shared));
    }

    public function test_directory_requirements_create_missing_directories_safely(): void
    {
        $basePath = $this->tempDir();
        $requirements = new SystemRequirements(
            basePath: $basePath,
            requiredExtensions: [],
            writableDirectories: ['storage/logs', 'public/assets/uploads'],
        );

        $results = $requirements->checkDirectoryRequirements();

        self::assertDirectoryExists($basePath . '/storage/logs');
        self::assertDirectoryExists($basePath . '/public/assets/uploads');
        self::assertSame(
            [
                ['name' => 'storage/logs', 'status' => true],
                ['name' => 'public/assets/uploads', 'status' => true],
            ],
            array_map(static fn(array $result): array => [
                'name' => $result['name'],
                'status' => $result['status'],
            ], $results),
        );
    }

    public function test_directory_requirements_report_false_when_missing_path_cannot_be_created(): void
    {
        $basePath = $this->tempDir();
        file_put_contents($basePath . '/storage', 'not-a-directory');

        $requirements = new SystemRequirements(
            basePath: $basePath,
            requiredExtensions: [],
            writableDirectories: ['storage/app/cache'],
        );

        $results = $requirements->checkDirectoryRequirements();

        self::assertSame('storage/app/cache', $results[0]['name']);
        self::assertFalse($results[0]['status']);
    }

    public function test_directory_requirements_reject_path_traversal_without_creating_outside_directories(): void
    {
        $basePath = $this->tempDir();
        $outsidePath = dirname($basePath) . '/outside-installer-target';

        $requirements = new SystemRequirements(
            basePath: $basePath,
            requiredExtensions: [],
            writableDirectories: ['../outside-installer-target', '/tmp/flute-installer'],
        );

        $results = $requirements->checkDirectoryRequirements();

        self::assertFalse($results[0]['status']);
        self::assertFalse($results[1]['status']);
        self::assertDirectoryDoesNotExist($outsidePath);
    }

    public function test_directory_requirements_require_directory_not_writable_file(): void
    {
        $basePath = $this->tempDir();
        file_put_contents($basePath . '/config', 'not-a-directory');

        $requirements = new SystemRequirements(
            basePath: $basePath,
            requiredExtensions: [],
            writableDirectories: ['config'],
        );

        $results = $requirements->checkDirectoryRequirements();

        self::assertSame('config', $results[0]['name']);
        self::assertFalse($results[0]['status']);
    }

    public function test_missing_required_extension_marks_requirements_as_unmet_without_touching_directories(): void
    {
        $requirements = new SystemRequirements(
            basePath: $this->tempDir(),
            requiredExtensions: ['definitely_missing_flute_extension'],
            writableDirectories: [],
        );

        $results = $requirements->checkExtensionRequirements();

        self::assertSame('definitely_missing_flute_extension', $results[0]['name']);
        self::assertFalse($results[0]['status']);
        self::assertFalse($requirements->allRequirementsMet());
    }

    private function tempDir(): string
    {
        $dir = str_replace(
            '\\',
            '/',
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-installer-requirements-' . bin2hex(random_bytes(6)),
        );
        mkdir($dir, 0o777, true);

        return $dir;
    }
}
