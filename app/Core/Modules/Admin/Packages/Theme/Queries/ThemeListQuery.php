<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Queries;

use Flute\Admin\Packages\Theme\Pages\ThemeViewPage;
use Flute\Admin\Packages\Theme\Support\ThemeSkins;
use Flute\Core\Database\Entities\Theme;
use Flute\Core\Theme\ThemeManager;

/**
 * Read model for site themes, collection-backed (not a Cycle Select); each row id is the theme key string.
 */
final class ThemeListQuery
{
    public function __construct(
        private ?ThemeManager $themes = null,
    ) {
        $this->themes ??= app(ThemeManager::class);
    }

    /**
     * Every local theme, the active one first, then by name.
     *
     * @return list<array<string, mixed>>
     */
    public function all(bool $refresh = false): array
    {
        if ($refresh) {
            $this->themes->reInitThemes();
        }

        $rows = [];
        foreach ($this->themes->getAllThemes() as $theme) {
            if ($theme instanceof Theme) {
                $rows[] = $this->toRow($theme);
            }
        }

        usort(
            $rows,
            static fn(array $a, array $b): int => (
                [
                    $b['status'] === ThemeManager::ACTIVE,
                    $a['name'],
                ] <=> [$a['status'] === ThemeManager::ACTIVE, $b['name']]
            ),
        );

        return $rows;
    }

    /**
     * One theme with what only its page needs (colour schemes, url).
     *
     * @return array<string, mixed>|null
     */
    public function findByKey(string $key): ?array
    {
        if ($key === '') {
            return null;
        }

        foreach ($this->themes->getAllThemes() as $theme) {
            if ($theme instanceof Theme && $theme->key === $key) {
                $row = $this->toRow($theme);
                $data = $this->themes->getThemeData($key) ?? [];
                $homepage = $data['url'] ?? null;
                $row['homepage'] = is_string($homepage) && preg_match('#\Ahttps?://#i', $homepage) === 1
                    ? $homepage
                    : '';
                $row['skins'] = ThemeSkins::for($key);

                return $row;
            }
        }

        return null;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(Theme $theme): array
    {
        return [
            'id' => $theme->key,
            'key' => $theme->key,
            'name' => $theme->name,
            'version' => $theme->version,
            'author' => $theme->author,
            'description' => $theme->description,
            'status' => $theme->status,
            'isDefault' => $theme->key === ThemeManager::DEFAULT_THEME,
            'url' => ThemeViewPage::url($theme->key),
            '_href' => ThemeViewPage::url($theme->key),
        ];
    }
}
