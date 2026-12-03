<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Http;

use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Core\Modules\Studio\Content\BlockCatalog;
use Flute\Core\Modules\Studio\Content\EditTarget;
use Flute\Core\Modules\Studio\Site\SitePublisher;
use Flute\Core\Modules\Studio\Starters\StarterCatalog;

/**
 * Views of the studio surfaces: shell (`?studio=1`), canvas iframe (`?studio=canvas`), draft preview pill and launcher.
 */
final class StudioChrome
{
    public const SHELL_VIEW = 'studio::editor.shell';

    public const LAUNCHER_VIEW = 'studio::site.launcher';

    public const PREVIEW_VIEW = 'studio::site.preview';

    public const CANVAS_VIEW = 'studio::editor.canvas';

    public const DEVICES = [1280, 834, 390];

    public static function shell(array $state, string $canvas): string
    {
        return (string) view(self::SHELL_VIEW, [
            'boot' => StudioBoot::data($state),
            'canvas' => $canvas,
        ]);
    }

    public static function launcher(): string
    {
        return (string) view(self::LAUNCHER_VIEW, ['shell' => StudioInjector::shellUrl()]);
    }

    /** The draft preview's pill: what this page shows (a draft, or what is live), back into Studio, out of the preview. */
    public static function preview(): string
    {
        return view(self::PREVIEW_VIEW, [
            'shell' => StudioInjector::shellUrl(),
            'exit' => StudioInjector::exitPreviewUrl(),
            'draft' => app(SitePublisher::class)->differsOn(EditTarget::current()?->page()->id),
        ])->render();
    }

    /**
     * The canvas gets the type icons (selection label), whether AI is on (screenshot capture) and the ways into an
     * empty page; the rest comes over the bridge.
     */
    public static function canvas(): string
    {
        $icons = array_map(static fn(array $meta): array => [
            'icon' => (string) ( $meta['icon'] ?? '' ),
        ], app(BlockCatalog::class)->types());

        $assistant = StudioBoot::assistant();
        $ai = $assistant !== null && $assistant->boot() !== null;
        // The other ways into an empty page, beside its «Add block»: each only when it can be taken.
        $start = [];
        if (app(StarterCatalog::class)->all() !== []) {
            $start[] = ['act' => 'starter', 'label' => __('studio.welcome.empty_starter'), 'icon' => 'new-page'];
        }
        if ($ai) {
            $start[] = ['act' => 'ai', 'label' => __('studio.welcome.empty_ai'), 'icon' => 'assistant'];
        }

        return (string) view(self::CANVAS_VIEW, [
            'boot' => ['types' => $icons],
            'ai' => $ai ? $assistant->canvasAssets() : null,
            'start' => $start,
        ]);
    }

    /**
     * Custom CSS is executable code on the visitor's page: the fields exist only when the right does.
     * Without the right there is no payload, so the views have nothing to render.
     *
     * @return array<string, mixed>
     */
    public static function cssTools(bool $allowed, string $site): array
    {
        return (
            $allowed
                ? [
                    'site' => $site,
                    'limits' => [
                        'site' => CustomCssSanitizer::MAX_SITE,
                        'page' => CustomCssSanitizer::MAX_PAGE,
                        'block' => CustomCssSanitizer::MAX_BLOCK,
                    ],
                ]
                : []
        );
    }
}
