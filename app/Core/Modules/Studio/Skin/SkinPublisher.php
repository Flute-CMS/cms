<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skin;

use Flute\Core\Theme\ThemeManager;

/**
 * Theme-layer artifacts: the published layer carries the hash of its compiled sheet (`_css`), so the pointer lives in the DB.
 * The sheet file is rebuilt from the layer whenever it is missing.
 */
final class SkinPublisher
{
    public const HASH_KEY = '_css';

    /** The theme the hash was compiled under: a theme may re-declare the preset the layer names. */
    public const THEME_KEY = '_theme';

    private const MEMO_SECONDS = 3600;

    public function __construct(
        private readonly SkinCompiler $compiler,
        private readonly SkinEditor $editor,
        private readonly ?string $theme = null,
    ) {
    }

    public static function strip(array $theme): array
    {
        unset($theme[self::HASH_KEY], $theme[self::THEME_KEY]);

        return $theme;
    }

    /** The draft as it goes live: same data plus the hash of its sheet. */
    public function seal(array $theme): array
    {
        $theme = self::strip($theme);
        $theme[self::HASH_KEY] = $this->compiler->hash($this->editor->valuesOf($theme), $this->editor->decorOf($theme));
        $theme[self::THEME_KEY] = $this->theme();

        return $theme;
    }

    /**
     * The layer as the theme rendering now sees it: sealed under another theme (activated after the publish,
     * a preview) or never sealed, it is sealed again; the answer is memoized, a public page must not resolve presets.
     */
    public function current(array $theme): array
    {
        if (isset($theme[self::HASH_KEY]) && ( $theme[self::THEME_KEY] ?? null ) === $this->theme()) {
            return $theme;
        }

        if (!function_exists('cache')) {
            return $this->seal($theme);
        }

        $key = 'studio.skin.sealed.' . $this->theme() . '.' . md5(serialize(self::strip($theme)));

        return (array) cache()->callback($key, fn(): array => $this->seal($theme), self::MEMO_SECONDS);
    }

    private function theme(): string
    {
        return $this->theme ?? (string) app(ThemeManager::class)->getCurrentTheme();
    }

    /** @return string public URL of the written sheet */
    public function write(array $published): string
    {
        $theme = self::strip($published);
        $written = $this->compiler->write($this->editor->valuesOf($theme), $this->editor->decorOf($theme));

        $this->journal($written['journal'] ?? []);

        return (string) url(ltrim((string) $written['url'], '/'));
    }

    /** Public URL of the published sheet, rebuilding the file if a deploy or prune lost it. */
    public function url(array $published): ?string
    {
        $hash = $published[self::HASH_KEY] ?? null;

        if (!is_string($hash) || preg_match('/^[a-f0-9]{16}$/', $hash) !== 1) {
            return null;
        }

        if (!is_file($this->compiler->directory() . '/' . SkinCompiler::fileName($hash))) {
            return $this->write($published);
        }

        return (string) url(ltrim(SkinCompiler::url($hash), '/'));
    }

    private function journal(array $entries): void
    {
        foreach ($entries as $entry) {
            if (( $entry['reason'] ?? '' ) !== SkinCompiler::REASON_MISSING_FONT) {
                continue;
            }

            logs()->warning(sprintf(
                "Studio skin: font family '%s' has no readable files, '%s' fell back to the system stack.",
                (string) ( $entry['family'] ?? '' ),
                (string) ( $entry['key'] ?? '' ),
            ));
        }
    }
}
