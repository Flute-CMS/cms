<?php

declare(strict_types = 1);

namespace Flute\Core\Legal;

use Flute\Core\Localization\LocaleText;
use Flute\Core\Router\CompiledRouteDumper;

/**
 * Site legal documents (terms, privacy policy, public offer, rules).
 *
 * Content lives in config/legal.php, one text per language; an empty language falls back to the shipped template.
 * A non-empty external URL in the settings wins over the built-in page.
 */
final class LegalDocuments
{
    public const DOCUMENTS = ['terms', 'privacy', 'offer', 'rules'];

    private const EXTERNAL_URL_KEYS = [
        'terms' => 'auth.terms_url',
        'privacy' => 'auth.privacy_url',
        'offer' => 'lk.oferta_url',
        'rules' => 'legal.rules_url',
    ];

    private const TEMPLATE_LOCALES = ['ru', 'en'];

    public static function exists(string $document): bool
    {
        return in_array($document, self::DOCUMENTS, true);
    }

    public function slug(string $document): string
    {
        $slug = strtolower(trim((string) config('legal.documents.' . $document . '.slug', ''), '/ '));

        return preg_match('/^[a-z0-9][a-z0-9_-]{0,63}$/', $slug) === 1 ? $slug : $document;
    }

    /** The admin's own address for the document: a site path or http(s). Empty, or any other scheme, = the built-in page. */
    public function externalUrl(string $document): string
    {
        $key = self::EXTERNAL_URL_KEYS[$document] ?? null;
        $url = $key === null ? '' : trim((string) config($key, ''));

        return preg_match('~^[a-z][a-z0-9+.-]*:~i', $url) !== 1 || preg_match('~^https?://~i', $url) === 1 ? $url : '';
    }

    /**
     * Documents shown by the built-in page. One given an address of its own has no page here:
     * its slug is free for whoever serves that address (a module's `/rules`).
     *
     * @return list<string>
     */
    public function builtIn(): array
    {
        return array_values(array_filter(
            self::DOCUMENTS,
            fn(string $document): bool => $this->externalUrl($document) === '',
        ));
    }

    /** The site wrote its own text or points at its own address; false = the shipped template as is. */
    public function isConfigured(string $document): bool
    {
        return self::exists($document) && ( $this->externalUrl($document) !== '' || $this->isCustomized($document) );
    }

    public function url(string $document): string
    {
        $external = $this->externalUrl($document);

        if ($external === '') {
            return (string) url('/' . $this->slug($document));
        }

        return preg_match('~^[a-z][a-z0-9+.-]*://~i', $external) === 1 ? $external : (string) url($external);
    }

    public function title(string $document): string
    {
        return (string) __('legal.titles.' . $document);
    }

    public function isCustomized(string $document): bool
    {
        return $this->stored($document) !== [];
    }

    /**
     * Texts the admin wrote, by language.
     *
     * @return array<string, string>
     */
    public function stored(string $document): array
    {
        return LocaleText::configMap(self::contentKey($document));
    }

    /**
     * Stored text for the language, else its shipped template, else the text of
     * the default language. Placeholders unfilled.
     */
    public function source(string $document, ?string $locale = null): string
    {
        $locale = strtolower($locale ?? (string) app()->getLang());
        $stored = $this->stored($document);

        if (isset($stored[$locale])) {
            return $stored[$locale];
        }

        return in_array($locale, self::TEMPLATE_LOCALES, true)
            ? $this->template($document, $locale)
            : $stored[LocaleText::defaultLocale()] ?? $this->template($document, $locale);
    }

    /**
     * What the editor shows per site language: stored text or the shipped template.
     *
     * @return array<string, string>
     */
    public function editorValues(string $document): array
    {
        $values = [];
        foreach (LocaleText::locales() as $locale) {
            $values[$locale] =
                $this->stored($document)[$locale]
                ?? ( in_array($locale, self::TEMPLATE_LOCALES, true) ? $this->template($document, $locale) : '' );
        }

        return $values;
    }

    public function template(string $document, ?string $locale = null): string
    {
        if (!self::exists($document)) {
            return '';
        }

        $locale = strtolower($locale ?? (string) app()->getLang());
        $locale = in_array($locale, self::TEMPLATE_LOCALES, true) ? $locale : 'en';

        return (string) file_get_contents(__DIR__ . '/Resources/templates/' . $locale . '/' . $document . '.md');
    }

    /**
     * Safe HTML: placeholders are filled before markdown parsing, so their values go
     * through the same escaping/sanitizing pass as the document itself.
     */
    public function render(string $document): string
    {
        return markdown()->parse(self::fill($this->source($document), $this->placeholderValues()));
    }

    /**
     * @param array<string, string> $values placeholder => value
     */
    public static function fill(string $text, array $values): string
    {
        return strtr($text, $values);
    }

    /**
     * @return array<string, string>
     */
    public function placeholderValues(): array
    {
        $siteName = transConfig('app.name');
        $company = trim((string) config('legal.company', ''));
        $email = trim((string) config('legal.contact_email', '')) ?: trim((string) config('mail.from', ''));

        return [
            '{site_name}' => $siteName,
            '{site_url}' => (string) config('app.url', ''),
            '{company}' => $company !== '' ? $company : $siteName,
            '{contact_email}' => $email,
        ];
    }

    /**
     * Text identical to a language's template is stored as empty, so the document
     * keeps following template updates until someone actually edits it. Languages
     * missing from $content keep what they had.
     *
     * @param array<string, string>|string $content text per language, or the default language's text
     */
    public function save(string $document, array|string $content, string $slug): void
    {
        $map = LocaleText::merge($this->stored($document), $content);
        foreach ($map as $locale => $text) {
            $text = str_replace("\r\n", "\n", $text);
            $template = in_array($locale, self::TEMPLATE_LOCALES, true) ? $this->template($document, $locale) : null;
            if ($template !== null && trim($text) === trim($template)) {
                unset($map[$locale]);
            } else {
                $map[$locale] = $text;
            }
        }

        $slugChanged = $slug !== $this->slug($document);

        config()->set('legal.documents.' . $document . '.slug', $slug);
        LocaleText::configStore(self::contentKey($document), $map);
        config()->saveOne('legal');

        // The compiled matcher would keep resolving the new slug to the section fallback (a 404).
        if ($slugChanged) {
            CompiledRouteDumper::forget();
        }
    }

    public function reset(string $document): void
    {
        LocaleText::configStore(self::contentKey($document), []);
        config()->saveOne('legal');
    }

    private static function contentKey(string $document): string
    {
        return 'legal.documents.' . $document . '.content';
    }
}
