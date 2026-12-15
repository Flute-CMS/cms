<?php

declare(strict_types = 1);

namespace Flute\Core\Localization;

use Flute\Core\Services\ConfigurationService;

/**
 * Admin-authored text in several site languages, without translation keys.
 *
 * Entity columns store a plain string (= the default language) or a JSON map
 * `{"en":"Home","ru":"Главная"}`; {@see transValue()} reads both. Config values
 * never change type: the default language stays a plain string at its own key
 * (`app.name`), other languages sit in a side-car leaf (`app.i18n.name.ru`), so a
 * theme or module that echoes `config('app.name')` keeps working.
 */
final class LocaleText
{
    /** Languages written in a script other than Latin → a regex class of that script. */
    private const SCRIPTS = [
        'ru' => '\p{Cyrillic}',
        'uk' => '\p{Cyrillic}',
        'be' => '\p{Cyrillic}',
        'bg' => '\p{Cyrillic}',
        'kk' => '\p{Cyrillic}',
        'ky' => '\p{Cyrillic}',
        'mk' => '\p{Cyrillic}',
        'mn' => '\p{Cyrillic}',
        'tg' => '\p{Cyrillic}',
        'el' => '\p{Greek}',
        'ar' => '\p{Arabic}',
        'fa' => '\p{Arabic}',
        'ur' => '\p{Arabic}',
        'he' => '\p{Hebrew}',
        'ka' => '\p{Georgian}',
        'hy' => '\p{Armenian}',
        'th' => '\p{Thai}',
        'hi' => '\p{Devanagari}',
        'bn' => '\p{Bengali}',
        'ta' => '\p{Tamil}',
        'ko' => '\p{Hangul}',
        'zh' => '\p{Han}',
        'ja' => '[\p{Han}\p{Hiragana}\p{Katakana}]',
    ];

    /** Letters that tell Cyrillic languages apart ({@see scriptLocale()}). */
    private const LETTERS = [
        'ru' => '[ыэъёЫЭЪЁ]',
        'uk' => '[іїєґІЇЄҐ]',
        'be' => '[ўЎ]',
        'bg' => '[ѝЍ]',
        'kk' => '[әғқңөұүһӘҒҚҢӨҰҮҺ]',
    ];

    /** Latin-script languages; a language in neither list (sr, …) is never judged. */
    private const LATIN = [
        'en',
        'de',
        'fr',
        'es',
        'it',
        'pt',
        'nl',
        'pl',
        'cs',
        'sk',
        'sl',
        'hr',
        'bs',
        'ro',
        'hu',
        'tr',
        'az',
        'uz',
        'fi',
        'et',
        'lv',
        'lt',
        'sv',
        'da',
        'no',
        'nb',
        'nn',
        'is',
        'ga',
        'ca',
        'eu',
        'gl',
        'sq',
        'mt',
        'id',
        'ms',
        'vi',
        'tl',
        'af',
        'sw',
    ];

    /** Language code → flag file where they differ (`public/assets/img/langs/<country>.svg`). */
    private const FLAGS = [
        'ar' => 'sa',
        'cs' => 'cz',
        'he' => 'il',
        'nb' => 'no',
        'nn' => 'no',
        'sv' => 'se',
    ];

    /** Cache key bumped by every write of a translatable value ({@see touch()}). */
    public const VERSION_KEY = 'i18n.texts.version';

    private static bool $changed = false;

    /**
     * A translatable value was written: derived data keys on version(), so encode() and configStore() call this.
     */
    public static function touch(): void
    {
        self::$changed = true;

        try {
            if (function_exists('cache')) {
                cache()->set(self::VERSION_KEY, (string) hrtime(true));
            }
        } catch (\Throwable $e) {
            // A hint for derived data only; never fail a save over it.
            unset($e);
        }
    }

    /**
     * True once this request wrote a translatable value; reading clears the flag,
     * so a long-lived worker (or the next test) does not report it again.
     */
    public static function changed(): bool
    {
        $changed = self::$changed;
        self::$changed = false;

        return $changed;
    }

    public static function version(): string
    {
        try {
            return function_exists('cache') ? (string) cache()->get(self::VERSION_KEY, '0') : '0';
        } catch (\Throwable) {
            return '0';
        }
    }

    /** URL of the language's flag image, null when none ships. */
    public static function flag(string $locale): ?string
    {
        $file = 'assets/img/langs/' . ( Languages::OFFERED[$locale] ?? self::FLAGS[$locale] ?? $locale ) . '.svg';

        return is_file(BASE_PATH . 'public/' . $file) ? (string) asset($file) : null;
    }

    public static function defaultLocale(): string
    {
        $locale = config('lang.locale', 'en');

        return is_string($locale) && $locale !== '' ? $locale : 'en';
    }

    /**
     * Site languages, default first.
     *
     * @return non-empty-list<string>
     */
    public static function locales(): array
    {
        $default = self::defaultLocale();
        $available = (array) config('lang.available', []);
        $locales = [$default];

        foreach ($available as $code) {
            if (is_string($code) && $code !== '' && !in_array($code, $locales, true)) {
                $locales[] = $code;
            }
        }

        return $locales;
    }

    public static function isMultilingual(): bool
    {
        return count(self::locales()) > 1;
    }

    /**
     * Any stored shape → non-empty texts keyed by locale. A plain string is the
     * default language; a legacy translation key ("def.home") expands into its
     * catalogue text per site language.
     *
     * @return array<string, string>
     */
    public static function toMap(mixed $value): array
    {
        if (is_string($value)) {
            $trimmed = trim($value);
            if (self::blank($trimmed)) {
                return [];
            }

            if ($trimmed[0] === '{') {
                $decoded = json_decode($trimmed, true);
                if (is_array($decoded)) {
                    return self::clean($decoded);
                }
            }

            return self::fromKey($value) ?? [self::defaultLocale() => $value];
        }

        return is_array($value) ? self::clean($value) : [];
    }

    /**
     * Posted texts over the stored ones. Only the languages present in the post
     * change — a form that shows one language never wipes the others — and an
     * emptied language is removed (it falls back to the default again).
     *
     * @return array<string, string>
     */
    public static function merge(mixed $stored, mixed $posted): array
    {
        $map = self::toMap($stored);

        if (!is_array($posted)) {
            $posted = [self::defaultLocale() => is_scalar($posted) ? (string) $posted : ''];
        }

        foreach ($posted as $locale => $text) {
            if (!is_string($locale) || preg_match('/^[a-z]{2,3}(?:[-_][A-Za-z]{2,4})?$/', $locale) !== 1) {
                continue;
            }

            $text = is_scalar($text) ? trim((string) $text) : '';
            if (self::blank($text)) {
                unset($map[$locale]);
            } else {
                $map[$locale] = $text;
            }
        }

        return $map;
    }

    /** Column shape: '' · a plain string when only the default language is set · JSON. */
    public static function encode(array $map): string
    {
        self::touch();
        $map = self::clean($map);

        if ($map === []) {
            return '';
        }

        $default = self::defaultLocale();
        if (count($map) === 1 && isset($map[$default])) {
            return $map[$default];
        }

        return (string) json_encode($map, JSON_UNESCAPED_UNICODE);
    }

    /** Text for $locale: that language, else the default, else the first one set. */
    public static function pick(array $map, ?string $locale = null): string
    {
        $map = self::clean($map);
        $locale ??= self::currentLocale();

        if (isset($map[$locale])) {
            return $map[$locale];
        }

        // Default first, then the site's language order — never the map's
        // insertion order, which is whatever was saved last.
        foreach (self::locales() as $code) {
            if (isset($map[$code])) {
                return $map[$code];
            }
        }

        return $map === [] ? '' : (string) reset($map);
    }

    /**
     * Config value as a locale map (`app.name` + `app.i18n.name.*`).
     *
     * @return array<string, string>
     */
    public static function configMap(string $key): array
    {
        $base = config($key);
        $map = is_string($base) && trim($base) !== '' ? [self::defaultLocale() => $base] : [];
        $extra = config(self::sidecar($key));

        foreach (is_array($extra) ? self::clean($extra) : [] as $locale => $text) {
            $map[$locale] ??= $text;
        }

        return $map;
    }

    /**
     * Store a locale map into config (call `config()->save()` afterwards). An
     * empty default language keeps the key an empty string, never an array.
     *
     * @param array<string, string> $map
     */
    public static function configStore(string $key, array $map): void
    {
        self::touch();
        $map = self::clean($map);
        $default = self::defaultLocale();

        /** @var ConfigurationService $config */
        $config = config();
        $config->set($key, $map[$default] ?? '');
        unset($map[$default]);

        // Absent languages are dropped from the side-car (the save forgets their
        // leaves); a single-language site never grows an empty `i18n` block.
        if ($map !== [] || config(self::sidecar($key)) !== null) {
            $config->set(self::sidecar($key), $map);
        }
    }

    public static function configText(string $key, ?string $locale = null): string
    {
        $locale ??= self::currentLocale();

        if ($locale !== self::defaultLocale()) {
            $text = config(self::sidecar($key) . '.' . $locale);
            if (is_string($text) && trim($text) !== '') {
                return $text;
            }
        }

        $base = config($key);

        return is_scalar($base) ? (string) $base : '';
    }

    /** The language of the current request. */
    public static function currentLocale(): string
    {
        $app = app();

        return is_object($app) && method_exists($app, 'getLang') ? (string) $app->getLang() : self::defaultLocale();
    }

    /**
     * True when $text is clearly not written in $locale's script: Cyrillic in
     * an English cell, Latin prose in a Russian one. Markup, placeholders, URLs
     * and e-mails are ignored; a short token or a capitalised brand name
     * ("Discord", "Counter-Strike 2") never counts.
     *
     * ponytail: script check only — it cannot tell German from English or
     * Russian from Ukrainian; a real language detector if that ever matters.
     */
    public static function foreignScript(string $text, string $locale): bool
    {
        $own = self::script($locale);
        if ($own === null) {
            return false;
        }

        $plain = (string) preg_replace(
            '~(?:https?://|mailto:)\S+|\S+@\S+|\{\{[^}]*\}\}|\{[^}]*\}|%\w+%|:\w+~u',
            ' ',
            html_entity_decode(strip_tags($text), ENT_QUOTES | ENT_HTML5),
        );
        $letters = (int) preg_match_all('/\p{L}/u', $plain);
        if ($letters < 3) {
            return false;
        }

        $mine = (int) preg_match_all('/' . $own . '/u', $plain);
        if ($own === '\p{Latin}') {
            // Mostly another script, or a lowercase word of one ("VIP со скидками").
            return ( $mine * 2 ) < $letters || preg_match('/(?<!\p{L})[^\P{Ll}\p{Latin}]{3,}/u', $plain) === 1;
        }

        if ($mine > 0) {
            return false;
        }

        // No letter of its own script: another non-Latin script is wrong for
        // sure; Latin is wrong only as prose (a lowercase word after another).
        return (
            (int) preg_match_all('/\p{Latin}/u', $plain) < $letters
            || preg_match('/\p{L}[\p{L}\'-]*\s+\p{Ll}[\p{L}\'-]*(?![\p{L}\p{N}])/u', $plain) === 1
        );
    }

    /**
     * The one site language $text reads as by script — Russian typed into the
     * English cell on an en/ru site → `ru`; null when no language or several
     * (a brand name, a short token, two Latin languages) fit.
     *
     * @param list<string> $locales
     */
    public static function scriptLocale(string $text, array $locales): ?string
    {
        $fits = array_values(array_filter(
            $locales,
            static fn(string $locale): bool => self::script($locale) !== null && !self::foreignScript($text, $locale),
        ));

        if (count($fits) > 1) {
            // Same script (ru/uk/be): a letter only one of them has decides.
            $fits = array_values(array_filter(
                $fits,
                static fn(string $locale): bool => (
                    isset(self::LETTERS[$locale])
                    && preg_match('/' . self::LETTERS[$locale] . '/u', $text) === 1
                ),
            ));
        }

        return count($fits) === 1 ? $fits[0] : null;
    }

    /** Regex class of the script $locale is written in; null for a language never judged. */
    private static function script(string $locale): ?string
    {
        $lang = strtolower(substr($locale, 0, strcspn($locale, '-_')));

        return self::SCRIPTS[$lang] ?? ( in_array($lang, self::LATIN, true) ? '\p{Latin}' : null );
    }

    /** `app.name` → `app.i18n.name`, `legal.documents.terms.content` → `legal.i18n.documents.terms.content`. */
    public static function sidecar(string $key): string
    {
        [$file, $rest] = array_pad(explode('.', $key, 2), 2, '');

        return $file . '.i18n.' . $rest;
    }

    /**
     * @param array<array-key, mixed> $map
     * @return array<string, string>
     */
    private static function clean(array $map): array
    {
        $out = [];

        foreach ($map as $locale => $text) {
            if (is_string($locale) && $locale !== '' && is_scalar($text) && !self::blank((string) $text)) {
                $out[$locale] = (string) $text;
            }
        }

        return $out;
    }

    /** Whitespace, or markup with no text (an emptied rich editor leaves `<p></p>`). */
    private static function blank(string $text): bool
    {
        $text = trim($text);

        return $text === '' || $text[0] === '<' && trim(html_entity_decode(strip_tags($text, '<img>'))) === '';
    }

    /** @return array<string, string>|null */
    private static function fromKey(string $value): ?array
    {
        if (!str_contains($value, '.') || str_contains($value, ' ')) {
            return null;
        }

        $map = [];
        foreach (self::locales() as $locale) {
            // Only a language's own text: the fallback one would differ with the admin's UI language.
            $text = translation()->has($value, $locale) ? __($value, [], $locale) : '';
            if ($text !== $value && $text !== '') {
                $map[$locale] = $text;
            }
        }

        if ($map === []) {
            // No site language has it: the fallback text beats showing the raw key.
            $text = __($value, [], self::defaultLocale());

            return $text !== $value && $text !== '' ? [self::defaultLocale() => $text] : null;
        }

        return $map;
    }
}
