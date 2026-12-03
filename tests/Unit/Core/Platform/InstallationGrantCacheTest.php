<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Platform;

use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Platform\Update\InstallationGrantCache;
use Flute\Tests\Support\FluteTestCase;

final class InstallationGrantCacheTest extends FluteTestCase
{
    private string $directory;
    private string $path;

    protected function setUp(): void
    {
        parent::setUp();
        $this->directory = sys_get_temp_dir() . '/flute-grant-' . bin2hex(random_bytes(8));
        $this->path = $this->directory . '/' . hash('sha256', 'demo');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->directory . '/*') ?: [] as $entry) {
            unlink($entry);
        }
        rmdir($this->directory);
        parent::tearDown();
    }

    public function test_late_download_ticket_preserves_a_newer_grant(): void
    {
        $latest = self::grant(time());
        self::assertTrue(InstallationGrantCache::store($this->directory, 'demo', $latest, 'example.com'));
        self::assertTrue(InstallationGrantCache::store(
            $this->directory,
            'demo',
            self::grant(time() - 10),
            'example.com',
        ));
        self::assertSame($latest, json_decode((string) file_get_contents($this->path), true));
    }

    public function test_new_grant_drops_the_one_the_guard_keeps_in_memory(): void
    {
        $GLOBALS['fluteSignedInstallationGrants'] = ['credential' => self::grant(time() - 10)];
        self::assertTrue(InstallationGrantCache::store($this->directory, 'demo', self::grant(time()), 'example.com'));
        self::assertArrayNotHasKey('fluteSignedInstallationGrants', $GLOBALS);
    }

    public function test_grace_status_turns_urgent_below_24_hours_and_clamps_at_zero(): void
    {
        $issued = time() - 86400;
        self::assertTrue(InstallationGrantCache::store($this->directory, 'demo', self::grant($issued), 'example.com'));
        self::assertNull(InstallationGrantCache::status($this->directory, 'other', $issued));
        self::assertSame(
            ['age' => 24, 'remaining' => 24, 'urgent' => false],
            InstallationGrantCache::status($this->directory, 'demo', $issued + 86400),
        );
        self::assertSame(
            ['age' => 24, 'remaining' => 23, 'urgent' => true],
            InstallationGrantCache::status($this->directory, 'demo', $issued + 86401),
        );
        self::assertSame(
            ['age' => 49, 'remaining' => 0, 'urgent' => true],
            InstallationGrantCache::status($this->directory, 'demo', $issued + ( 49 * 3600 )),
        );
    }

    public function test_stale_grant_is_refreshed_once_and_shared(): void
    {
        self::assertTrue(InstallationGrantCache::store(
            $this->directory,
            'demo',
            self::grant(time() - 28800),
            'example.com',
        ));
        $latest = self::grant(time());
        $requests = 0;
        $fetch = static function (string $token) use (&$requests, $latest): array {
            self::assertSame('demo', $token);
            ++$requests;

            return $latest;
        };
        InstallationGrantCache::refreshIfDue($this->directory, 'demo', $fetch, 'example.com');
        InstallationGrantCache::refreshIfDue($this->directory, 'demo', $fetch, 'example.com');
        self::assertSame(1, $requests);
        self::assertSame($latest, json_decode((string) file_get_contents($this->path), true));
    }

    public function test_outage_keeps_the_old_signature_and_sets_backoff(): void
    {
        $stale = self::grant(time() - 28800);
        self::assertTrue(InstallationGrantCache::store($this->directory, 'demo', $stale, 'example.com'));
        $requests = 0;
        $fetch = static function (string $token) use (&$requests): array {
            ++$requests;

            throw new PlatformException('Unavailable', httpStatus: 503);
        };
        InstallationGrantCache::refreshIfDue($this->directory, 'demo', $fetch, 'example.com');
        InstallationGrantCache::refreshIfDue($this->directory, 'demo', $fetch, 'example.com');
        self::assertSame(1, $requests);
        self::assertSame($stale, json_decode((string) file_get_contents($this->path), true));
    }

    public function test_a_guard_holding_the_same_lock_prevents_cron_from_refreshing(): void
    {
        self::assertTrue(InstallationGrantCache::store(
            $this->directory,
            'demo',
            self::grant(time() - 28800),
            'example.com',
        ));
        $lock = fopen($this->path . '.refresh', 'c+');
        self::assertIsResource($lock);
        self::assertTrue(flock($lock, LOCK_EX | LOCK_NB));
        try {
            InstallationGrantCache::refreshIfDue(
                $this->directory,
                'demo',
                static function (string $token): array {
                    self::fail('One refresh is already running');
                },
                'example.com',
            );
        } finally {
            fclose($lock);
        }
    }

    public function test_an_early_refresh_waits_until_the_grant_is_five_minutes_old(): void
    {
        $requests = 0;
        $fetch = static function () use (&$requests): array {
            ++$requests;

            return self::grant(time());
        };

        self::assertTrue(InstallationGrantCache::store(
            $this->directory,
            'demo',
            self::grant(time() - 299),
            'example.com',
        ));
        InstallationGrantCache::refreshIfDue($this->directory, 'demo', $fetch, 'example.com');
        InstallationGrantCache::refreshIfDue($this->directory, 'demo', $fetch, 'example.com', early: true);
        self::assertSame(0, $requests);

        unlink($this->path);
        self::assertTrue(InstallationGrantCache::store(
            $this->directory,
            'demo',
            self::grant(time() - 301),
            'example.com',
        ));
        InstallationGrantCache::refreshIfDue($this->directory, 'demo', $fetch, 'example.com');
        self::assertSame(0, $requests);
        InstallationGrantCache::refreshIfDue($this->directory, 'demo', $fetch, 'example.com', early: true);
        self::assertSame(1, $requests);
    }

    public function test_read_hands_back_the_whole_payload_and_nothing_for_a_malformed_one(): void
    {
        $issued = time();
        $grant = self::grant($issued, ['modules' => ['shop' => true], 'domain' => 'example.com']);
        self::assertTrue(InstallationGrantCache::store($this->directory, 'demo', $grant, 'example.com'));

        self::assertSame(['shop' => true], InstallationGrantCache::read($this->directory, 'demo')['modules'] ?? null);
        self::assertNull(InstallationGrantCache::read($this->directory, 'other'));

        file_put_contents($this->path, json_encode([
            'payload' => base64_encode('"not an object"'),
            'signature' => base64_encode(str_repeat('s', 64)),
        ]));
        self::assertNull(InstallationGrantCache::read($this->directory, 'demo'));
    }

    /**
     * @param array<string, mixed> $extra
     * @return array{payload: string, signature: string}
     */
    private static function grant(int $issued, array $extra = []): array
    {
        return [
            'payload' => base64_encode(json_encode([
                'issued_at' => $issued,
                'refresh_at' => $issued + 21600,
                'grace_until' => $issued + 172800,
            ]
            + $extra
            + ['domain' => 'example.com'], JSON_THROW_ON_ERROR)),
            'signature' => base64_encode(str_repeat('s', 64)),
        ];
    }
}
