<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Texts;

use Flute\Core\Localization\PlaceholderGuard;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Modules\Studio\Site\SiteView;
use Flute\Core\Modules\Translation\Services\TranslationService;

/**
 * The `texts` layer: `{locale: {"domain.key": text}}` laid over the i18n files; files are never written, a reset restores the file text.
 * The raw-HTML right is checked here, at write time, so no other write path can skip it.
 */
final class TextOverrides
{
    public const LAYER = 'texts';

    public const RAW_HTML_PERMISSION = 'admin.boss';

    private const KEY = '/^[A-Za-z0-9_-]+\.[A-Za-z0-9_.-]+$/';

    private const KEY_MAX = 255;

    public function __construct(
        private readonly SiteLayers $layers,
        private readonly SiteView $view,
        private readonly TranslationService $translations,
    ) {
    }

    /**
     * @throws \InvalidArgumentException message: `key` | `locale` | `empty` | `length` | `html` | `missing:<list>`
     * @throws StaleRevisionException
     */
    public function set(string $locale, string $key, string $value, int $expectedRevision): int
    {
        $original = $this->original($locale, $key);
        $value = trim($value);
        $this->check($original, $value);

        $draft = $this->draft();

        if ($value === $original) {
            unset($draft[$locale][$key]);
        } else {
            $draft[$locale][$key] = $value;
        }

        return $this->layers->write(self::LAYER, self::prune($draft), $expectedRevision);
    }

    /**
     * Undo: a whole earlier layer. Every text that differs from the current
     * draft passes the same checks as {@see set()}; removed keys need none.
     *
     * @throws \InvalidArgumentException|StaleRevisionException
     */
    public function restore(array|string $layer, int $expectedRevision): int
    {
        $target = self::clean($layer);
        $draft = $this->draft();

        foreach ($target as $locale => $texts) {
            foreach ($texts as $key => $value) {
                if (( $draft[$locale][$key] ?? null ) !== $value) {
                    $this->check($this->original($locale, $key), $value);
                }
            }
        }

        return $this->layers->write(self::LAYER, self::prune($target), $expectedRevision);
    }

    /** @throws StaleRevisionException */
    public function reset(string $locale, string $key, int $expectedRevision): int
    {
        $draft = $this->draft();
        unset($draft[$locale][$key]);

        return $this->layers->write(self::LAYER, self::prune($draft), $expectedRevision);
    }

    /** @return array<string, string> the draft overrides of one locale */
    public function list(string $locale): array
    {
        return $this->draft()[$locale] ?? [];
    }

    public function revision(): int
    {
        return $this->layers->get(self::LAYER)['revision'];
    }

    /**
     * What the translator lays over the files for this request: the published
     * layer for visitors, the draft for an editor inside Studio.
     *
     * @return array<string, string>
     */
    public function forLocale(string $locale): array
    {
        try {
            return self::clean($this->view->current()->layer(self::LAYER))[$locale] ?? [];
        } catch (\Throwable $e) {
            logs()->warning('Studio texts unavailable — ' . $e->getMessage());

            return [];
        }
    }

    /**
     * @throws \InvalidArgumentException
     * @mago-ignore analysis:mixed-assignment
     */
    public function original(string $locale, string $key): string
    {
        if (strlen($key) > self::KEY_MAX || !preg_match(self::KEY, $key)) {
            throw new \InvalidArgumentException('key');
        }

        $available = config('lang.available');

        if (!is_array($available) || !in_array($locale, $available, true)) {
            throw new \InvalidArgumentException('locale');
        }

        return $this->translations->original($key, $locale) ?? throw new \InvalidArgumentException('key');
    }

    public static function mayWriteRawHtml(): bool
    {
        return user()->can(self::RAW_HTML_PERMISSION);
    }

    /**
     * @return array<string, array<string, string>>
     * @mago-ignore analysis:mixed-assignment
     */
    public static function clean(array|string $layer): array
    {
        $out = [];

        foreach (is_array($layer) ? $layer : [] as $locale => $texts) {
            if (!is_array($texts)) {
                continue;
            }

            foreach ($texts as $key => $text) {
                if (is_string($text)) {
                    $out[(string) $locale][(string) $key] = $text;
                }
            }
        }

        return $out;
    }

    /** @throws \InvalidArgumentException message: `empty` | `length` | `html` | `missing:<list>` */
    private function check(string $original, string $value): void
    {
        if ($value === '') {
            throw new \InvalidArgumentException('empty');
        }

        if (mb_strlen($value) > PlaceholderGuard::MAX_LENGTH) {
            throw new \InvalidArgumentException('length');
        }

        $missing = PlaceholderGuard::missing($original, $value);
        if ($missing !== []) {
            throw new \InvalidArgumentException('missing:' . implode(', ', $missing));
        }

        if (!PlaceholderGuard::htmlAllowed($original, $value, self::mayWriteRawHtml())) {
            throw new \InvalidArgumentException('html');
        }
    }

    /** @return array<string, array<string, string>> */
    private function draft(): array
    {
        return self::clean($this->layers->get(self::LAYER)['draft']);
    }

    /** @param array<string, array<string, string>> $draft */
    private static function prune(array $draft): array
    {
        return array_filter($draft, static fn(array $texts): bool => $texts !== []);
    }
}
