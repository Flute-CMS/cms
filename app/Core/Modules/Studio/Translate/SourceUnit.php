<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Translate;

use Flute\Core\Localization\Contracts\TranslatableSource;
use Flute\Core\Localization\LocaleText;

/**
 * Admin-written content registered for translation (menu, footer, a module's texts: the same list the admin Translations screen shows).
 * Only empty languages, or a cell holding another language's script, are filled; a language someone wrote is never touched.
 */
final class SourceUnit implements TranslationUnit
{
    /** @var array<string, array<string, string>> id => current map, from the last missing() */
    private array $maps = [];

    public function __construct(
        private readonly TranslatableSource $source,
    ) {
    }

    public function id(): string
    {
        return 'source:' . $this->source->key();
    }

    public function label(): string
    {
        return $this->source->label();
    }

    /** @mago-ignore analysis:redundant-cast — untyped JSON / container data, narrowed where read */
    public function missing(array $targets): array
    {
        $locales = LocaleText::locales();
        $default = LocaleText::defaultLocale();
        $out = [];

        foreach ($this->source->texts() as $item) {
            $map = $item->map();
            $text = $map[$default] ?? ( $map === [] ? '' : (string) reset($map) );

            if (trim($text) === '') {
                continue;
            }

            $from = LocaleText::scriptLocale($text, $locales) ?? ( array_search($text, $map, true) ?: $default );
            $needed = array_values(array_filter(
                $targets,
                static fn(string $locale): bool => (
                    $locale !== $from
                    && ( trim($map[$locale] ?? '') === '' || LocaleText::foreignScript($map[$locale], $locale) )
                ),
            ));

            if ($needed === []) {
                continue;
            }

            $this->maps[$item->id] = $map + [$from => $text];
            $format = in_array($item->format, ['text', 'html', 'markdown'], true) ? $item->format : 'text';
            $out[] = [
                'key' => $item->id,
                'text' => $text,
                'format' => $format,
                'source' => (string) $from,
                'targets' => $needed,
            ];
        }

        return $out;
    }

    /** @mago-ignore analysis:less-specific-argument,redundant-cast — untyped JSON / container data, narrowed where read */
    public function write(array $results, array $sources): int
    {
        $count = 0;

        foreach ($results as $id => $byLocale) {
            if (!isset($this->maps[$id]) || $byLocale === []) {
                continue;
            }

            try {
                $this->source->write((string) $id, array_replace($this->maps[$id], $byLocale));
                $count += count($byLocale);
            } catch (\Throwable $e) {
                logs()->warning('Studio translate: ' . $this->id() . ' ' . $id . ' — ' . $e->getMessage());
            }
        }

        return $count;
    }
}
