<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Onboarding;

final class CoreAnnouncements
{
    private const MEDIA = 'assets/img/admin/onboarding/';

    private const T = 'admin-onboarding.';

    public const WELCOME = 'core.welcome';

    public static function register(AnnouncementRegistry $registry): void
    {
        $registry->register(new Announcement(
            id: self::WELCOME,
            slides: [[
                'title' => self::T . 'welcome.title',
                'text' => self::T . 'welcome.text',
                'image' => self::MEDIA . 'welcome',
                'shader' => 'meshGradient',
                'features' => [
                    self::feature('sl.linear.pallete-2', 'studio'),
                    self::feature('sl.linear.server', 'servers'),
                    self::feature('sl.linear.card', 'shop'),
                    self::feature('flute.ai', 'ai'),
                ],
            ]],
            layout: Announcement::LAYOUT_SPLIT,
            primary: ['label' => self::T . 'welcome.start'],
            secondary: ['label' => self::T . 'welcome.guide', 'href' => Docs::url('start/first-steps')],
            order: 10,
        ));

        $registry->register(new Announcement(
            id: 'core.whats-new.2.0.0',
            slides: [
                self::slide('whats_new.studio', 'studio', 'warp'),
                self::slide('whats_new.ai', 'ai', 'neuroNoise', 'neutral'),
                self::slide('whats_new.marketplace', 'marketplace', 'grainGradient', 'caution'),
                self::slide('whats_new.structure', 'structure', 'swirl', 'positive'),
            ],
            since: '2.0.0',
            primary: ['label' => self::T . 'got_it'],
            order: 20,
        ));

        $registry->register(new Announcement(
            id: 'core.page.tables',
            slides: [self::scenes('page.tables', ['column-resize' => 'resize', 'row-expand' => 'expand'])],
            layout: Announcement::LAYOUT_SCENES,
            routes: ['/admin/journal', '/admin/audit', '/admin/logs', '/admin/diagnostics/errors'],
            primary: ['label' => self::T . 'got_it'],
            order: 50,
        ));
    }

    /** The assistant's page intro; a registering extension makes it appear only while a model answers. */
    public static function assistantPage(): Announcement
    {
        return new Announcement(
            id: 'core.page.ai',
            slides: [self::slide('page.ai', 'ai', 'smokeRing', 'neutral')],
            permission: 'admin.ai',
            routes: ['/admin/ai'],
            primary: ['label' => self::T . 'got_it'],
            order: 30,
        );
    }

    /** @return array{title: string, text: string, image: string, shader: string, tone: string} */
    private static function slide(string $key, string $image, string $shader, string $tone = 'accent'): array
    {
        return [
            'title' => self::T . $key . '.title',
            'text' => self::T . $key . '.text',
            'image' => self::MEDIA . $image,
            'shader' => $shader,
            'tone' => $tone,
        ];
    }

    /**
     * @param array<string, string> $scenes scene view => its copy key under the slide
     * @return array{title: string, text: string, scenes: list<array{view: string, title: string, text: string}>}
     */
    private static function scenes(string $key, array $scenes): array
    {
        $list = [];
        foreach ($scenes as $view => $copy) {
            $list[] = [
                'view' => 'admin-ui::shell.scenes.' . $view,
                'title' => self::T . $key . '.' . $copy . '.title',
                'text' => self::T . $key . '.' . $copy . '.text',
            ];
        }

        return ['title' => self::T . $key . '.title', 'text' => self::T . $key . '.text', 'scenes' => $list];
    }

    /** @return array{icon: string, title: string, text: string} */
    private static function feature(string $icon, string $key): array
    {
        return [
            'icon' => $icon,
            'title' => self::T . 'welcome.features.' . $key . '.title',
            'text' => self::T . 'welcome.features.' . $key . '.text',
        ];
    }
}
