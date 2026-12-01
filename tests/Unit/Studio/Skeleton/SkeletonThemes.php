<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Skeleton;

use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Skeleton\SkeletonSpec;
use Flute\Core\Theme\ThemeManager;
use PHPUnit\Framework\MockObject\Stub;

/**
 * Throw-away themes: `base` declares the contract, `child` extends it, a third has none.
 * theme without a contract; FrameSchema reads the default template from disk, so `base` gets a real dir.
 */
final class SkeletonThemes
{
    public const TEMPLATE = '<div class="ly">{{&header}}{{&main}}{{&footer}}</div>';

    public string $current;

    public readonly string $base;

    public readonly string $child;

    public readonly string $plain;

    public readonly FrameSchema $frame;

    /** @param list<string> $ids extra ids the base theme allows */
    public function __construct(ThemeManager&Stub $themes, array $ids = [], bool $checks = true)
    {
        if (!defined('BASE_PATH')) {
            define('BASE_PATH', dirname(__DIR__, 4));
        }

        require_once dirname(__DIR__, 4) . '/app/Helpers/Utils.php';

        $suffix = bin2hex(random_bytes(3));
        $this->base = 'zz-skel-base-' . $suffix;
        $this->child = 'zz-skel-child-' . $suffix;
        $this->plain = 'zz-skel-plain-' . $suffix;
        $this->current = $this->base;
        mkdir(path('app/Themes/' . $this->base), 0o777, true);
        file_put_contents(path('app/Themes/' . $this->base . '/skeleton.html'), self::TEMPLATE);

        $base = self::manifest();
        $base['skeleton']['ids'] = [...$base['skeleton']['ids'], ...$ids];

        if (!$checks) {
            unset($base['skeleton']['checks']);
        }

        $manifests = [
            $this->base => $base,
            $this->child => ['extends' => $this->base],
            $this->plain => ['zones' => []],
        ];
        $themes
            ->method('getThemeData')
            ->willReturnCallback(static fn(string $name): ?array => $manifests[$name] ?? null);
        $themes->method('getCurrentTheme')->willReturnCallback(fn(): string => $this->current);
        $this->frame = new FrameSchema($themes);
    }

    public function cleanup(): void
    {
        @unlink(path('app/Themes/' . $this->base . '/skeleton.html'));
        @rmdir(path('app/Themes/' . $this->base));
    }

    public static function spec(): SkeletonSpec
    {
        return (
            SkeletonSpec::parse(
                'standard',
                self::manifest(),
                static fn(): string => self::TEMPLATE,
            ) ?? throw new \LogicException('fixture contract does not parse')
        );
    }

    /** @return array<string, mixed> */
    public static function manifest(): array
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
                    ],
                    'header' => ['view' => 'flute::layouts.header', 'zones' => ['shell.header']],
                    'main' => ['view' => 'flute::layouts.main'],
                    'footer' => ['view' => 'flute::layouts.footer', 'zones' => ['shell.footer', 'footer.blocks']],
                ],
                'ids' => ['sidebar-nav', 'sidebar-overlay'],
                'hooks' => ['data-sidebar'],
                'requires' => [['main'], ['sidebar', '#sidebar-nav']],
                'checks' => [
                    'no_navigation' => ['any' => ['header', 'sidebar', 'zone:shell.header', 'zone:shell.sidebar']],
                    'no_phone_menu' => [
                        'when' => ['mobile.nav' => 'drawer'],
                        'any' => ['header', 'sidebar', '#mobile-sidebar-toggle'],
                    ],
                    'side_styles_on' => ['when' => ['header.layout' => 'side'], 'any' => ['sidebar']],
                    'made_up' => ['any' => ['header']],
                    'no_footer' => ['any' => ['nope']],
                ],
            ],
        ];
    }
}
