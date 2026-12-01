<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Core\Modules\Installer\Middlewares\IsInstalledMiddleware;
use Flute\Core\Modules\Installer\Services\InstallerConfig;
use Flute\Core\Services\ConfigurationService;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;

final class IsInstalledMiddlewareTest extends FluteTestCase
{
    public function test_installed_requests_continue_to_next_middleware(): void
    {
        $middleware = new IsInstalledMiddleware($this->installerConfig(true), $this->tempDir());
        $request = FluteRequest::create('/admin', 'GET');

        $response = $middleware->handle($request, static fn() => new Response('ok'));

        self::assertSame('ok', $response->getContent());
    }

    public function test_uninstalled_requests_redirect_to_installer(): void
    {
        $middleware = new IsInstalledMiddleware($this->installerConfig(false), $this->tempDir());
        $request = FluteRequest::create('/admin', 'GET');

        $response = $middleware->handle($request, static fn() => new Response('should-not-run'));

        self::assertInstanceOf(RedirectResponse::class, $response);
        self::assertSame(302, $response->getStatusCode());
        self::assertSame('/install', $response->headers->get('Location'));
    }

    public function test_existing_install_lock_allows_request_when_config_is_false(): void
    {
        $storage = $this->tempDir();
        file_put_contents($storage . '/.installed', '1');

        $middleware = new IsInstalledMiddleware($this->installerConfig(false), $storage);
        $request = FluteRequest::create('/admin', 'GET');

        $response = $middleware->handle($request, static fn() => new Response('locked'));

        self::assertSame('locked', $response->getContent());
    }

    public function test_existing_database_install_blocks_reentry_when_markers_are_missing(): void
    {
        $middleware = new IsInstalledMiddleware(
            $this->installerConfig(false),
            $this->tempDir(),
            static fn(): bool => true,
        );
        $request = FluteRequest::create('/admin', 'GET');

        $response = $middleware->handle($request, static fn() => new Response('should-not-run'));

        self::assertSame(403, $response->getStatusCode());
        self::assertStringContainsString('Existing installation detected', (string) $response->getContent());
    }

    private function installerConfig(bool $installed): InstallerConfig
    {
        $config = $this->createMock(ConfigurationService::class);
        $config->method('get')->with('installer.finished', false)->willReturn($installed);

        return new InstallerConfig($config);
    }

    private function tempDir(): string
    {
        $dir = str_replace(
            '\\',
            '/',
            sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-installer-middleware-' . bin2hex(random_bytes(6)),
        );
        mkdir($dir, 0o777, true);

        return $dir;
    }
}
