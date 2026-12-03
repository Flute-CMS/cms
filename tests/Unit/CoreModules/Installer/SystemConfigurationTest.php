<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Installer;

use Flute\Tests\Support\FluteTestCase;
use Flute\Tests\Unit\CoreModules\Installer\Fixtures\TestableSystemConfiguration;

final class SystemConfigurationTest extends FluteTestCase
{
    private array $serverBackup;

    protected function setUp(): void
    {
        $this->serverBackup = $_SERVER;
    }

    protected function tearDown(): void
    {
        $_SERVER = $this->serverBackup;
    }

    public function test_detect_site_url_uses_first_forwarded_values_and_strips_invalid_host_data(): void
    {
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = 'https, http';
        $_SERVER['HTTP_X_FORWARDED_HOST'] = "example.test:8443, evil.test\r\nX-Injected: yes";

        self::assertSame('https://example.test:8443', ( new TestableSystemConfiguration() )->detectSiteUrlForTest());
    }

    public function test_detect_site_url_falls_back_to_localhost_for_invalid_host_header(): void
    {
        $_SERVER['HTTP_HOST'] = "bad host/path\r\n";
        unset($_SERVER['HTTP_X_FORWARDED_HOST'], $_SERVER['HTTP_X_FORWARDED_PROTO']);

        self::assertSame('http://localhost', ( new TestableSystemConfiguration() )->detectSiteUrlForTest());
    }

    public function test_detect_site_url_keeps_the_host_header_when_the_forwarded_host_is_empty(): void
    {
        $_SERVER['HTTP_HOST'] = 'example.test:18480';
        $_SERVER['HTTP_X_FORWARDED_HOST'] = '';
        $_SERVER['HTTP_X_FORWARDED_PROTO'] = '';

        self::assertSame('http://example.test:18480', ( new TestableSystemConfiguration() )->detectSiteUrlForTest());
    }
}
