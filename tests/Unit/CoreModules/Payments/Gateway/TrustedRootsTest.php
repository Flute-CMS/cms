<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Payments\Gateway;

use Flute\Core\Modules\Payments\Gateway\Support\TrustedRoots;
use Flute\Tests\Support\FluteTestCase;

final class TrustedRootsTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = sys_get_temp_dir() . '/flute-roots-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
        parent::tearDown();
    }

    public function test_the_gateway_roots_are_added_to_the_system_set_once(): void
    {
        file_put_contents(
            $this->dir . '/system.pem',
            "-----BEGIN CERTIFICATE-----\nSYSTEM\n-----END CERTIFICATE-----\n",
        );
        file_put_contents(
            $this->dir . '/gateway.pem',
            "-----BEGIN CERTIFICATE-----\nGATEWAY\n-----END CERTIFICATE-----\n",
        );

        $bundle = TrustedRoots::bundle($this->dir . '/gateway.pem', $this->dir . '/system.pem', $this->dir . '/out');

        self::assertNotNull($bundle);
        $text = (string) file_get_contents($bundle);
        self::assertStringContainsString('SYSTEM', $text);
        self::assertStringContainsString('GATEWAY', $text);
        self::assertSame($bundle, TrustedRoots::bundle(
            $this->dir . '/gateway.pem',
            $this->dir . '/system.pem',
            $this->dir . '/out',
        ));
        array_map('unlink', glob($this->dir . '/out/*') ?: []);
        rmdir($this->dir . '/out');
    }

    public function test_a_file_without_a_certificate_changes_nothing(): void
    {
        file_put_contents($this->dir . '/empty.pem', 'not a certificate');

        self::assertNull(TrustedRoots::bundle($this->dir . '/empty.pem', null, $this->dir));
        self::assertNull(TrustedRoots::bundle($this->dir . '/missing.pem', null, $this->dir));
    }

    public function test_the_bundle_is_the_system_set_then_the_gateway_set(): void
    {
        $system = "-----BEGIN CERTIFICATE-----\nSYSTEM\n-----END CERTIFICATE-----\n\n\n";
        $gateway = "-----BEGIN CERTIFICATE-----\nGATEWAY\n-----END CERTIFICATE-----\n";
        file_put_contents($this->dir . '/system.pem', $system);
        file_put_contents($this->dir . '/gateway.pem', $gateway);

        $bundle = (string) TrustedRoots::bundle(
            $this->dir . '/gateway.pem',
            $this->dir . '/system.pem',
            $this->dir . '/',
        );

        self::assertSame(rtrim($system) . "\n" . $gateway, file_get_contents($bundle));
        self::assertSame($this->dir . '/' . basename($bundle), $bundle);
        self::assertMatchesRegularExpression('/^ca-[0-9a-f]{64}\.pem$/', basename($bundle));
        self::assertSame([$bundle], glob($this->dir . '/ca-*'));
    }

    public function test_each_set_of_roots_gets_its_own_bundle(): void
    {
        $cert = static fn(string $name): string => "-----BEGIN CERTIFICATE-----\n{$name}\n-----END CERTIFICATE-----\n";
        file_put_contents($this->dir . '/system-a.pem', $cert('SYSTEM-A'));
        file_put_contents($this->dir . '/system-b.pem', $cert('SYSTEM-B'));
        file_put_contents($this->dir . '/gateway-a.pem', $cert('GATEWAY-A'));
        file_put_contents($this->dir . '/gateway-b.pem', $cert('GATEWAY-B'));

        $a = TrustedRoots::bundle($this->dir . '/gateway-a.pem', $this->dir . '/system-a.pem', $this->dir);
        $otherGateway = TrustedRoots::bundle($this->dir . '/gateway-b.pem', $this->dir . '/system-a.pem', $this->dir);
        $otherSystem = TrustedRoots::bundle($this->dir . '/gateway-a.pem', $this->dir . '/system-b.pem', $this->dir);

        self::assertStringContainsString('GATEWAY-B', (string) file_get_contents((string) $otherGateway));
        self::assertStringNotContainsString('GATEWAY-A', (string) file_get_contents((string) $otherGateway));
        self::assertStringContainsString('SYSTEM-B', (string) file_get_contents((string) $otherSystem));
        self::assertCount(3, array_unique([$a, $otherGateway, $otherSystem]));
    }

    public function test_a_missing_system_file_leaves_only_the_gateway_roots(): void
    {
        $gateway = "-----BEGIN CERTIFICATE-----\nGATEWAY\n-----END CERTIFICATE-----\n";
        file_put_contents($this->dir . '/gateway.pem', $gateway);

        $bundle = (string) TrustedRoots::bundle($this->dir . '/gateway.pem', $this->dir . '/missing.pem', $this->dir);

        self::assertSame("\n" . $gateway, file_get_contents($bundle));
    }

    public function test_the_bundle_directory_is_created_group_writable(): void
    {
        file_put_contents($this->dir . '/gateway.pem', "-----BEGIN CERTIFICATE-----\nG\n-----END CERTIFICATE-----\n");

        TrustedRoots::bundle($this->dir . '/gateway.pem', $this->dir . '/missing.pem', $this->dir . '/out');

        $mode = fileperms($this->dir . '/out') & 0o777;
        array_map('unlink', glob($this->dir . '/out/*') ?: []);
        rmdir($this->dir . '/out');
        self::assertSame(0o775 & ~umask(), $mode);
    }

    public function test_a_bundle_that_cannot_be_written_is_refused_by_name(): void
    {
        if (function_exists('posix_geteuid') && posix_geteuid() === 0) {
            self::markTestSkipped('root writes through a read-only directory');
        }

        file_put_contents($this->dir . '/gateway.pem', "-----BEGIN CERTIFICATE-----\nG\n-----END CERTIFICATE-----\n");
        mkdir($this->dir . '/locked', 0o555);

        try {
            TrustedRoots::bundle($this->dir . '/gateway.pem', $this->dir . '/missing.pem', $this->dir . '/locked');
            self::fail('a bundle path was returned for a file that was never written');
        } catch (\RuntimeException $e) {
            self::assertStringContainsString($this->dir . '/locked', $e->getMessage());
        } finally {
            chmod($this->dir . '/locked', 0o755);
            rmdir($this->dir . '/locked');
        }
    }
}
