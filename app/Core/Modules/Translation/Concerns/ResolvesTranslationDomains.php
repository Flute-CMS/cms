<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Translation\Concerns;

use Flute\Core\Modules\Translation\Services\OverridableTranslator;
use Flute\Core\Theme\ThemeTranslations;

/**
 * Lazy per-domain resource resolution for TranslationService.
 */
trait ResolvesTranslationDomains
{
    /** @var array<string, string> locale => the theme whose texts its catalogue holds */
    private array $themeTextsOf = [];

    protected function ensureDomainLoaded(string $domain, string $locale): void
    {
        if ($domain === ThemeTranslations::DOMAIN) {
            $this->readThemeTexts($locale);

            return;
        }

        // Asked on every translated string: a domain already registered skips the file checks.
        if (isset($this->loadedDomains[$locale][$domain])) {
            return;
        }

        $file = $this->resolveDomainFile($locale, $domain);
        if ($file === null) {
            return;
        }
        if (!isset($this->loadedFiles[$file])) {
            $this->registerResource($file, $locale, $domain);
        }
    }

    /**
     * The theme is known only once the template is up, and a Studio preview renders another one than the active:
     * so its texts go into the in-memory catalogue on the first lookup, never into a compiled one.
     */
    private function readThemeTexts(string $locale): void
    {
        $theme = app()->getTheme();

        if (
            ( $this->themeTextsOf[$locale] ?? null ) === $theme
            || !$this->translator instanceof OverridableTranslator
        ) {
            return;
        }

        $this->themeTextsOf[$locale] = $theme;
        $texts = $this->cache->themeTexts(ThemeTranslations::files($theme, $locale), ThemeTranslations::texts(...));
        $this->translator->fillTexts($texts, ThemeTranslations::DOMAIN, $locale);
    }

    /**
     * A file registered from outside the listed directories is not part of what a compiled catalogue is keyed by:
     * a catalogue compiled before the file was registered lacks it, so its texts are read from the file itself.
     * A directory a package loads later than the manifest was built (a package nested inside a module) is as unlisted as a single file.
     */
    protected function readUnlistedDomain(string $domain, string $locale): void
    {
        $file = $this->domainFileIndex[$locale][$domain] ?? '';
        if ($file === '' || !$this->translator instanceof OverridableTranslator) {
            return;
        }

        $root = dirname($file, 2);
        if (isset($this->preloadedDirFiles[$root]) || $root === rtrim(BASE_PATH, '/\\') . '/i18n') {
            return;
        }

        $this->translator->fill($file, $domain, $locale);
    }

    protected function resolveDomainFile(string $locale, string $domain): ?string
    {
        if (isset($this->domainFileIndex[$locale][$domain])) {
            $cachedPath = $this->domainFileIndex[$locale][$domain];
            if ($cachedPath === '') {
                return null;
            }

            $cached = $this->fs->normalizeTranslationPath($cachedPath);

            if ($cached !== null) {
                return $this->domainFileIndex[$locale][$domain] = $cached;
            }

            unset($this->domainFileIndex[$locale][$domain]);
        }

        if ($this->knownTranslationDirectoriesRegistered) {
            $this->domainFileIndex[$locale][$domain] = '';

            return null;
        }

        $corePath = path('i18n/' . $locale . '/' . $domain . '.php');
        if (file_exists($corePath)) {
            return $this->domainFileIndex[$locale][$domain] = $corePath;
        }

        foreach (array_keys($this->translationDirectories) as $dir) {
            $candidate =
                rtrim($dir, DIRECTORY_SEPARATOR)
                . DIRECTORY_SEPARATOR
                . $locale
                . DIRECTORY_SEPARATOR
                . $domain
                . '.php';
            if (file_exists($candidate)) {
                return $this->domainFileIndex[$locale][$domain] = $candidate;
            }
        }

        $this->domainFileIndex[$locale][$domain] = '';

        return null;
    }
}
