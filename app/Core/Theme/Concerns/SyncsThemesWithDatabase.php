<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Concerns;

use Flute\Core\Database\Entities\Theme;
use Flute\Core\Database\Entities\ThemeSettings;
use Flute\Core\Theme\ThemeCacheKeys;
use Throwable;

/**
 * Reconciles theme.json files on disk with the Theme/ThemeSettings rows and resolves the current theme.
 */
trait SyncsThemesWithDatabase
{
    protected function syncThemesWithDatabase(): void
    {
        $this->loadAllThemesJson();

        $this->installedThemes = collect();
        $this->disabledThemes = collect();
        $this->notInstalledThemes = collect();

        $ormAvailable = true;

        try {
            $themesInDB = is_installed() ? $this->getAssocThemes() : [];
        } catch (Throwable $e) {
            logs('templates')->warning(
                'Could not load themes from database, using filesystem only: ' . $e->getMessage(),
            );
            $themesInDB = [];
            $ormAvailable = false;
        }

        foreach ($this->themesData as $themeName => $themeData) {
            // Prevent installer cycle bugs.
            if (!is_installed()) {
                $this->setTheme($themeName);

                break;
            }

            if (!$ormAvailable) {
                if ($themeName === self::DEFAULT_THEME) {
                    $this->setTheme($themeName);
                    $this->isSafeLoading = true;
                }

                continue;
            }

            if (!array_key_exists($themeName, $themesInDB)) {
                $existing = Theme::query()->load('settings')->where(['key' => $themeName])->fetchOne();

                if ($existing !== null) {
                    $themesInDB[$themeName] = $existing;
                    $this->forgetThemeListCaches();
                }
            }

            if (!array_key_exists($themeName, $themesInDB)) {
                $newTheme = $this->themeRow($themeName, $themeData);
                $newTheme->status = $themeName === self::DEFAULT_THEME ? self::ACTIVE : self::NOTINSTALLED;

                try {
                    transaction($newTheme)->run();
                    $themesInDB[$themeName] = $newTheme;
                } catch (Throwable $e) {
                    if ($this->isDuplicateKeyException($e)) {
                        $this->forgetThemeListCaches();
                        $recovered = Theme::query()->load('settings')->where(['key' => $themeName])->fetchOne();
                        if ($recovered !== null) {
                            $themesInDB[$themeName] = $recovered;
                        } else {
                            throw $e;
                        }
                    } else {
                        throw $e;
                    }
                }
            }

            $themeInDB = $themesInDB[$themeName];

            switch ($themeInDB->status) {
                case self::ACTIVE:
                    $this->installedThemes->put($themeName, $themeInDB);
                    if (!isset($this->currentTheme)) {
                        $this->setTheme($themeInDB->key);
                    }

                    break;
                case self::DISABLED:
                    $this->disabledThemes->put($themeName, $themeInDB);

                    break;
                case self::NOTINSTALLED:
                    $this->notInstalledThemes->put($themeName, $themeInDB);

                    break;
            }

            $this->themes->put($themeName, $themeInDB);
        }

        if (!isset($this->currentTheme)) {
            $this->fallbackToDefaultTheme();
        }
    }

    /**
     * A theme whose files were just installed or updated: its row carries their version, and it can be applied.
     */
    public function register(string $themeName): void
    {
        $data = $this->loadThemeJson($themeName) ?? [];
        $row = Theme::query()->load('settings')->where(['key' => $themeName])->fetchOne();

        if ($row === null) {
            $row = $this->themeRow($themeName, $data);
            $row->status = self::DISABLED;
        } else {
            $row->name = $data['name'] ?? $row->name;
            $row->version = $data['version'] ?? $row->version;
            $row->author = $data['author'] ?? $row->author;
            $row->description = htmlspecialchars($data['description'] ?? '');
            $row->status = $row->status === self::NOTINSTALLED ? self::DISABLED : $row->status;
        }

        transaction($row)->run();
        ThemeCacheKeys::flushAll();
        $this->allThemes = [];
        unset($this->allThemesKeys[$themeName]);
    }

    /** @param array<array-key, mixed> $data theme.json */
    private function themeRow(string $themeName, array $data): Theme
    {
        $theme = new Theme();
        $theme->name = $data['name'] ?? $themeName;
        $theme->key = $themeName;
        $theme->version = $data['version'] ?? '1.0';
        $theme->author = $data['author'] ?? '';
        $theme->description = htmlspecialchars($data['description'] ?? '');

        foreach (is_array($data['settings'] ?? null) ? $data['settings'] : [] as $key => $value) {
            $setting = new ThemeSettings();
            $setting->key = $key;
            $setting->name = $value['name'] ?? '';
            $setting->description = $value['description'] ?? '';
            $setting->value = $value['value'] ?? '';

            $theme->addSetting($setting);
        }

        return $theme;
    }

    /**
     * Uses cache to avoid a DB query on every request.
     */
    protected function getAssocThemes(): array
    {
        $cachedRows = cache()->callback(
            ThemeCacheKeys::DB_ROWS,
            static function () {
                $themes = Theme::query()->load('settings')->fetchAll();

                return array_map(static fn(Theme $t) => [
                    'key' => $t->key,
                    'name' => $t->name,
                    'version' => $t->version,
                    'author' => $t->author,
                    'description' => $t->description,
                    'status' => $t->status,
                    'settings' => array_map(static fn(ThemeSettings $s) => [
                        'id' => $s->id,
                        'key' => $s->key,
                        'name' => $s->name,
                        'description' => $s->description,
                        'value' => $s->value,
                    ], $t->settings),
                ], $themes);
            },
            self::CACHE_TIME,
        );

        $result = [];
        foreach ($cachedRows as $row) {
            $theme = new Theme();
            $theme->key = $row['key'];
            $theme->name = $row['name'];
            $theme->version = $row['version'];
            $theme->author = $row['author'];
            $theme->description = $row['description'];
            $theme->status = $row['status'];

            foreach ($row['settings'] as $settingRow) {
                $setting = new ThemeSettings();
                $setting->key = $settingRow['key'];
                $setting->name = $settingRow['name'];
                $setting->description = $settingRow['description'];
                $setting->value = $settingRow['value'];
                $theme->addSetting($setting);
            }

            $result[$row['key']] = $theme;
        }

        return $result;
    }

    protected function forgetThemeListCaches(): void
    {
        ThemeCacheKeys::flushDbRows();
        $this->allThemes = [];
    }

    protected function isDuplicateKeyException(Throwable $e): bool
    {
        for ($current = $e; $current !== null; $current = $current->getPrevious()) {
            $msg = $current->getMessage();
            if (str_contains($msg, '1062') || str_contains($msg, 'Duplicate entry')) {
                return true;
            }
        }

        return false;
    }
}
