<?php

declare(strict_types = 1);

namespace Flute\Core\Seo;

use Flute\Core\Database\Entities\User;

/** The layout publishes the page, site and organization; a module adds its own node with `json_ld()` and links them by `id()`. */
final class JsonLd
{
    private const FLAGS =
        JSON_HEX_TAG
            | JSON_HEX_AMP
            | JSON_HEX_APOS
            | JSON_HEX_QUOT
            | JSON_UNESCAPED_UNICODE
            | JSON_UNESCAPED_SLASHES
            | JSON_INVALID_UTF8_SUBSTITUTE
            | JSON_THROW_ON_ERROR;

    /**
     * Nulls and empty strings are dropped; `<`, `>`, `&` and quotes are escaped, so text cannot close the script.
     *
     * @param array<string, mixed> $data a node or `['@graph' => [...]]`
     */
    public static function script(array $data): string
    {
        $data = ['@context' => 'https://schema.org'] + self::clean($data);

        return '<script type="application/ld+json">' . json_encode($data, self::FLAGS) . '</script>';
    }

    /** Stable `@id` of a node the layout publishes: `website`, `organization`. */
    public static function id(string $node, ?string $base = null): string
    {
        return ( $base ?? SeoHead::base() ) . '/#' . $node;
    }

    /**
     * The profile address is left out when the profile is hidden; `$fallback` names a deleted author.
     *
     * @return array<string, mixed>
     */
    public static function person(?User $user, string $fallback): array
    {
        return [
            '@type' => 'Person',
            'name' => $user->name ?? $fallback,
            'url' => $user === null || $user->hidden
                ? null
                : (string) url(route('profile.show', ['id' => $user->getUrl()])),
        ];
    }

    /**
     * @param array<string, mixed> $entity
     * @return array<string, mixed>
     */
    public static function page(
        string $base,
        string $url,
        string $name,
        string $description,
        string $lang,
        string $site,
        string $logo,
        bool $home,
        bool $collection = false,
        array $entity = [],
    ): array {
        $page = [
            '@type' => $collection ? 'CollectionPage' : 'WebPage',
            '@id' => $url . '#webpage',
            'url' => $url,
            'name' => $name,
            'description' => $description,
            'inLanguage' => $lang,
            'isPartOf' => ['@id' => self::id('website', $base)],
        ];

        if (!empty($entity['@type'])) {
            $page['mainEntity'] = $entity
            + [
                '@id' => $url . '#main',
                'url' => $url,
                'description' => $description,
                'mainEntityOfPage' => ['@id' => $page['@id']],
            ];
        }

        if (!$home) {
            return $page;
        }

        $organization = [
            '@type' => 'Organization',
            '@id' => self::id('organization', $base),
            'name' => $site,
            'url' => $base . '/',
            'logo' => $logo,
        ];
        $website = [
            '@type' => 'WebSite',
            '@id' => self::id('website', $base),
            'url' => $base . '/',
            'name' => $site,
            'description' => $description,
            'inLanguage' => $lang,
            'publisher' => ['@id' => $organization['@id']],
        ];

        return ['@graph' => [$website, $organization, $page + ['about' => ['@id' => $organization['@id']]]]];
    }

    /**
     * @param array<mixed> $data
     * @return array<mixed>
     */
    private static function clean(array $data): array
    {
        $out = [];

        foreach ($data as $key => $value) {
            if (is_array($value)) {
                $value = self::clean($value);
            }

            if ($value === null || $value === '' || $value === []) {
                continue;
            }

            $out[$key] = $value;
        }

        return array_is_list($data) ? array_values($out) : $out;
    }
}
