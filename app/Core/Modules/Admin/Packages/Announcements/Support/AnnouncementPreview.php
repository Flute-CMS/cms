<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Announcements\Support;

use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Announcement;
use Flute\Core\Modules\Announcements\Services\AnnouncementSnapshot;
use Flute\Core\Modules\Announcements\Services\AnnouncementView;
use Flute\Core\Theme\ThemeCssValueSanitizer;
use Flute\Core\Theme\ThemeManager;

/**
 * The side card: the real bar markup in the site's light and dark palette; preview.js redraws it on input.
 */
final class AnnouncementPreview
{
    /** Palette the preview frames need; the active theme's colors.json wins over these. */
    private const DEFAULTS = [
        'light' => [
            '--background' => '#fafafb',
            '--foreground' => '#1f2124',
            '--muted' => '#62656b',
            '--accent' => '#fb691e',
            '--accent-foreground' => '#17181a',
            '--success' => '#15843d',
            '--success-foreground' => '#ffffff',
            '--warning' => '#ef720d',
            '--warning-foreground' => '#17181a',
        ],
        'dark' => [
            '--background' => '#0e0f10',
            '--foreground' => '#f2f3f4',
            '--muted' => '#a5a8ad',
            '--accent' => '#fb691e',
            '--accent-foreground' => '#17181a',
            '--success' => '#3cbb72',
            '--success-foreground' => '#17181a',
            '--warning' => '#f68f3c',
            '--warning-foreground' => '#17181a',
        ],
    ];

    public static function component(Announcement $a): Component
    {
        $view = AnnouncementView::present(AnnouncementSnapshot::of($a), null, __('admin-announcements.preview.sample'));

        return Component::make('card', 'announcement-preview')
            ->props(['title' => 'admin-announcements.cards.preview'])
            ->children([
                Component::make('raw', 'announcement-preview-body')->props([
                    'html' => view('admin-announcements::preview', [
                        'a' => $view,
                        'palette' => self::palette(),
                        'units' => AnnouncementView::units(),
                        'offset' => (int) date('Z'),
                    ])->render(),
                ]),
            ]);
    }

    /** @return array<string, array<string, string>> */
    private static function palette(): array
    {
        $out = [];
        /** @var ThemeManager $themes */
        $themes = app(ThemeManager::class);

        foreach (self::DEFAULTS as $scheme => $defaults) {
            $colors = $themes->getColors($scheme);
            foreach ($defaults as $var => $fallback) {
                $value = ThemeCssValueSanitizer::sanitizeCustomProperty($var, $colors[$var] ?? $fallback);
                $out[$scheme][$var] = $value ?? $fallback;
            }
        }

        return $out;
    }
}
