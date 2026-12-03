<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Auth;

use Flute\Core\Auth\Controllers\ReauthController;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

/**
 * Hardens the next= allow-list of /admin/reauth against open-redirect and path-traversal abuse.
 */
final class ReauthControllerSafetyTest extends FluteTestCase
{
    private ReauthController $controller;

    protected function setUp(): void
    {
        parent::setUp();
        $this->controller = ( new \ReflectionClass(ReauthController::class) )->newInstanceWithoutConstructor();
    }

    /** @return array<string, array{0: mixed}> */
    public static function rejectedNextProvider(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'integer (non-string)' => [42],
            'array' => [['/admin']],
            'protocol-relative double slash' => ['//evil.com'],
            'protocol-relative with path' => ['//evil.com/admin/builder'],
            'absolute https' => ['https://evil.com/admin'],
            'absolute http' => ['http://evil.com'],
            'absolute javascript scheme' => ['javascript:alert(1)'],
            'absolute data scheme' => ['data:text/html,evil'],
            'backslash injection' => ['/admin\\evil.com'],
            'non-admin root' => ['/'],
            'non-admin path' => ['/profile'],
            'parent traversal absolute' => ['/admin/../etc/passwd'],
            'parent traversal encoded' => ['/admin/%2e%2e/etc/passwd'],
            'parent traversal double-encoded' => ['/admin/%252e%252e/etc/passwd'],
            'mixed-encoded traversal' => ['/admin/%2E%2e/etc/passwd'],
            'overlong encoded dot' => ['/admin/%2e/builder'],
            'current-dir segment' => ['/admin/./builder'],
            'relative traversal' => ['../etc/passwd'],
            // Boundary: `/admin` is allowed but `/admin*` (no trailing slash
            // followed by anything except `/`) is a DIFFERENT URL space.
            'administrator namespace' => ['/administrator'],
            'admin-prefix extras' => ['/admin-extras/profile'],
            'admin-x prefix' => ['/admin-x'],
            'admin-at injection' => ['/admin@evil'],
            'admin dot-dot dir' => ['/admin../foo'],
            'admin backslash injection' => ['/admin\\evil'],
        ];
    }

    #[DataProvider('rejectedNextProvider')]
    public function test_unsafe_next_falls_back_to_admin_root(mixed $next): void
    {
        self::assertSame('/admin', $this->controller->sanitizeNext($next));
    }

    /** @return array<string, array{0: string, 1: string}> */
    public static function acceptedNextProvider(): array
    {
        return [
            'plain admin root' => ['/admin', '/admin'],
            'admin subpath' => ['/admin/builder', '/admin/builder'],
            'admin with query' => [
                '/admin/builder?subject=page&id=1',
                '/admin/builder?subject=page&id=1',
            ],
            'admin trailing slash' => ['/admin/', '/admin/'],
            'admin nested' => ['/admin/users/42/edit', '/admin/users/42/edit'],
        ];
    }

    #[DataProvider('acceptedNextProvider')]
    public function test_safe_next_is_kept_as_is(string $next, string $expected): void
    {
        self::assertSame($expected, $this->controller->sanitizeNext($next));
    }

    /**
     * Pins the hostile inputs verbatim; a regression shows the exact input in the test name.
     */
    public function test_plan_explicit_attack_vectors_are_rejected(): void
    {
        self::assertSame('/admin', $this->controller->sanitizeNext('//evil.com'));
        self::assertSame('/admin', $this->controller->sanitizeNext('https://evil'));
        self::assertSame('/admin', $this->controller->sanitizeNext('../etc/passwd'));
        self::assertSame(
            '/admin/builder?subject=page&id=1',
            $this->controller->sanitizeNext('/admin/builder?subject=page&id=1'),
        );
    }

    /** @return array<string, array{0: mixed}> */
    public static function rejectedSiteNextProvider(): array
    {
        return [
            'null' => [null],
            'empty string' => [''],
            'array' => [['/profile']],
            'protocol-relative' => ['//evil.com'],
            'protocol-relative encoded' => ['/%2F%2Fevil.com'],
            'protocol-relative double-encoded' => ['/%252F%252Fevil.com'],
            'tab-smuggled protocol-relative' => ["/\t/evil.com"],
            'newline-smuggled protocol-relative' => ["/\n/evil.com"],
            'encoded tab' => ['/%09/evil.com'],
            'absolute https' => ['https://evil.com/profile'],
            'javascript scheme' => ['javascript:alert(1)'],
            'backslash' => ['/\\evil.com'],
            'encoded backslash' => ['/%5Cevil.com'],
            'relative path' => ['profile/settings'],
            'traversal' => ['/profile/../admin'],
            'encoded traversal' => ['/profile/%2e%2e/admin'],
            'query only' => ['?next=/x'],
        ];
    }

    #[DataProvider('rejectedSiteNextProvider')]
    public function test_site_next_falls_back_to_home_for_anything_but_a_site_path(mixed $raw): void
    {
        self::assertSame('/', $this->controller->sanitizeSiteNext($raw));
    }

    public function test_site_next_keeps_an_internal_path_and_its_query(): void
    {
        self::assertSame('/profile/settings', $this->controller->sanitizeSiteNext('/profile/settings'));
        self::assertSame('/shop?item=5&tab=vip', $this->controller->sanitizeSiteNext('/shop?item=5&tab=vip#buy'));
        self::assertSame('/', $this->controller->sanitizeSiteNext('/'));
        self::assertSame('/admin/users', $this->controller->sanitizeSiteNext('/admin/users'));
    }

    public function test_site_door_is_guarded_like_the_admin_one(): void
    {
        $guards = static function (string $method): array {
            $route = ( new \ReflectionMethod(ReauthController::class, $method) )->getAttributes()[0]->newInstance();

            return [$route->getUri(), (array) $route->getMiddleware()];
        };

        self::assertSame(['/admin/reauth', ['auth', 'csrf']], $guards('submit'));
        self::assertSame(['/reauth', ['auth', 'csrf']], $guards('submitOnSite'));
        self::assertSame(['/reauth', ['auth']], $guards('showOnSite'));
    }
}
