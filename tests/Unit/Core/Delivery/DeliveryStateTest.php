<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Delivery;

use Flute\Core\App;
use Flute\Core\Delivery\DeliveryState;
use Flute\Core\Runtime\RequestScope;
use PHPUnit\Framework\TestCase;

/** The self-check runs in one process at a time and never where its answer could not be kept. */
final class DeliveryStateTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-delivery-' . bin2hex(random_bytes(4));
        mkdir($this->dir);
        DeliveryState::$directory = $this->dir;
    }

    protected function tearDown(): void
    {
        DeliveryState::$directory = null;
        chmod($this->dir, 0o755);
        array_map('unlink', glob($this->dir . '/*') ?: []);
        rmdir($this->dir);
    }

    public function test_a_second_check_waits_for_the_first(): void
    {
        $first = DeliveryState::lock();
        self::assertNotNull($first);

        $handle = fopen($this->dir . '/delivery.lock.json', 'c');
        self::assertIsResource($handle);
        self::assertFalse(flock($handle, LOCK_EX | LOCK_NB), 'another process cannot take it while held');

        flock($first, LOCK_UN);
        fclose($first);
        self::assertTrue(flock($handle, LOCK_EX | LOCK_NB));
        fclose($handle);
    }

    public function test_no_lock_where_nothing_can_be_written(): void
    {
        if (function_exists('posix_getuid') && posix_getuid() === 0) {
            self::markTestSkipped('root writes anywhere');
        }
        chmod($this->dir, 0o555);

        self::assertNull(DeliveryState::lock());
    }

    public function test_a_failed_check_is_retried_sooner_than_a_good_one(): void
    {
        $write = function (array $facts, int $age): void {
            file_put_contents($this->dir . '/delivery.json', json_encode([
                'version' => App::VERSION,
                'checked_at' => time() - $age,
            ] + $facts));
        };

        $write(['page' => ['status' => 200]], DeliveryState::RETRY + 60);
        self::assertFalse(DeliveryState::isStale(fresh: true));

        $write(['error' => 'unreachable'], DeliveryState::RETRY + 60);
        self::assertTrue(DeliveryState::isStale(fresh: true));

        $write(['error' => 'unreachable'], 60);
        self::assertFalse(DeliveryState::isStale(fresh: true));
    }

    public function test_a_resident_worker_sees_hints_another_worker_wrote_after_its_last_request(): void
    {
        DeliveryState::saveHints(['<a.css>; rel=preload; as=style']);
        file_put_contents($this->dir . '/early-hints.json', json_encode(['<b.css>; rel=preload; as=style']));

        ( new \ReflectionMethod(RequestScope::class, 'resetStatics') )->invoke(new RequestScope());

        self::assertSame(['<b.css>; rel=preload; as=style'], DeliveryState::hints());
    }

    public function test_what_one_server_found_is_asked_again_on_another(): void
    {
        $software = $_SERVER['SERVER_SOFTWARE'] ?? null;
        $_SERVER['SERVER_SOFTWARE'] = 'Apache/2.4';
        DeliveryState::saveFacts(['page' => ['server_encodings' => ['gzip']]]);
        self::assertFalse(DeliveryState::isStale(fresh: true));

        $_SERVER['SERVER_SOFTWARE'] = 'FrankenPHP Caddy';
        self::assertTrue(DeliveryState::isStale(fresh: true));

        if ($software === null) {
            unset($_SERVER['SERVER_SOFTWARE']);
        } else {
            $_SERVER['SERVER_SOFTWARE'] = $software;
        }
    }
}
