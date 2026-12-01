<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\ApiIntegrations\Support\OAuthClientOptions;
use Flute\Tests\Support\FluteTestCase;

final class OAuthClientRedirectsTest extends FluteTestCase
{
    public function test_only_https_loopback_http_and_app_schemes_are_kept(): void
    {
        self::assertSame(
            [
                'https://app.example.test/callback',
                'http://localhost:3000/cb',
                'http://127.0.0.1/cb',
                'http://[::1]:8080/cb',
                'com.example.app://oauth',
            ],
            OAuthClientOptions::sanitizeRedirects(implode("\n", [
                'https://app.example.test/callback',
                'http://localhost:3000/cb',
                'http://127.0.0.1/cb',
                'http://[::1]:8080/cb',
                'com.example.app://oauth',
                'http://app.example.test/callback',
                'javascript://example.test/%0Aalert(1)',
                'JavaScript://example.test/x',
                'data://example.test/text',
                'vbscript://example.test/x',
                'file://example.test/etc/passwd',
            ])),
        );
    }

    public function test_a_dropped_line_is_reported_so_the_form_can_refuse_it(): void
    {
        self::assertFalse(OAuthClientOptions::hasRejectedRedirect(
            "https://a.example.test/cb\n\n http://localhost/cb ",
        ));
        self::assertTrue(OAuthClientOptions::hasRejectedRedirect("https://a.example.test/cb\njavascript://x.test/a"));
        self::assertTrue(OAuthClientOptions::hasRejectedRedirect(['http://a.example.test/cb']));
    }

    public function test_a_redirect_saved_before_the_check_is_refused_at_authorize(): void
    {
        $client = new \Flute\Core\Database\Entities\OAuthClient();
        $client->redirectUris = ['javascript://example.test/%0Aalert(1)', 'https://app.example.test/cb'];

        self::assertFalse($client->allowsRedirect('javascript://example.test/%0Aalert(1)'));
        self::assertTrue($client->allowsRedirect('https://app.example.test/cb'));
        self::assertFalse($client->allowsRedirect('https://other.example.test/cb'));
    }
}
