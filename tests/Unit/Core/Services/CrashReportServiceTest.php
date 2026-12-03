<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Services\CrashReporting\SensitiveDataScrubber;
use Flute\Core\Services\CrashReportService;
use Flute\Tests\Support\FluteTestCase;
use ReflectionClass;
use RuntimeException;

final class CrashReportServiceTest extends FluteTestCase
{
    protected function setUp(): void
    {
        $this->resetCrashReportState();
    }

    protected function tearDown(): void
    {
        $this->resetCrashReportState();
    }

    public function test_capture_does_not_buffer_reports_when_sharing_is_disabled(): void
    {
        $this->setCrashReportStatic('configCache', [
            'share' => false,
            'api_base_url' => 'https://example.test',
        ]);

        CrashReportService::capture(new RuntimeException('production failure'), ['source' => 'unit']);

        self::assertSame([], $this->getCrashReportStatic('buffer'));
    }

    public function test_a_request_keeps_to_the_platforms_limits(): void
    {
        $body = $this->invokeCrashReport('batch', [array_fill(0, 12, ['message' => "bad \xff byte"])]);
        self::assertCount(10, json_decode($body, true, flags: JSON_THROW_ON_ERROR)['reports']);

        $large = ['message' => str_repeat('x', 200 * 1024)];
        $body = $this->invokeCrashReport('batch', [[$large, $large, ['message' => 'small']]]);
        self::assertLessThanOrEqual(256 * 1024, strlen($body));
        self::assertCount(2, json_decode($body, true, flags: JSON_THROW_ON_ERROR)['reports']);

        self::assertNull($this->invokeCrashReport('batch', [[['message' => str_repeat('x', 300 * 1024)]]]));
    }

    public function test_payload_redacts_secrets_from_exception_messages(): void
    {
        $fixtures = $this->secretFixtures();
        $previous = new RuntimeException($fixtures['previous']);
        $exception = new RuntimeException($fixtures['message'], previous: $previous);

        $payload = $this->invokeCrashReport('buildPayload', [$exception, ['source' => 'unit'], 'fingerprint']);
        $encoded = json_encode($payload, JSON_THROW_ON_ERROR);

        self::assertStringContainsString('[REDACTED]', $encoded);
        self::assertStringNotContainsString($fixtures['password'], $encoded);
        self::assertStringNotContainsString($fixtures['jsonToken'], $encoded);
        self::assertStringNotContainsString($fixtures['jsonSecret'], $encoded);
        self::assertStringNotContainsString($fixtures['authorization'], $encoded);
    }

    public function test_structured_values_with_sensitive_keys_are_redacted(): void
    {
        $description = $this->invokeCrashReport('payloadBuilder', [])->describeValue([
            'password' => 'hunter2',
            'profile' => [
                'api_key' => 'secret-key',
                'name' => 'Ada',
            ],
            'visible' => 'safe',
        ]);

        self::assertStringContainsString('password: [REDACTED]', $description);
        self::assertStringContainsString('api_key: [REDACTED]', $description);
        self::assertStringContainsString('visible: string(4)', $description);
        self::assertStringNotContainsString('hunter2', $description);
        self::assertStringNotContainsString('secret-key', $description);
    }

    public function test_php_array_secrets_and_bearer_tokens_are_redacted(): void
    {
        $scrubbed = ( new SensitiveDataScrubber() )->scrubString(
            "'db_password' => 'Hunter2x', \"api_token\" => \"t0k3n\" authorization:Bearer live-token",
        );

        self::assertStringNotContainsString('Hunter2x', $scrubbed);
        self::assertStringNotContainsString('t0k3n', $scrubbed);
        self::assertStringNotContainsString('live-token', $scrubbed);
    }

    public function test_positional_string_arguments_leave_only_their_length(): void
    {
        $args = $this->invokeCrashReport('payloadBuilder', [])->summarizeArgs(['127.0.0.1', 'RconPassAUDIT42', 27015]);

        self::assertSame(['string(9)', 'string(15)', '27015'], $args);
    }

    private function resetCrashReportState(): void
    {
        $this->setCrashReportStatic('buffer', []);
        $this->setCrashReportStatic('configCache', null);
    }

    private function getCrashReportStatic(string $property): mixed
    {
        $reflection = new ReflectionClass(CrashReportService::class);
        $propertyReflection = $reflection->getProperty($property);

        return $propertyReflection->getValue();
    }

    private function setCrashReportStatic(string $property, mixed $value): void
    {
        $reflection = new ReflectionClass(CrashReportService::class);
        $propertyReflection = $reflection->getProperty($property);
        $propertyReflection->setValue(null, $value);
    }

    private function invokeCrashReport(string $method, array $args): mixed
    {
        $reflection = new ReflectionClass(CrashReportService::class);
        $methodReflection = $reflection->getMethod($method);

        return $methodReflection->invokeArgs(null, $args);
    }

    private function secretFixtures(): array
    {
        $password = 'hunter2';
        $jsonToken = 'json-token';
        $jsonSecret = 'json-secret';
        $authorization = 'Bearer live-token';

        return [
            'password' => $password,
            'jsonToken' => $jsonToken,
            'jsonSecret' => $jsonSecret,
            'authorization' => $authorization,
            'message' => sprintf('password=%s {"token":"%s","secret":"%s"}', $password, $jsonToken, $jsonSecret),
            'previous' => sprintf('authorization:%s', $authorization),
        ];
    }
}
