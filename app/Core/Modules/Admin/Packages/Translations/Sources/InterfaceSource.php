<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Sources;

use Flute\Core\Localization\CommunityPhraseGuard;
use Flute\Core\Localization\Contracts\TranslatableSource;
use Flute\Core\Localization\InterfaceOverrides;
use Flute\Core\Localization\Languages;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Localization\PlaceholderGuard;
use Flute\Core\Localization\TranslatableText;
use Flute\Core\Modules\Translation\Services\TranslationService;
use InvalidArgumentException;

/**
 * Interface phrases from every i18n file, grouped by domain; edits go to InterfaceOverrides, never the shipped files.
 */
final class InterfaceSource implements TranslatableSource
{
    /** The language every phrase is written in first. */
    private const REFERENCE = 'en';

    /** @var array<string, array{owner: string, domain: string, texts: array<string, string>}>|null id => file texts per locale */
    private ?array $catalogue = null;

    public function key(): string
    {
        return 'ui';
    }

    public function label(): string
    {
        return __('admin-translations.scopes.interface');
    }

    public function permission(): string
    {
        return 'admin.translate';
    }

    public function texts(): iterable
    {
        $locales = Languages::editable();
        $layers = $this->layers($locales);

        foreach ($this->catalogue() as $id => $entry) {
            $map = [];
            foreach ($locales as $locale) {
                $text = $layers[$locale][$id] ?? $entry['texts'][$locale] ?? null;
                if ($text !== null) {
                    $map[$locale] = $text;
                }
            }

            [, $key] = explode('.', $id, 2);
            $html = array_filter($map, static fn(string $text): bool => preg_match('/<[a-z][^>]*>/i', $text) === 1);

            yield new TranslatableText(
                $id,
                $key,
                $map,
                $html !== [] ? 'html' : 'text',
                group: $entry['owner'] === '' || strcasecmp($entry['owner'], $entry['domain']) === 0
                    ? ( $entry['owner'] ?: $entry['domain'] )
                    : $entry['owner'] . ' · ' . $entry['domain'],
            );
        }
    }

    public function write(string $id, array $map): void
    {
        $files = $this->catalogue()[$id]['texts'] ?? null;
        if ($files === null) {
            throw new InvalidArgumentException('Unknown phrase ' . $id);
        }

        $reference = $files[LocaleText::defaultLocale()] ?? $files[self::REFERENCE] ?? (string) reset($files);
        $changes = [];

        foreach (Languages::editable() as $locale) {
            $text = trim($map[$locale] ?? '');
            $file = $this->community($locale)[$id] ?? $files[$locale] ?? null;

            if ($text === '' || $text === $file) {
                $changes[$locale][$id] = null;

                continue;
            }

            $this->check($id, $file ?? $reference, $text);
            $changes[$locale][$id] = $text;
        }

        $this->service()->interfaceOverrides()->put($changes);
    }

    /**
     * Phrases in the given language, each with the text it is translated from.
     *
     * @return array<string, array{source: string, text: string, group: string}> `domain.key` => texts
     */
    public function phrases(string $locale): array
    {
        $layer = $this->layers([$locale])[$locale];
        $out = [];

        foreach ($this->catalogue([$locale]) as $id => $entry) {
            $source = $entry['texts'][self::REFERENCE] ?? null;
            if ($source !== null) {
                $out[$id] = [
                    'source' => $source,
                    'text' => $layer[$id] ?? $entry['texts'][$locale] ?? '',
                    'group' => $entry['owner'],
                ];
            }
        }

        return $out;
    }

    /**
     * Translated phrases of every language of the site, and how many there are in all.
     *
     * @return array{total: int, done: array<string, int>}
     */
    public function progress(): array
    {
        $locales = Languages::editable();
        $layers = $this->layers($locales);
        $total = 0;
        $done = array_fill_keys($locales, 0);

        foreach ($this->catalogue() as $id => $entry) {
            if (!isset($entry['texts'][self::REFERENCE])) {
                continue;
            }
            $total++;
            foreach ($locales as $locale) {
                $done[$locale] += isset($layers[$locale][$id]) || isset($entry['texts'][$locale]) ? 1 : 0;
            }
        }

        return ['total' => $total, 'done' => $done];
    }

    /**
     * Texts made outside the screen (a file, Flute AI): each must stay as usable as its source, the rest is skipped.
     *
     * @param array<string, string> $texts `domain.key` => text
     * @return array{saved: int, skipped: int}
     */
    public function import(string $locale, array $texts): array
    {
        $phrases = $this->phrases($locale);
        $changes = [];
        $skipped = 0;

        foreach ($texts as $id => $text) {
            $text = trim($text);
            $phrase = $phrases[$id] ?? null;

            if ($text === '' || $phrase !== null && $text === $phrase['text']) {
                continue;
            }
            if (
                $phrase === null
                || mb_strlen($text) > PlaceholderGuard::MAX_LENGTH
                || !CommunityPhraseGuard::valid($phrase['source'], $text)
            ) {
                $skipped++;

                continue;
            }

            $changes[$id] = $text;
        }

        if ($changes !== []) {
            $this->service()->interfaceOverrides()->put([$locale => $changes]);
        }

        return ['saved' => count($changes), 'skipped' => $skipped];
    }

    /**
     * What lies over the files: the community's translations, then the admin's own edits.
     *
     * @param list<string> $locales
     * @return array<string, array<string, string>>
     */
    private function layers(array $locales): array
    {
        $own = $this->service()->interfaceOverrides();
        $out = [];
        foreach ($locales as $locale) {
            $out[$locale] = array_replace($this->community($locale), $own->forLocale($locale));
        }

        return $out;
    }

    /** @return array<string, string> */
    private function community(string $locale): array
    {
        return config('lang.community_sync', true) ? $this->service()->community()->forLocale($locale) : [];
    }

    /** A phrase must keep every placeholder of the text it replaces and add no markup it did not have. */
    private function check(string $id, string $original, string $text): void
    {
        if (mb_strlen($text) > PlaceholderGuard::MAX_LENGTH) {
            throw new InvalidArgumentException($id . ': ' . __('admin-translations.errors.length'));
        }

        $missing = PlaceholderGuard::missing($original, $text);
        if ($missing !== []) {
            throw new InvalidArgumentException(
                $id . ': '
                    . __('admin-translations.errors.placeholders', [
                        ':list' => implode(', ', $missing),
                    ]),
            );
        }

        if (!PlaceholderGuard::htmlAllowed($original, $text, user()->can('admin.boss'))) {
            throw new InvalidArgumentException($id . ': ' . __('admin-translations.errors.html'));
        }
    }

    /**
     * File texts only: no overrides, no fallback language. English is always there to translate from.
     *
     * @param list<string> $locales read besides the site's own
     * @return array<string, array{owner: string, domain: string, texts: array<string, string>}>
     */
    private function catalogue(array $locales = []): array
    {
        if ($this->catalogue !== null && array_diff($locales, Languages::editable()) === []) {
            return $this->catalogue;
        }

        $locales = [...$locales, ...Languages::editable(), self::REFERENCE];
        $entries = [];

        foreach ($this->service()->catalogueFiles() as $file) {
            if (!in_array($file['locale'], $locales, true)) {
                continue;
            }

            $data = ( static fn(string $path): mixed => include $path )($file['path']);
            if (!is_array($data)) {
                continue;
            }

            // ponytail: the owner is read from the path (app/Modules/<Name>/…); a module outside it reads as core.
            $owner = preg_match('~/app/Modules/([^/]+)/~', str_replace('\\', '/', $file['path']), $m) === 1
                ? $m[1]
                : '';

            foreach (self::flatten($data) as $key => $text) {
                $id = $file['domain'] . '.' . $key;
                $entries[$id] ??= ['owner' => $owner, 'domain' => $file['domain'], 'texts' => []];
                $entries[$id]['texts'][$file['locale']] ??= $text;
            }
        }

        uasort(
            $entries,
            static fn(array $a, array $b): int => (
                [$a['owner'] !== '', $a['owner'], $a['domain']] <=> [
                    $b['owner'] !== '',
                    $b['owner'],
                    $b['domain'],
                ]
            ),
        );

        return $this->catalogue = $entries;
    }

    /**
     * @param array<array-key, mixed> $data
     * @return array<string, string>
     */
    private static function flatten(array $data, string $prefix = ''): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            $key = $prefix . $key;
            if (is_array($value)) {
                $out += self::flatten($value, $key . '.');
            } elseif (is_string($value) && trim($value) !== '') {
                $out[$key] = $value;
            }
        }

        return $out;
    }

    private function service(): TranslationService
    {
        /** @var TranslationService */
        return app(TranslationService::class);
    }
}
