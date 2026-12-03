<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Router;

use Flute\Core\Router\Middlewares\HtmxShellMiddleware;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\Response;

final class HtmxShellMiddlewareTest extends FluteTestCase
{
    public function test_boosted_nav_from_site_into_admin_is_a_full_redirect(): void
    {
        $response = $this->handle('/admin/notifications?x=1', 'http://site.test/profile');

        self::assertSame('/admin/notifications?x=1', $response->headers->get('HX-Redirect'));
    }

    public function test_boosted_nav_from_admin_to_site_is_a_full_redirect(): void
    {
        self::assertSame(
            '/servers',
            $this->handle('/servers', 'http://site.test/admin/servers')->headers->get('HX-Redirect'),
        );
    }

    public function test_same_shell_nav_passes_through(): void
    {
        self::assertNull($this->handle('/admin/users', 'http://site.test/admin')->headers->get('HX-Redirect'));
        self::assertNull($this->handle('/servers', 'http://site.test/')->headers->get('HX-Redirect'));
        self::assertNull($this->handle('/administrators', 'http://site.test/')->headers->get('HX-Redirect'));
    }

    public function test_non_boosted_requests_pass_through(): void
    {
        self::assertNull($this->handle('/admin/users', 'http://site.test/', boosted: false)->headers->get(
            'HX-Redirect',
        ));
    }

    private function handle(string $uri, string $from, bool $boosted = true): Response
    {
        $headers = ['HTTP_HX_REQUEST' => 'true', 'HTTP_HX_CURRENT_URL' => $from];
        if ($boosted) {
            $headers['HTTP_HX_BOOSTED'] = 'true';
        }

        return ( new HtmxShellMiddleware() )->handle(
            FluteRequest::create($uri, 'GET', [], [], [], $headers),
            static fn(): Response => new Response('next'),
        );
    }
}
