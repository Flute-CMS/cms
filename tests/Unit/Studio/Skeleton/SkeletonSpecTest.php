<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Skeleton;

use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Skeleton\SkeletonSpec;
use Flute\Core\Theme\ThemeManager;
use Flute\Tests\Support\FluteTestCase;

final class SkeletonSpecTest extends FluteTestCase
{
    private const TEMPLATE = '<div class="ly">{{&header}}{{&main}}{{&footer}}</div>';

    public function test_parses_standard_shape(): void
    {
        $spec = SkeletonSpec::parse('standard', self::manifest(), static fn(string $file): ?string => $file
            === 'skeleton.html'
                ? self::TEMPLATE
                : null);

        self::assertNotNull($spec);
        self::assertSame('standard', $spec->theme);
        self::assertSame(['sidebar', 'header', 'main', 'footer'], array_keys($spec->parts));
        self::assertSame(
            [
                'view' => 'flute::components.sidebar-nav',
                'zones' => ['shell.sidebar'],
                'keep' => true,
                'about' => 'side navigation aside (#sidebar-nav); also the phone drawer',
            ],
            $spec->parts['sidebar'],
        );
        self::assertFalse($spec->parts['main']['keep']);
        self::assertSame(['shell.footer', 'footer.blocks'], $spec->parts['footer']['zones']);
        self::assertSame(
            ['sidebar-nav', 'sidebar-overlay', 'mobile-sidebar-toggle', 'sidebar-mobile-close', 'sidebar-toggle'],
            $spec->ids,
        );
        self::assertSame(['data-sidebar'], $spec->hooks);
        self::assertSame([['main'], ['sidebar', '#sidebar-nav']], $spec->requires);
        self::assertSame(self::TEMPLATE, $spec->template);

        $placeable = $spec->placeable();
        self::assertContains('main', $placeable);
        self::assertContains('zone:shell.header', $placeable);
        self::assertContains('zone:shell.header:center', $placeable);
        self::assertContains('zone:footer.blocks:controls', $placeable);
        self::assertSame(['id', 'data-sidebar'], $spec->attributes());
    }

    public function test_bad_entries_are_dropped_not_fatal(): void
    {
        $manifest = self::manifest();
        $manifest['skeleton']['parts']['evil'] = ['view' => '../x', 'about' => 'x'];
        $manifest['skeleton']['parts']['zone'] = ['view' => 'flute::x'];
        $manifest['skeleton']['parts']['Bad'] = ['view' => 'flute::x'];
        $manifest['skeleton']['hooks'][] = 'onclick';
        $manifest['skeleton']['ids'][] = 'Main';
        $manifest['skeleton']['requires'][] = ['#unknown', 'footer'];
        $manifest['skeleton']['requires'][] = ['#unknown', 'nope'];

        $spec = SkeletonSpec::parse('standard', $manifest, static fn(): string => self::TEMPLATE);

        self::assertNotNull($spec);
        self::assertSame(['sidebar', 'header', 'main', 'footer'], array_keys($spec->parts));
        self::assertSame(['data-sidebar'], $spec->hooks);
        self::assertNotContains('Main', $spec->ids);
        self::assertSame([['main'], ['sidebar', '#sidebar-nav'], ['footer']], $spec->requires);
    }

    public function test_bad_template_path_means_no_skeleton(): void
    {
        $manifest = self::manifest();
        $manifest['skeleton']['template'] = '../other/skeleton.html';

        self::assertNull(SkeletonSpec::parse('standard', $manifest, static fn(): string => self::TEMPLATE));
    }

    public function test_no_main_part_means_no_skeleton(): void
    {
        $manifest = self::manifest();
        unset($manifest['skeleton']['parts']['main']);

        self::assertNull(SkeletonSpec::parse('standard', $manifest, static fn(): string => self::TEMPLATE));
    }

    public function test_unreadable_template_means_no_skeleton(): void
    {
        self::assertNull(SkeletonSpec::parse('standard', self::manifest(), static fn(): ?string => null));
        self::assertNull(SkeletonSpec::parse('standard', self::manifest(), static fn(): string => str_repeat(
            'a',
            SkeletonSpec::TEMPLATE_MAX + 1,
        )));
    }

    public function test_zone_list_limited_to_declared_zones(): void
    {
        $manifest = self::manifest();
        $manifest['skeleton']['parts']['header']['zones'] = ['shell.header', 'shell.ghost', 7];
        unset($manifest['zones']['footer.blocks']);

        $spec = SkeletonSpec::parse('standard', $manifest, static fn(): string => self::TEMPLATE);

        self::assertNotNull($spec);
        self::assertSame(['shell.header'], $spec->parts['header']['zones']);
        self::assertSame(['shell.footer'], $spec->parts['footer']['zones']);
        self::assertSame(['shell.header', 'shell.sidebar', 'shell.footer'], $spec->zones);
        self::assertNotContains('zone:footer.blocks', $spec->placeable());
    }

    public function test_child_theme_inherits_and_overrides(): void
    {
        if (!defined('BASE_PATH')) {
            define('BASE_PATH', dirname(__DIR__, 4));
        }

        require_once dirname(__DIR__, 4) . '/app/Helpers/Utils.php';

        $base = 'zz-skeleton-base-' . bin2hex(random_bytes(3));
        $dir = path('app/Themes/' . $base);
        mkdir($dir, 0o777, true);
        file_put_contents($dir . '/skeleton.html', self::TEMPLATE);

        try {
            $parent = self::manifest();
            $redeclared = self::manifest();
            unset($redeclared['skeleton']['parts']['sidebar']);
            $redeclared['skeleton']['requires'] = [['main']];
            $redeclared['skeleton']['template'] = 'missing.html';
            $manifests = [
                $base => $parent,
                'child' => ['extends' => $base],
                'override' => ['extends' => $base, 'skeleton' => $redeclared['skeleton']],
            ];
            $themes = self::createStub(ThemeManager::class);
            $themes
                ->method('getThemeData')
                ->willReturnCallback(static fn(string $name): ?array => $manifests[$name] ?? null);
            $current = 'child';
            $themes
                ->method('getCurrentTheme')
                ->willReturnCallback(static function () use (&$current): string {
                    return $current;
                });

            $spec = ( new FrameSchema($themes) )->skeleton();
            self::assertNotNull($spec);
            self::assertSame('child', $spec->theme);
            self::assertSame(self::TEMPLATE, $spec->template);
            self::assertArrayHasKey('sidebar', $spec->parts);

            // The child's own declaration wins whole: its template is read from the child's dir, which has none.
            $current = 'override';
            self::assertNull(( new FrameSchema($themes) )->skeleton());

            $themes2 = self::createStub(ThemeManager::class);
            $themes2
                ->method('getThemeData')
                ->willReturnCallback(
                    static fn(string $name): ?array => (
                        ['other' => ['extends' => $base, 'skeleton' => ['parts' => []]]][$name] ?? $manifests[$name]
                        ?? null
                    ),
                );
            $themes2->method('getCurrentTheme')->willReturn('other');
            self::assertNull(( new FrameSchema($themes2) )->skeleton());

            $plain = self::createStub(ThemeManager::class);
            $plain->method('getThemeData')->willReturn(['zones' => []]);
            $plain->method('getCurrentTheme')->willReturn('plain');
            self::assertNull(( new FrameSchema($plain) )->skeleton());
        } finally {
            @unlink($dir . '/skeleton.html');
            @rmdir($dir);
        }
    }

    /** @return array<string, mixed> */
    private static function manifest(): array
    {
        return [
            'zones' => [
                'footer.blocks' => ['en' => 'Footer blocks'],
                'shell.header' => ['en' => 'Header'],
                'shell.sidebar' => ['en' => 'Sidebar'],
                'shell.footer' => ['en' => 'Footer'],
            ],
            'skeleton' => [
                'template' => 'skeleton.html',
                'parts' => [
                    'sidebar' => [
                        'view' => 'flute::components.sidebar-nav',
                        'zones' => ['shell.sidebar'],
                        'keep' => true,
                        'about' => ['en' => 'side navigation aside (#sidebar-nav); also the phone drawer'],
                    ],
                    'header' => ['view' => 'flute::layouts.header', 'zones' => ['shell.header'], 'about' => 'top bar'],
                    'main' => [
                        'view' => 'flute::layouts.main',
                        'about' => 'content column (#main) — swapped by navigation',
                    ],
                    'footer' => [
                        'view' => 'flute::layouts.footer',
                        'zones' => ['shell.footer', 'footer.blocks'],
                        'about' => 'site footer',
                    ],
                ],
                'ids' => [
                    'sidebar-nav',
                    'sidebar-overlay',
                    'mobile-sidebar-toggle',
                    'sidebar-mobile-close',
                    'sidebar-toggle',
                ],
                'hooks' => ['data-sidebar'],
                'requires' => [['main'], ['sidebar', '#sidebar-nav']],
            ],
        ];
    }
}
