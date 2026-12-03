<?php

declare(strict_types = 1);

namespace Flute\Core\Database\Seeders;

use Flute\Core\Database\Entities\NicknameStyle;
use Flute\Core\Services\NicknameStyleService;

/**
 * Starter styles, written once into an empty catalogue so a deleted starter is never resurrected.
 * Fills use -webkit-text-fill-color; glows and outlines use currentColor, which stays the user's name colour.
 */
final class NicknameStylesSeeder implements SeederInterface
{
    private const CLIP = 'background-clip:text;-webkit-background-clip:text;-webkit-text-fill-color:transparent;';

    public function run(): void
    {
        if ((int) NicknameStyle::query()->count() > 0) {
            return;
        }

        foreach ($this->styles() as $sort => [$slug, $name, $css, $font, $price]) {
            $style = new NicknameStyle();
            $style->slug = $slug;
            $style->name = $name;
            $style->css = $css;
            $style->font = $font;
            $style->price = $price;
            $style->sort = $sort;
            $style->active = true;
            $style->saveOrFail();
        }

        NicknameStyleService::flushCache();
    }

    /** @return list<array{0: string, 1: string, 2: string, 3: ?string, 4: float}> */
    private function styles(): array
    {
        return [
            [
                'sunset',
                'Gradient sunset',
                'background-image:linear-gradient(90deg,#ff7a18,#ff3d77 55%,#b44cff);' . self::CLIP,
                null,
                0.0,
            ],
            [
                'neon',
                'Neon glow',
                'text-shadow:0 0 6px color-mix(in srgb,currentColor 70%,#22d3ee),0 0 16px #22d3ee;',
                null,
                0.0,
            ],
            [
                'gold',
                'Gold shimmer',
                "& {\n  background-image: linear-gradient(110deg,#8a5a00 0%,#e0a800 35%,#ffe27a 50%,#e0a800 65%,#8a5a00 100%);\n"
                    . "  background-size: 250% 100%;\n  "
                    . self::CLIP
                    . "\n  animation: shimmer 3s linear infinite;\n}\n"
                    . "@keyframes shimmer {\n  from { background-position: 100% 0; }\n  to { background-position: -150% 0; }\n}",
                null,
                150.0,
            ],
            [
                'outline',
                'Outline',
                '-webkit-text-stroke:1.2px currentColor;-webkit-text-fill-color:transparent;'
                    . 'text-shadow:2px 2px 0 color-mix(in srgb,currentColor 30%,transparent);',
                null,
                0.0,
            ],
            [
                'rainbow',
                'Rainbow',
                "& {\n  background-image: linear-gradient(90deg,#ff4d4d,#ffb84d,#fff04d,#4dff88,#4dc3ff,#b84dff,#ff4d4d);\n"
                    . "  background-size: 300% 100%;\n  "
                    . self::CLIP
                    . "\n  animation: slide 6s linear infinite;\n}\n"
                    . "@keyframes slide {\n  to { background-position: 300% 0; }\n}",
                null,
                300.0,
            ],
            [
                'pixel',
                'Pixel',
                'font-weight:700;letter-spacing:.02em;-webkit-font-smoothing:none;'
                    . 'text-shadow:2px 2px 0 color-mix(in srgb,currentColor 35%,transparent);',
                'mono',
                0.0,
            ],
            [
                'frost',
                'Frost',
                'background-image:linear-gradient(180deg,#bae6fd,#38bdf8 55%,#0284c7);'
                    . self::CLIP
                    . 'filter:drop-shadow(0 0 5px rgba(56,189,248,.55));',
                null,
                0.0,
            ],
            [
                'fire',
                'Fire',
                "& {\n  background-image: linear-gradient(0deg,#dc2626 0%,#f97316 45%,#fde047 100%);\n  "
                    . self::CLIP
                    . "\n  animation: flicker 1.6s ease-in-out infinite alternate;\n}\n"
                    . "@keyframes flicker {\n  from { filter: drop-shadow(0 0 3px rgba(249,115,22,.45)); }\n"
                    . "  to { filter: drop-shadow(0 -1px 8px rgba(239,68,68,.8)); }\n}",
                'unbounded',
                50.0,
            ],
        ];
    }
}
