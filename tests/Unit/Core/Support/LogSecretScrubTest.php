<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Support;

use Flute\Core\Services\CrashReporting\SensitiveDataScrubber;
use Flute\Core\Support\ExceptionReporter;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionMethod;

final class LogSecretScrubTest extends FluteTestCase
{
    /** @return array<string, array{string, string}> */
    public static function bodies(): array
    {
        return [
            'new password' => ['{"new_password":"Hunter2x","name":"bob"}', 'Hunter2x'],
            'confirmation' => ['{"password_confirmation": "Hunter2x"}', 'Hunter2x'],
            'bot token' => ['{"bot_token":"123456:AAHsecret"}', 'AAHsecret'],
            'client secret' => ['{"client_secret":"s3cr3t","x":1}', 's3cr3t'],
            'escaped quote' => ['{"current_password":"a\"b-tail"}', 'b-tail'],
            'form' => ['new_password=Hunter2x&name=bob', 'Hunter2x'],
        ];
    }

    #[DataProvider('bodies')]
    public function test_secrets_named_inside_longer_keys_are_redacted(string $body, string $secret): void
    {
        $reporter = ( new ReflectionMethod(ExceptionReporter::class, 'scrub') )->invoke(null, $body);
        $crash = ( new SensitiveDataScrubber() )->scrubString($body);

        self::assertStringNotContainsString($secret, (string) $reporter);
        self::assertStringNotContainsString($secret, $crash);
    }

    public function test_a_form_body_hides_a_secret_under_an_encoded_array_key(): void
    {
        $body = ( new ReflectionMethod(ExceptionReporter::class, 'redactBody') )->invoke(
            null,
            'login=a&user%5Bpassword%5D=hunter2&settings%5Bsmtp_password%5D=S3cr3t&page=2',
            'application/x-www-form-urlencoded; charset=UTF-8',
        );

        self::assertStringNotContainsString('hunter2', (string) $body);
        self::assertStringNotContainsString('S3cr3t', (string) $body);
        self::assertStringContainsString('login=a', (string) $body);
        self::assertStringContainsString('page=2', (string) $body);
    }

    #[DataProvider('jsonBodies')]
    public function test_a_json_body_hides_a_secret_at_any_depth(string $body, string $secret): void
    {
        $redacted = ( new ReflectionMethod(ExceptionReporter::class, 'redactBody') )->invoke(
            null,
            $body,
            'application/json',
        );

        self::assertStringNotContainsString($secret, (string) $redacted);
        self::assertStringContainsString('"name":"bob"', (string) $redacted);
    }

    /** @return array<string, array{string, string}> */
    public static function jsonBodies(): array
    {
        return [
            'object under a secret key' => ['{"password":{"new":"S3cr3t"},"name":"bob"}', 'S3cr3t'],
            'list under a secret key' => ['{"tokens":["S3cr3t"],"name":"bob"}', 'S3cr3t'],
            'number under a secret key' => ['{"otp":987654,"name":"bob"}', '987654'],
        ];
    }

    /** @return array<string, array{string, string}> */
    public static function uris(): array
    {
        $hex = str_repeat('a1b2c3d4', 8);

        return [
            'plain key' => ['/reset?token=S3cretT0ken&page=2', 'S3cretT0ken'],
            'encoded key' => ['/reset?t%6fken=S3cretT0ken&page=2', 'S3cretT0ken'],
            'encoded upper key' => ['/reset?%54OKEN=S3cretT0ken&page=2', 'S3cretT0ken'],
            'array key' => ['/x?api%5Bkey%5D=S3cretT0ken&page=2', 'S3cretT0ken'],
            'nested in a value' => ['/login?page=2&next=%2Fcb%3Ftoken%3DS3cretT0ken', 'S3cretT0ken'],
            'token in the path' => ['/reset/' . $hex . '?page=2', $hex],
            'signed download link' => [
                '/download/' . str_repeat('ab12', 8) . '.1767225600.a.' . str_repeat('cd34', 8) . '?page=2',
                str_repeat('cd34', 8),
            ],
            'base64url token in the path' => [
                '/share/Ab3dEf6hIj9kLm2nOp5qRs8tUv1wXy4z_-Q?page=2',
                'Ab3dEf6hIj9kLm2nOp5qRs8tUv1wXy4z_-Q',
            ],
        ];
    }

    #[DataProvider('uris')]
    public function test_the_logged_url_and_curl_replay_hide_a_token_in_the_address(string $uri, string $secret): void
    {
        $server = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_HOST'] = 'site.test';
        $_SERVER['REQUEST_URI'] = $uri;

        try {
            $request = ( new ReflectionMethod(ExceptionReporter::class, 'requestInfo') )->invoke(null);
        } finally {
            $_SERVER = $server;
        }

        self::assertIsArray($request);
        self::assertStringNotContainsString($secret, (string) $request['uri']);
        self::assertStringNotContainsString($secret, (string) $request['url']);
        self::assertStringNotContainsString($secret, (string) $request['curl']);
        self::assertStringContainsString('page=2', (string) $request['url']);
    }

    #[DataProvider('referers')]
    public function test_a_header_naming_the_page_hides_a_token_like_the_address_does(
        string $header,
        string $referer,
        string $secret,
    ): void {
        $server = $_SERVER;
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['HTTP_HOST'] = 'site.test';
        $_SERVER['REQUEST_URI'] = '/api/ping';
        $_SERVER[$header] = $referer;

        try {
            $request = ( new ReflectionMethod(ExceptionReporter::class, 'requestInfo') )->invoke(null);
        } finally {
            $_SERVER = $server;
        }

        self::assertIsArray($request);
        $logged = json_encode($request, JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
        self::assertStringNotContainsString($secret, $logged);
        self::assertStringContainsString('https://site.test/', $logged);
    }

    /** @return array<string, array{string, string, string}> */
    public static function referers(): array
    {
        $token = str_repeat('a1b2c3d4', 8);

        return [
            'reset token in the path' => ['HTTP_REFERER', 'https://site.test/reset/' . $token, $token],
            'encoded query key' => ['HTTP_REFERER', 'https://site.test/reset?t%6fken=S3cretT0ken', 'S3cretT0ken'],
            'htmx current page' => ['HTTP_HX_CURRENT_URL', 'https://site.test/reset/' . $token, $token],
        ];
    }

    public function test_an_ordinary_address_is_kept_as_is(): void
    {
        $uri = '/news/my-first-post-of-2026-is-here?page=2&sort=new';
        $redacted = ( new ReflectionMethod(ExceptionReporter::class, 'redactUri') )->invoke(null, $uri);

        self::assertSame($uri, $redacted);
    }

    public function test_ordinary_fields_survive(): void
    {
        $scrubbed = ( new ReflectionMethod(ExceptionReporter::class, 'scrub') )->invoke(
            null,
            '{"new_password":"x","name":"bob"}',
        );

        self::assertStringContainsString('"name":"bob"', (string) $scrubbed);
    }

    public function test_the_path_sent_with_a_crash_report_hides_a_token(): void
    {
        $server = $_SERVER;
        $_SERVER['REQUEST_URI'] = '/reset/' . str_repeat('a1b2c3d4', 8) . '?x=1';

        try {
            $path = \Flute\Core\Services\CrashReporting\CrashPaths::safeUrlPath();
        } finally {
            $_SERVER = $server;
        }

        self::assertSame('/reset/[REDACTED]', $path);
    }
}
