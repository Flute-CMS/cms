<?php

declare(strict_types = 1);

namespace Flute\Core\Seo;

final class SeoHead
{
    /** Site locales whose code is not their BCP 47 tag. */
    private const TAGS = ['br' => 'pt-BR'];

    private const REGIONS = [
        'en' => 'en_US',
        'ru' => 'ru_RU',
        'uk' => 'uk_UA',
        'pl' => 'pl_PL',
        'de' => 'de_DE',
        'fr' => 'fr_FR',
        'es' => 'es_ES',
        'pt' => 'pt_PT',
        'br' => 'pt_BR',
        'zh' => 'zh_CN',
        'ja' => 'ja_JP',
        'cs' => 'cs_CZ',
        'sv' => 'sv_SE',
        'uz' => 'uz_UZ',
        'bg' => 'bg_BG',
    ];

    /** `$exact`: a title written by hand for search results, never wrapped in the template. */
    public static function title(string $title, string $site, string $template, bool $exact = false): string
    {
        $title = trim($title);
        $site = trim($site);

        if ($title === '') {
            return $site;
        }

        if ($exact || !str_contains($template, ':title') || $site === '' || mb_stripos($title, $site) !== false) {
            return $title;
        }

        return strtr($template, [':title' => $title, ':site' => $site]);
    }

    /**
     * Only a page past the first and a language switch survive, so sorting, filters, tracking and htmx
     * parameters never make a duplicate.
     *
     * @param array<string, mixed> $query
     * @param list<string> $locales
     */
    public static function canonical(string $base, string $path, array $query, array $locales): string
    {
        $kept = self::page($query);
        $lang = $query['lang'] ?? null;

        if (is_string($lang) && in_array($lang, $locales, true)) {
            $kept['lang'] = $lang;
        }

        return self::url($base, $path, $kept);
    }

    /**
     * @param array<string, mixed> $query
     * @param list<string> $locales
     * @return array<string, string>
     */
    public static function alternates(string $base, string $path, array $query, array $locales): array
    {
        if (count($locales) < 2) {
            return [];
        }

        $page = self::page($query);
        $links = ['x-default' => self::url($base, $path, $page)];

        foreach ($locales as $locale) {
            $links[self::langTag($locale)] = self::url($base, $path, $page + ['lang' => $locale]);
        }

        return $links;
    }

    public static function langTag(string $locale): string
    {
        $locale = strtolower($locale);

        return self::TAGS[$locale] ?? $locale;
    }

    public static function ogLocale(string $locale): string
    {
        $locale = strtolower($locale);

        return self::REGIONS[$locale] ?? $locale;
    }

    public static function base(): string
    {
        return self::baseOf((string) config('app.url'), request());
    }

    /** Without `app.url` the Host header is the visitor's to set: it is used only once trusted hosts vet it. */
    public static function baseOf(string $appUrl, \Symfony\Component\HttpFoundation\Request $request): string
    {
        $url = rtrim($appUrl, '/');
        if ($url !== '') {
            return $url;
        }

        return \Symfony\Component\HttpFoundation\Request::getTrustedHosts() === []
            ? $request->getBasePath()
            : $request->getSchemeAndHttpHost() . $request->getBasePath();
    }

    /**
     * @param array<string, mixed> $query
     * @return array<string, string>
     */
    private static function page(array $query): array
    {
        $page = $query['page'] ?? null;

        return is_string($page) && ctype_digit($page) && (int) $page > 1 ? ['page' => (string) (int) $page] : [];
    }

    /** @param array<string, string> $query */
    private static function url(string $base, string $path, array $query): string
    {
        $url = rtrim($base, '/') . '/' . ltrim($path, '/');

        return $query === [] ? $url : $url . '?' . http_build_query($query);
    }
}
