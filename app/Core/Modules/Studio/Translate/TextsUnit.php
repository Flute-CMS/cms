<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Translate;

use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Document\StaleRevisionException;
use Flute\Core\Modules\Studio\Texts\TextOverrides;

/**
 * Interface phrases the owner rewrote in Studio: the other languages are filled with a translation through TextOverrides::set().
 */
final class TextsUnit implements TranslationUnit
{
    public function __construct(
        private readonly TextOverrides $texts,
        private readonly string $label,
    ) {
    }

    public function id(): string
    {
        return 'texts';
    }

    public function label(): string
    {
        return $this->label;
    }

    public function missing(array $targets): array
    {
        $byLocale = [];
        foreach (LocaleText::locales() as $locale) {
            $byLocale[$locale] = $this->texts->list($locale);
        }

        $out = [];
        $seen = [];

        foreach ($byLocale as $source => $overrides) {
            foreach ($overrides as $key => $text) {
                if (isset($seen[$key])) {
                    continue;
                }

                $seen[$key] = true;
                $needed = array_values(array_filter(
                    $targets,
                    static fn(string $locale): bool => $locale !== $source && !isset($byLocale[$locale][$key]),
                ));

                if ($needed !== []) {
                    $format = $text !== strip_tags($text) ? 'html' : 'text';
                    $out[] = [
                        'key' => $key,
                        'text' => $text,
                        'format' => $format,
                        'source' => $source,
                        'targets' => $needed,
                    ];
                }
            }
        }

        return $out;
    }

    public function write(array $results, array $sources): int
    {
        $count = 0;
        $now = [];

        foreach ($this->missing(LocaleText::locales()) as $item) {
            $now[$item['key']] = $item;
        }

        foreach ($results as $key => $byLocale) {
            $item = $now[$key] ?? null;

            // The phrase was rewritten while the model worked: the answer translates a text that is gone.
            if ($item === null || $item['text'] !== ( $sources[$key] ?? null )) {
                continue;
            }

            foreach ($byLocale as $locale => $text) {
                // Filled by a person meanwhile: theirs stays.
                if (!in_array($locale, $item['targets'], true)) {
                    continue;
                }

                try {
                    $this->texts->set($locale, $key, $text, $this->texts->revision());
                    $count++;
                } catch (\InvalidArgumentException|StaleRevisionException) {
                    // A placeholder the translation lost, or a phrase edited meanwhile: left as it was.
                    continue;
                }
            }
        }

        return $count;
    }
}
