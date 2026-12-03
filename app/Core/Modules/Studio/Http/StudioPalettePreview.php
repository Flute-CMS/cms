<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Content\PaletteSamples;
use Flute\Core\Modules\Studio\Presets\PresetRegistry;

/**
 * Thumbnails are real renders: the page keeps its own <head> (theme CSS, draft skin); the body is one sample of each block.
 */
final class StudioPalettePreview
{
    public const VIEW = 'studio::site.palette-page';

    public static function page(string $content, string $head): string
    {
        $end = stripos($content, '</head>');
        $top = $end === false ? '<!DOCTYPE html><html><head>' : substr($content, 0, $end);

        return $top . $head . (string) view(self::VIEW, ['cards' => self::cards(), 'site' => self::body($content)]);
    }

    /** The page's own body, inert: a frame block's card borrows the theme containers it sits in on the site. */
    private static function body(string $content): string
    {
        $start = stripos($content, '<body');
        $open = $start === false ? false : strpos($content, '>', $start);
        $close = strripos($content, '</body>');

        return $open === false || $close === false || $close < $open
            ? ''
            : substr($content, $open + 1, $close - $open - 1);
    }

    /**
     * @return list<array{type: string, preset: string, icon: string, category: string, html: string}>
     *
     * @mago-ignore analysis:mixed-assignment,mixed-argument,mixed-method-access,mixed-array-access,mixed-property-access,invalid-iterator,non-documented-property — container services and catalog rows are untyped
     */
    private static function cards(): array
    {
        $registry = app(SectionRegistry::class);
        $renderer = app(SectionRenderer::class);
        $samples = new PaletteSamples(
            $registry,
            static fn(string $key): string => __('sections.studio.fields.' . $key),
            static fn(string $key): string => __('studio.palette.sample.' . $key),
        );
        $context = new SectionContext(SectionContext::MODE_PREVIEW);
        /** @var PresetRegistry $presets */
        $presets = app(PresetRegistry::class);
        $cards = [];

        // The page itself may have printed the section stylesheets already; its body is gone now.
        request()->attributes->remove(SectionRenderer::STYLES_ATTRIBUTE);

        foreach (app(BlockCatalog::class)->palette(true) as $entry) {
            $type = (string) $entry['type'];
            $node = $samples->node($type);

            if (is_array($entry['settings'] ?? null) && $node !== []) {
                $node['settings'] = $entry['settings']; // an authored component previews with its own defaults
            }

            $cards[] = self::card(
                $entry,
                (string) ( $entry['preset'] ?? '' ),
                self::render($renderer, $node, $context),
            );

            // A saved look previews as the same sample wearing that look's settings and style.
            foreach ($presets->blocks($type) as $preset) {
                $look = $node === []
                    ? []
                    : [
                        'settings' => array_replace(
                            is_array($node['settings']) ? $node['settings'] : [],
                            $preset->settings,
                        ),
                        'preset' => $preset->base(),
                    ] + $node;
                $cards[] = self::card($entry, $preset->key, self::render($renderer, $look, $context));
            }
        }

        return $cards;
    }

    /**
     * @return array{type: string, preset: string, icon: string, category: string, html: string}
     */
    private static function card(array $entry, string $preset, string $html): array
    {
        return [
            'type' => (string) $entry['type'],
            'preset' => $preset,
            'icon' => (string) $entry['icon'],
            'category' => (string) $entry['category'],
            'html' => $html,
        ];
    }

    private static function render(SectionRenderer $renderer, array $node, SectionContext $context): string
    {
        if ($node === []) {
            return '';
        }

        try {
            return $renderer->render(['sections' => [$node]], $context);
        } catch (\Throwable $e) {
            logs('sections')->warning('studio.palette_preview_failed', [
                'type' => $node['type'] ?? '',
                'error' => $e->getMessage(),
            ]);

            return '';
        }
    }
}
