<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use Flute\Core\Modules\Sections\Fields\Field;
use Flute\Core\Modules\Sections\Recipe\AxisSchema;
use Flute\Core\Modules\Sections\Sections\BlockModel;
use Flute\Core\Modules\Sections\Sections\DataPolicy;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionMeta;
use Flute\Core\Modules\Sections\Support\UrlSanitizer;
use Flute\Core\Services\FooterService;
use Flute\Core\Support\UrlSupport;

/**
 * Socials from footer settings: public-safe projection of
 * FooterService::socials() only — name/icon + sanitized url.
 */
final class SocialsSection extends Section
{
    use DefaultTemplate;

    public static function key(): string
    {
        return 'socials';
    }

    public static function meta(): SectionMeta
    {
        return new SectionMeta(
            label: 'sections.catalog.socials.label',
            icon: 'sl.linear.share',
            category: 'content',
            dataPolicy: new DataPolicy(
                editorMode: DataPolicy::EDITOR_REAL,
                ttl: 300,
                errorTtl: 5,
                cacheEmpty: false,
                failSoft: true,
            ),
        );
    }

    public static function starter(): array
    {
        return ['title' => self::starterText('socials.title')];
    }

    public static function fields(): array
    {
        return [
            Field::text('eyebrow')->max(40),
            Field::text('title')->max(80),
            Field::toggle('show_labels'),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'minimal'];
    }

    public static function axes(): array
    {
        return AxisSchema::without(AxisSchema::MEDIA);
    }

    public static function view(): string
    {
        return 'sections::sections.socials';
    }

    public function data(array $settings, SectionContext $ctx): array
    {
        try {
            /** @var FooterService $footer */
            $footer = app(FooterService::class);
            $socials = $footer->socials()->all(); // @mago-expect analysis:mixed-assignment — FooterSocialService::all() is untyped
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.socials.lookup_failed', ['error' => $e->getMessage()]);

            return [];
        }

        return ['socials' => self::projectSocials(is_array($socials) ? $socials : [])];
    }

    /**
     * Public-safe projection: name/icon/url; unsafe URLs are dropped.
     *
     * @param array<array-key, mixed> $socials
     * @return array<array{name: string, url: string, icon: string}>
     */
    public static function projectSocials(array $socials): array
    {
        $out = [];
        foreach ($socials as $social) { // @mago-expect analysis:mixed-assignment — raw entities/arrays from the service
            // @mago-expect analysis:mixed-assignment — raw entities/arrays from the service
            $name = is_object($social) ? $social->name ?? '' : $social['name'] ?? '';
            // @mago-expect analysis:mixed-assignment — raw entities/arrays from the service
            $url = is_object($social) ? $social->url ?? null : $social['url'] ?? null;
            // @mago-expect analysis:mixed-assignment — raw entities/arrays from the service
            $icon = is_object($social) ? $social->icon ?? '' : $social['icon'] ?? '';

            if (!is_string($url)) {
                continue;
            }
            $url = UrlSupport::isLink($url) ? UrlSupport::external($url) ?? UrlSanitizer::sanitize($url) : null;
            if ($url === null) {
                continue;
            }

            $out[] = [
                'name' => is_string($name) ? $name : '',
                'url' => $url,
                'icon' => is_string($icon) ? $icon : '',
            ];
        }

        return $out;
    }

    private const BRANDS = [
        'discord' => ['discord.gg', 'discord.com'],
        'telegram' => ['t.me', 'telegram.me'],
        'youtube' => ['youtube.com', 'youtu.be'],
        'steam' => ['steamcommunity.com', 'store.steampowered.com', 's.team'],
        'vk' => ['vk.com', 'vk.ru'],
        'twitch' => ['twitch.tv'],
        'tiktok' => ['tiktok.com'],
        'x' => ['x.com', 'twitter.com'],
        'instagram' => ['instagram.com'],
        'github' => ['github.com'],
    ];

    /**
     * What the link shows besides its name: the address without the scheme, and the network it belongs to.
     *
     * @return array{handle: string, brand: string}
     */
    public static function present(string $url): array
    {
        $host = preg_replace('/^www\./', '', strtolower((string) parse_url($url, PHP_URL_HOST))) ?? '';
        $brand = '';
        foreach (self::BRANDS as $name => $hosts) {
            if (in_array($host, $hosts, true)) {
                $brand = 'is-' . $name;
                break;
            }
        }

        return [
            'handle' => $host . rtrim((string) parse_url($url, PHP_URL_PATH), '/'),
            'brand' => $brand,
        ];
    }

    public static function model(array $settings, array $data): array
    {
        $socials = [];

        foreach (is_array($data['socials'] ?? null) ? $data['socials'] : [] as $social) {
            if (is_array($social)) {
                $socials[] =
                    [
                        'name' => transValue($social['name'] ?? ''),
                        'url' => is_string($social['url'] ?? null) ? $social['url'] : '',
                        'icon' => is_string($social['icon'] ?? null) ? $social['icon'] : '',
                    ] + self::present(is_string($social['url'] ?? null) ? $social['url'] : '');
            }
        }

        return BlockModel::flatten(
            self::headModel($settings)
            + [
                'socials' => $socials,
                'has_socials' => $socials !== [],
                'show_labels' => !empty($settings['show_labels']),
                'icon_class' => empty($settings['show_labels']) ? 'is-icon' : '',
            ]
            + $settings,
        );
    }
}
