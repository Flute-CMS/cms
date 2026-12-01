<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services;

class SystemRequirements
{
    protected ?string $basePath;

    /**
     * @var string
     */
    protected $minPhpVersion = '8.2.0';

    /**
     * @var array
     */
    protected $requiredExtensions;

    /**
     * @var array
     */
    protected $writableDirectories = [
        'storage',
        'storage/logs',
        'storage/app/cache',
        'public/assets/uploads',
        'storage/backup',
        'config',
        'i18n',
        'storage/app/scheduler',
        'app/Modules',
    ];

    public function __construct(
        ?string $basePath = null,
        ?array $requiredExtensions = null,
        ?array $writableDirectories = null,
    ) {
        $this->basePath = $basePath;

        // The root setup page reads the same file before an autoloader exists.
        $this->requiredExtensions =
            $requiredExtensions ?? ( require dirname(__DIR__, 5) . '/bootstrap/required-extensions.php' );

        if ($writableDirectories !== null) {
            $this->writableDirectories = $writableDirectories;
        }
    }

    public function checkPhpRequirements(): array
    {
        $currentVersion = phpversion();
        $check = version_compare($currentVersion, $this->minPhpVersion, '>=');

        return [
            [
                'name' => 'PHP',
                'current' => $currentVersion,
                'required' => $this->minPhpVersion,
                'status' => $check,
            ],
        ];
    }

    public function checkExtensionRequirements(): array
    {
        $results = [];

        foreach ($this->requiredExtensions as $extension) {
            $results[] = [
                'name' => $extension,
                'current' => extension_loaded($extension)
                    ? $this->label('install.requirements.installed', 'installed')
                    : $this->label('install.requirements.not_installed', 'not_installed'),
                'required' => $this->label('install.requirements.installed', 'installed'),
                'status' => extension_loaded($extension),
            ];
        }

        // The site needs one database driver, whichever the hosting has.
        if (DatabaseProbe::drivers() === []) {
            $results[] = [
                'name' => 'pdo_mysql',
                'current' => $this->label('install.requirements.not_installed', 'not_installed'),
                'required' => $this->label('install.requirements.installed', 'installed'),
                'status' => false,
            ];
        }

        return $results;
    }

    public function checkDirectoryRequirements(): array
    {
        $results = [];
        $basePath = $this->basePath();

        foreach ($this->writableDirectories as $directory) {
            $directory = is_string($directory) ? trim(str_replace('\\', '/', $directory)) : '';
            if (!$this->isSafeWritableDirectory($directory)) {
                $results[] = [
                    'name' => $directory !== '' ? $directory : 'invalid',
                    'current' => $this->label('install.requirements.not_writable', 'not_writable'),
                    'required' => $this->label('install.requirements.writable', 'writable'),
                    'status' => false,
                ];

                continue;
            }

            $path = $basePath . '/' . $directory;

            if (!file_exists($path)) {
                @mkdir($path, 0o755, true);
            }

            $isWritable = is_dir($path) && is_writable($path);

            $results[] = [
                'name' => $directory,
                'current' => $isWritable
                    ? $this->label('install.requirements.writable', 'writable')
                    : $this->label('install.requirements.not_writable', 'not_writable'),
                'required' => $this->label('install.requirements.writable', 'writable'),
                'status' => $isWritable,
            ];
        }

        return $results;
    }

    public function allRequirementsMet(): bool
    {
        foreach ($this->checkPhpRequirements() as $check) {
            if (!$check['status']) {
                return false;
            }
        }

        foreach ($this->checkExtensionRequirements() as $check) {
            if (!$check['status']) {
                return false;
            }
        }

        foreach ($this->checkDirectoryRequirements() as $check) {
            if (!$check['status']) {
                return false;
            }
        }

        return true;
    }

    protected function basePath(): string
    {
        if ($this->basePath !== null) {
            return rtrim(str_replace('\\', '/', $this->basePath), '/');
        }

        if (function_exists('path')) {
            return path();
        }

        $basePath = defined('BASE_PATH') ? BASE_PATH : dirname(__DIR__, 5);

        return rtrim(str_replace('\\', '/', $basePath), '/');
    }

    protected function isSafeWritableDirectory(string $directory): bool
    {
        if (
            $directory === ''
            || str_starts_with($directory, '/')
            || str_contains($directory, "\0")
            || preg_match('#^[A-Za-z]:/#', $directory) === 1
        ) {
            return false;
        }

        foreach (explode('/', $directory) as $part) {
            if ($part === '..') {
                return false;
            }
        }

        return true;
    }

    protected function label(string $key, string $fallback): string
    {
        if (!function_exists('__')) {
            return $fallback;
        }

        try {
            return __($key);
        } catch (\Throwable) {
            return $fallback;
        }
    }
}
