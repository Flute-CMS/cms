<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Themes;

use Flute\Core\Database\Entities\Theme;
use Flute\Core\Runtime\RequestMark;
use Flute\Core\Theme\Authoring\ThemeCheck;
use Flute\Core\Theme\ThemeActions;
use Flute\Core\Theme\ThemeManager;
use Flute\Core\Theme\ThemePreview;

/**
 * Studio's theme menu: the themes, the one this editor previews on the canvas, and the one switch that changes what visitors see.
 * A theme is previewed only after it compiles and passes lint, and made active only after the full check passes.
 *
 * @mago-ignore analysis:mixed-assignment
 */
final class ThemeSwitch
{
    public const RIGHT = ThemePreview::RIGHT;

    /** Activation changes the site for everyone and runs theme code: owner only, with sudo (the surface asks). */
    public const ACTIVATE_RIGHT = 'admin.boss';

    /** The theme this request itself made live: the theme list read before that still names the old one. */
    private ?string $switched = null;

    private readonly RequestMark $request;

    public function __construct(
        private readonly ThemeManager $themes,
        private readonly ThemeCheck $check,
        private readonly ThemeActions $actions,
    ) {
        $this->request = new RequestMark();
    }

    /**
     * @return array{active: string, preview: ?string, frame: string, standard: string, themes: list<array{key: string, name: string, active: bool}>}
     */
    public function state(string $run = ''): array
    {
        $active = $this->active();
        $preview = self::userId() > 0 ? ThemePreview::stored(self::userId()) : null;
        $owner = self::userId() > 0 ? ThemePreview::storedRun(self::userId()) : '';

        // A hand-off made by an assistant run goes to the tab of that run only.
        if ($owner !== '' && $run !== $owner) {
            $preview = null;
        }
        $list = [];

        foreach ($this->rows() as $key => $row) {
            if ($this->themes->getThemeData($key) !== null) {
                $list[] = ['key' => $key, 'name' => $row['name'], 'active' => $key === $active];
            }
        }

        return [
            'active' => $active,
            'preview' => $preview !== null && $preview !== $active && $this->exists($preview) ? $preview : null,
            // Frame settings to show with it on this tab only (a `?studio_frame` value), never the shared draft.
            'frame' => self::userId() > 0 ? ThemePreview::storedFrame(self::userId()) : '',
            'standard' => ThemeManager::DEFAULT_THEME,
            'themes' => $list,
        ];
    }

    /**
     * Show `$key` on this editor's canvas (null ends it).
     *
     * @param array<array-key, mixed> $frame frame settings the tab shows with the theme ({@see ThemePreview::frame()})
     * @throws \RuntimeException why it was refused, in words the model and the owner can act on
     */
    public function preview(?string $key, array $frame = []): ?string
    {
        $user = self::userId();

        if ($user < 1) {
            throw new \RuntimeException('no signed-in editor');
        }

        if ($key === null || $key === $this->active()) {
            ThemePreview::store($user, null);

            return null;
        }

        $this->assertExists($key);
        $report = $this->check->run($key, render: false);

        if (!$report['ok']) {
            throw new \RuntimeException(
                "theme '{$key}' does not pass theme_check:\n" . implode("\n", $report['lines']),
            );
        }

        ThemePreview::store($user, $key, $frame, self::run());

        return $key;
    }

    /**
     * Make `$key` the site's theme. Standard is the way back and is not re-checked.
     *
     * @throws \RuntimeException
     */
    public function activate(string $key): void
    {
        $this->check($key);

        if ($key !== $this->active()) {
            $status = $this->rows()[$key]['status'] ?? null;

            try {
                // A folder written a moment ago may have no row in this request's theme list yet: that is an install too.
                $status === ThemeManager::DISABLED
                    ? $this->actions->activateTheme($key)
                    : $this->actions->installTheme($key);
            } catch (\Throwable $e) {
                throw new \RuntimeException($e->getMessage(), 0, $e);
            }

            $this->switched = $key;
        }

        if (self::userId() > 0) {
            ThemePreview::store(self::userId(), null);
        }
    }

    /**
     * The full check an activation runs first: manifest, lint, every view compiled, real renders of the fixed
     * pages and of the theme's `check_paths`.
     *
     * @throws \RuntimeException the report, first error first
     */
    public function check(string $key): void
    {
        $this->assertExists($key);

        if ($key === ThemeManager::DEFAULT_THEME) {
            return;
        }

        $report = $this->check->run($key);

        if (!$report['ok']) {
            throw new \RuntimeException(
                "theme '{$key}' does not pass theme_check:\n" . implode("\n", $report['lines']),
            );
        }
    }

    /** The assistant run making this call ('' outside one): the hand-off is bound to its tab. */
    private static function run(): string
    {
        try {
            $registry = app(\Flute\Core\Ai\Capabilities\CapabilityRegistry::class);

            return $registry instanceof \Flute\Core\Ai\Capabilities\CapabilityRegistry ? $registry->run() : '';
        } catch (\Throwable) {
            return '';
        }
    }

    /** The theme visitors get — never the one this request may be previewing. */
    public function active(): string
    {
        if ($this->request->changed()) {
            $this->switched = null;
        }

        if ($this->switched !== null) {
            return $this->switched;
        }

        foreach ($this->rows() as $key => $row) {
            if ($row['status'] === ThemeManager::ACTIVE) {
                return $key;
            }
        }

        return ThemeManager::DEFAULT_THEME;
    }

    /** @return array<string, array{name: string, status: string}> the theme rows (database), by key */
    private function rows(): array
    {
        $rows = [];

        foreach ($this->themes->getAllThemes() as $theme) {
            if ($theme instanceof Theme && $theme->key !== '') {
                $rows[$theme->key] = ['name' => (string) $theme->name, 'status' => (string) $theme->status];
            }
        }

        return $rows;
    }

    private function exists(string $key): bool
    {
        return preg_match(ThemePreview::KEY_PATTERN, $key) === 1 && $this->themes->getThemeData($key) !== null;
    }

    private function assertExists(string $key): void
    {
        if (!$this->exists($key)) {
            throw new \RuntimeException("there is no theme '{$key}' in app/Themes");
        }
    }

    private static function userId(): int
    {
        return (int) ( user()->getCurrentUser()->id ?? 0 );
    }
}
