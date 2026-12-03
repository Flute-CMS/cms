<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Modules\Services;

use Flute\Core\Theme\ThemeCacheKeys;
use Flute\Core\Theme\ThemeManager;

/**
 * Puts a theme ZIP in place under app/Themes with the same archive guards as modules (zip-bomb check,
 * zip-slip-safe extraction into storage/, never public/); activation stays a separate choice.
 */
final class ThemeArchiveInstaller
{
    private const KEY_PATTERN = '/^[A-Za-z0-9_-]{1,64}$/';

    public function __construct(
        private readonly ModuleArchiveInstaller $archive = new ModuleArchiveInstaller(),
    ) {
    }

    /**
     * @return string the installed theme key (its folder under app/Themes)
     * @throws ArchiveInstallException translated, user-facing reason
     */
    public function install(string $zipPath, bool $allowUpdate = false): string
    {
        if (!$this->archive->isValidZipArchive($zipPath)) {
            throw ArchiveInstallException::of('invalid_zip');
        }

        $extractPath = $this->archive->prepareTemporaryDirectory('app/temp/themes/extract_' . bin2hex(random_bytes(6)));

        try {
            if (!$this->archive->extractArchive($zipPath, $extractPath)) {
                throw ArchiveInstallException::of('extract_failed');
            }

            $themeDir = $this->findThemeDirectory($extractPath);
            if ($themeDir === null) {
                throw ArchiveInstallException::of('no_manifest');
            }

            /** @var array<array-key, mixed>|null $json */
            $json = json_decode((string) file_get_contents($themeDir . '/theme.json'), true);
            if (!is_array($json) || !is_scalar($json['name'] ?? null) || trim((string) $json['name']) === '') {
                throw ArchiveInstallException::of('invalid_theme_json');
            }

            $key = self::themeKey($json, $themeDir === $extractPath ? null : basename($themeDir));
            if ($key === null) {
                throw ArchiveInstallException::of('invalid_theme_key');
            }

            $api = is_numeric($json['api_version'] ?? null) ? (int) $json['api_version'] : 1;
            if ($api > ThemeManager::THEME_API_VERSION) {
                throw ArchiveInstallException::of('incompatible_theme');
            }

            $target = path('app/Themes/' . $key);
            if (file_exists($target) && !$allowUpdate) {
                throw ArchiveInstallException::of('theme_exists', ['name' => (string) $json['name']], 'verify', 409);
            }

            $this->archive->replaceDirectory(
                $themeDir,
                $target,
                static function () use ($key): void {
                    ThemeCacheKeys::flushAll();
                    /** @var ThemeManager $themes */
                    $themes = app(ThemeManager::class);
                    $themes->reInitThemes();
                    $themes->register($key);
                },
                storage_path('backup/themes/' . $key),
            );
        } finally {
            $this->archive->recursiveDelete($extractPath);
        }

        return $key;
    }

    /**
     * Folder name under app/Themes: theme.json `key`, else the folder the archive
     * wraps the theme in. Null when neither is a safe name.
     *
     * @param array<array-key, mixed> $json
     */
    public static function themeKey(array $json, ?string $folder): ?string
    {
        $candidate = is_scalar($json['key'] ?? null) ? trim((string) $json['key']) : (string) $folder;

        return preg_match(self::KEY_PATTERN, $candidate) === 1 ? $candidate : null;
    }

    private function findThemeDirectory(string $extractPath): ?string
    {
        if (is_file($extractPath . '/theme.json')) {
            return $extractPath;
        }

        foreach (glob($extractPath . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (basename($dir) !== '__MACOSX' && is_file($dir . '/theme.json')) {
                return $dir;
            }
        }

        return null;
    }
}
