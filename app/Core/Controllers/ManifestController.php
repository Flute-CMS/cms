<?php

declare(strict_types = 1);

namespace Flute\Core\Controllers;

use Flute\Core\Router\Annotations\Route;
use Flute\Core\Seo\AppIcons;
use Flute\Core\Seo\SeoHead;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

final class ManifestController extends BaseController
{
    private const SIZES = ['icon-192.png' => '192x192', 'icon-512.png' => '512x512'];

    #[Route(uri: '/manifest.webmanifest', methods: ['GET', 'HEAD'], name: 'manifest', defaults: ['_noindex' => true])]
    public function manifest(): Response
    {
        $json = json_encode(self::build(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);

        return new Response($json, 200, ['Content-Type' => 'application/manifest+json; charset=UTF-8']);
    }

    /** @return array<string, mixed> */
    public static function build(): array
    {
        $name = (string) transConfig('app.name');
        $color = AppIcons::background();

        return [
            'id' => './',
            'name' => $name,
            'short_name' => mb_strimwidth($name, 0, 12, ''),
            'start_url' => './',
            'scope' => './',
            'display' => 'standalone',
            'theme_color' => $color,
            'background_color' => $color,
            'lang' => SeoHead::langTag((string) app()->getLang()),
            'dir' => 'ltr',
            'icons' => self::icons(),
        ];
    }

    /** @return list<array<string, string>> */
    private static function icons(): array
    {
        $icons = [];
        foreach (self::SIZES as $file => $sizes) {
            $url = AppIcons::url($file);
            if ($url !== null) {
                $icons[] = ['src' => $url, 'sizes' => $sizes, 'type' => 'image/png', 'purpose' => 'any'];
            }
        }
        $maskable = AppIcons::url(AppIcons::MASKABLE);
        if ($maskable !== null) {
            $icons[] = ['src' => $maskable, 'sizes' => '512x512', 'type' => 'image/png', 'purpose' => 'maskable'];
        }

        $logo = (string) config('app.logo');
        if ($icons === [] && str_ends_with(strtolower((string) parse_url($logo, PHP_URL_PATH)), '.svg')) {
            $icons[] = ['src' => asset($logo), 'sizes' => 'any', 'type' => 'image/svg+xml', 'purpose' => 'any'];
        }

        return $icons;
    }
}
