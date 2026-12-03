<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Translations\Support;

use Flute\Admin\Packages\Translations\Sources\InterfaceSource;
use Flute\Admin\UI\PageContext;
use Flute\Core\Localization\Contracts\TranslatableSource;
use Flute\Core\Localization\Languages;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Localization\TranslatableRegistry;
use Throwable;

/**
 * Rows of the Translations screen. A text is missing when a language lacks it, or holds it in the wrong script.
 *
 * @phpstan-type Row array{key: string, group: string, groupUrl: ?string, label: string, detail: ?string, map: array<string, string>, format: string, inline: bool, url: ?string, surface: ?string, record: ?string, missing: bool, wrong: list<string>, guess: array<string, string>}
 */
final class TranslationRows
{
    public const SCOPES = ['content', 'interface'];

    /** Sidebar badge: site texts still missing a language (interface phrases are not counted). */
    private const COUNT_TTL = 600;

    /**
     * Cached: the key carries the language list and LocaleText::version(), so any save recounts.
     */
    public static function untranslatedCount(): int
    {
        if (!LocaleText::isMultilingual()) {
            return 0;
        }

        try {
            return (int) cache()->callback(self::countKey(), static fn(): int => self::countNow(), self::COUNT_TTL);
        } catch (Throwable) {
            return 0;
        }
    }

    /**
     * Interface phrases are prepared in a language before visitors see it; site texts follow the languages they see.
     *
     * @return list<string>
     */
    public static function locales(string $scope): array
    {
        return $scope === 'interface' ? Languages::editable() : LocaleText::locales();
    }

    /** @param list<Row>|null $rows content rows already built (the screen), else counted afresh */
    public static function refreshCount(?array $rows = null): void
    {
        try {
            cache()->set(self::countKey(), $rows === null ? self::countNow() : self::countOf($rows), self::COUNT_TTL);
        } catch (Throwable $e) {
            // The badge is a hint; never fail a save over it.
            logs()->debug('Translations badge not refreshed: ' . $e->getMessage());
        }
    }

    private static function countKey(): string
    {
        // Any translatable write (LocaleText::touch) or a language change starts over.
        return 'admin.translations.untranslated.'
        . md5(implode(',', LocaleText::locales()) . '|' . LocaleText::version());
    }

    private static function countNow(): int
    {
        /** @var TranslatableRegistry $registry */
        $registry = app(TranslatableRegistry::class);
        $n = 0;

        foreach ($registry->all() as $source) {
            try {
                foreach ($source->texts() as $text) {
                    $n += self::needsWork($text->map()) ? 1 : 0;
                }
            } catch (Throwable) {
                continue;
            }
        }

        return $n;
    }

    /** @param list<Row> $rows */
    private static function countOf(array $rows): int
    {
        return count(array_filter($rows, static fn(array $row): bool => self::needsWork($row['map'])));
    }

    /** @param array<string, string> $map has text, but some site language lacks it or holds another language */
    private static function needsWork(array $map): bool
    {
        if ($map === []) {
            return false;
        }

        foreach (LocaleText::locales() as $locale) {
            if (( $map[$locale] ?? '' ) === '' || LocaleText::foreignScript($map[$locale], $locale)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Sources of one scope the admin may edit: content = the source registry, interface = i18n phrases.
     *
     * @return array<string, TranslatableSource>
     */
    public static function sources(PageContext $ctx, string $scope = 'content'): array
    {
        if ($scope === 'interface') {
            $source = app(InterfaceSource::class);

            return $ctx->can($source->permission()) ? [$source->key() => $source] : [];
        }

        /** @var TranslatableRegistry $registry */
        $registry = app(TranslatableRegistry::class);
        $sources = [];

        foreach ($registry->all() as $key => $source) {
            if ($ctx->can($source->permission())) {
                $sources[$key] = $source;
            }
        }

        return $sources;
    }

    /** @return list<Row> */
    public static function all(PageContext $ctx, string $scope = 'content'): array
    {
        $locales = self::locales($scope);
        $default = $locales[0];
        $rows = [];

        foreach (self::sources($ctx, $scope) as $source) {
            $inline = $source instanceof InterfaceSource;
            $groupUrls = [];

            try {
                foreach ($source->texts() as $text) {
                    $map = $text->map();
                    $wrong = array_keys(array_filter(
                        $map,
                        static fn(string $value, string $locale): bool => LocaleText::foreignScript($value, $locale),
                        ARRAY_FILTER_USE_BOTH,
                    ));
                    if ($inline && $wrong !== []) {
                        // Phrases every file gives the same text keep it on purpose: a language's
                        // own name, a shell command, a hosting panel's menu label.
                        $same = array_count_values($map);
                        $wrong = array_values(array_filter($wrong, static fn(string $l): bool => $same[$map[$l]] < 2));
                    }
                    $group = $text->group ?? $source->label();
                    $groupUrls[$group] ??= $text->url !== null ? explode('#', $text->url)[0] : null;

                    $rows[] = [
                        'key' => $source->key() . ':' . $text->id,
                        'group' => $group,
                        'groupUrl' => $groupUrls[$group],
                        'label' => $text->label,
                        'detail' => $text->detail,
                        'map' => $map,
                        'format' => $text->format,
                        'inline' => $inline || $text->format === 'text',
                        'url' => $text->url,
                        'surface' => $text->surface,
                        'record' => $text->record,
                        'missing' =>
                            $wrong !== [] || isset($map[$default]) && array_diff($locales, array_keys($map)) !== [],
                        'wrong' => $wrong,
                        // The language a wrong cell really is in: AI can move it to its own column.
                        'guess' => array_filter(array_map(
                            static fn(string $locale): ?string => LocaleText::scriptLocale($map[$locale], $locales),
                            array_combine($wrong, $wrong),
                        )),
                    ];
                }
            } catch (Throwable $e) {
                // One broken module source must not take the whole screen down.
                logs()->warning('Translatable source ' . $source->key() . ' failed: ' . $e->getMessage());
            }
        }

        return $rows;
    }

    /**
     * @param list<Row> $rows
     * @return list<Row>
     */
    public static function search(array $rows, string $query): array
    {
        $query = trim($query);
        if ($query === '') {
            return $rows;
        }

        return array_values(array_filter($rows, static function (array $row) use ($query): bool {
            $haystack = implode("\n", [
                $row['key'],
                $row['label'],
                (string) $row['detail'],
                ...array_values($row['map']),
            ]);

            return mb_stripos($haystack, $query) !== false;
        }));
    }

    /**
     * Texts each language still needs: the text exists in some language, but
     * not (or not really) in this one.
     *
     * @param list<Row> $rows
     * @param list<string> $locales
     * @return array<string, int>
     */
    public static function untranslated(array $rows, array $locales): array
    {
        $out = [];

        foreach ($locales as $locale) {
            $out[$locale] = count(array_filter(
                $rows,
                static fn(array $row): bool => (
                    $row['map'] !== []
                    && ( ( $row['map'][$locale] ?? '' ) === '' || in_array($locale, $row['wrong'], true) )
                ),
            ));
        }

        return $out;
    }

    /**
     * @param list<Row> $rows
     * @return array{locale: string, count: int}|null
     */
    public static function stray(array $rows): ?array
    {
        $default = LocaleText::defaultLocale();
        $written = array_filter($rows, static fn(array $row): bool => ( $row['map'][$default] ?? '' ) !== '');
        $wrong = array_filter($written, static fn(array $row): bool => in_array($default, $row['wrong'], true));
        // Most of the default column is in another script; the language is the
        // one the unambiguous texts name ("Магазин" fits ru and uk, "Серверы" only ru).
        $guesses = array_count_values(array_filter(array_map(
            static fn(array $row): ?string => $row['guess'][$default] ?? null,
            $wrong,
        )));
        arsort($guesses);
        $locale = array_key_first($guesses);

        if ($locale === null || count($wrong) < 3 || ( count($wrong) * 2 ) < count($written)) {
            return null;
        }

        return ['locale' => (string) $locale, 'count' => count($wrong)];
    }
}
