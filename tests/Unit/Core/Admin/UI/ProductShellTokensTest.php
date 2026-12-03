<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin\UI;

use Flute\Admin\UI\Shell\ProductShell;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Guards the G-shell scaffold contract: the design-tokens
 * stylesheet exists and defines the documented token groups, the Product Shell
 * helper is INERT by default, and the shell blade partial emits nothing unless
 * the flag is on (string-level inertness check — no app bootstrap required).
 */
final class ProductShellTokensTest extends FluteTestCase
{
    private const TOKENS_CSS = 'app/Core/Modules/Admin/UI/Resources/css/admin-ui-tokens.css';

    private const SHELL_BLADE = 'app/Core/Modules/Admin/UI/Resources/views/shell/product-shell.blade.php';

    private function tokensCss(): string
    {
        $path = self::projectPath(self::TOKENS_CSS);
        self::assertFileExists($path, 'admin-ui-tokens.css must exist');

        return (string) file_get_contents($path);
    }

    public function testTokensStylesheetExistsAndIsNonEmpty(): void
    {
        $css = $this->tokensCss();

        self::assertNotSame('', trim($css), 'tokens stylesheet must be non-empty');
    }

    /**
     * @return array<string, array{0: string}>
     */
    public static function tokenGroupProvider(): array
    {
        return [
            'color' => ['--ui-color-'],
            'space' => ['--ui-space-'],
            'radius' => ['--ui-radius-'],
            'font' => ['--ui-font-'],
            'shadow' => ['--ui-shadow-'],
            'zindex' => ['--ui-z-'],
            'motion' => ['--ui-motion-'],
        ];
    }

    #[DataProvider('tokenGroupProvider')]
    public function testTokensDefineDocumentedGroups(string $prefix): void
    {
        self::assertStringContainsString(
            $prefix,
            $this->tokensCss(),
            "tokens stylesheet must define the {$prefix}* group",
        );
    }

    public function testTokensDefineColorScales(): void
    {
        $css = $this->tokensCss();

        // Accent is the only accent role name (--ui-color-accent / --fui-accent); there is no 'primary' scale.
        foreach (['neutral', 'accent', 'success', 'warning', 'danger'] as $scale) {
            self::assertStringContainsString(
                "--ui-color-{$scale}-",
                $css,
                "tokens must define the {$scale} color scale",
            );
        }
    }

    public function testTokensProvideLightAndDarkThemes(): void
    {
        $css = $this->tokensCss();

        self::assertStringContainsString('[data-theme="dark"]', $css);
        self::assertStringContainsString('prefers-color-scheme: dark', $css);
        self::assertStringContainsString('prefers-reduced-motion', $css);
    }

    public function testTokenGroupsHelperMatchesStylesheet(): void
    {
        $css = $this->tokensCss();

        foreach (ProductShell::tokenGroups() as $group => $prefix) {
            self::assertStringContainsString(
                $prefix,
                $css,
                "tokenGroups() '{$group}' prefix '{$prefix}' must appear in the stylesheet",
            );
        }
    }

    public function testTokensStylesheetPathResolvesToTheFile(): void
    {
        self::assertFileExists(ProductShell::tokensStylesheetPath());
        self::assertSame(realpath(self::projectPath(self::TOKENS_CSS)), realpath(ProductShell::tokensStylesheetPath()));
    }

    public function testProductShellAlwaysEnabled(): void
    {
        // The shell is the one chrome of the core admin panel — no flag, no
        // config dependency, callable from a bare unit runtime.
        self::assertTrue(ProductShell::enabled());
    }

    public function testNavigationExposesGroupedIa(): void
    {
        $groupKeys = array_column(ProductShell::navigation(), 'key');

        foreach (['home', 'community', 'monetization', 'content', 'settings'] as $expected) {
            self::assertContains($expected, $groupKeys, "nav must include the '{$expected}' group");
        }

        foreach (ProductShell::navigation() as $group) {
            self::assertArrayHasKey('items', $group);
            if ($group['key'] === 'activities') {
                // An area only modules fill; the shell hides it while empty.
                continue;
            }
            self::assertNotEmpty($group['items'], "group '{$group['key']}' must have at least one item");
        }
    }

    public function testNavigationItemsAreWiredToRealAdminRoutes(): void
    {
        $items = ProductShell::navigationItems();
        self::assertNotEmpty($items);

        foreach ($items as $item) {
            self::assertArrayHasKey('href', $item);
            self::assertArrayHasKey('permission', $item);
            self::assertArrayHasKey('advanced', $item);
            self::assertArrayHasKey('count', $item);
            self::assertArrayHasKey('hot', $item);

            self::assertTrue(
                str_starts_with($item['href'], !empty($item['external']) ? '/' : '/admin'),
                "nav href '{$item['href']}' must be a real url",
            );
            self::assertNotSame('#', $item['href'], 'nav links must not be placeholders');
            self::assertNotSame('', $item['permission'], 'nav items must carry a permission cap');
            self::assertNull($item['count'], 'counts default to null (resolved lazily)');
            self::assertFalse($item['hot']);
        }

        $advanced = array_filter($items, static fn(array $i): bool => $i['advanced']);
        self::assertNotEmpty($advanced, 'at least one advanced-only item must exist');
    }

    public function testNavigationHasNoDuplicateHrefsOrKeys(): void
    {
        $items = ProductShell::navigationItems();
        $hrefs = [];
        $keys = [];

        foreach ($items as $item) {
            self::assertNotContains($item['key'], $keys, "duplicate nav key: {$item['key']}");
            $keys[] = $item['key'];

            self::assertNotContains($item['href'], $hrefs, "duplicate nav href: {$item['href']}");
            $hrefs[] = $item['href'];
        }

        // Retired / deep-link-only destinations must not reappear as top-level items.
        self::assertNotContains('analytics', $keys);
        self::assertNotContains('audit', $keys);
        self::assertNotContains('/admin/dashboard', $hrefs);
    }

    public function testNavigationForFiltersByPermission(): void
    {
        $groups = ProductShell::navigationFor(static fn(string $cap): bool => $cap !== 'admin.users.view');

        $keys = [];
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                $keys[] = $item['key'];
            }
        }

        self::assertNotContains('players', $keys, 'denied cap must drop the item');
        self::assertContains('servers', $keys, 'granted cap items remain');

        // Denying everything must drop every group entirely.
        $none = ProductShell::navigationFor(static fn(string $cap): bool => false);
        self::assertSame([], $none, 'no granted caps must leave an empty nav');
    }

    public function testErrorsItemFallsBackToLogFilesWithoutBoss(): void
    {
        $hrefs = static function (callable $can): array {
            $out = [];
            foreach (ProductShell::navigationFor($can) as $group) {
                foreach ($group['items'] as $item) {
                    $out[$item['key']] = $item['href'];
                }
            }

            return $out;
        };

        self::assertSame('/admin/diagnostics/errors', $hrefs(static fn(string $cap): bool => true)['diagnostics']);
        self::assertSame(
            '/admin/logs',
            $hrefs(static fn(string $cap): bool => $cap === 'admin.system')['diagnostics'] ?? null,
            'admin.system without admin.boss still reaches log files',
        );
    }

    public function testWithCountsOverlaysBadges(): void
    {
        $groups = ProductShell::navigationFor(static fn(string $cap): bool => true);
        $groups = ProductShell::withCounts($groups, [
            'players' => ['count' => 42, 'hot' => true],
            'servers' => ['count' => 3],
        ]);

        $seen = [];
        foreach ($groups as $group) {
            foreach ($group['items'] as $item) {
                $seen[$item['key']] = $item;
            }
        }

        self::assertSame(42, $seen['players']['count']);
        self::assertTrue($seen['players']['hot']);
        self::assertSame(3, $seen['servers']['count']);
        self::assertFalse($seen['servers']['hot'], 'hot defaults to false when omitted');
        self::assertNull($seen['pages']['count'], 'unbadged items keep their null count');
    }

    public function testShellBladeCarriesTheChromeMarkers(): void
    {
        $path = self::projectPath(self::SHELL_BLADE);
        self::assertFileExists($path, 'product-shell.blade.php must exist');

        $blade = (string) file_get_contents($path);

        foreach (['flute-shell', 'data-flute-ui', 'tokensStylesheetPath'] as $marker) {
            self::assertStringContainsString($marker, $blade, "shell marker '{$marker}' must be present");
        }
    }

    public function testHistoryRestoreSwapsIntoThePageNotTheBody(): void
    {
        $blade = (string) file_get_contents(self::projectPath(self::SHELL_BLADE));

        // Back/Forward refetches the URL and swaps the fragment into [hx-history-elt]; without it htmx swaps <body>.
        self::assertMatchesRegularExpression(
            '/<div[^>]*\bhx-history-elt\b[^>]*>\s*@if \(!empty\(\$shellRawContent\)\).*id="screen-container".*@endif\s*<\/div>/s',
            $blade,
        );
    }
}
