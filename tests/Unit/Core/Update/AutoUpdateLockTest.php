<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Update\Support {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replace = []): string
        {
            return $key;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(): \Psr\Log\LoggerInterface
        {
            return new \Psr\Log\NullLogger();
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\cache')) {
        function cache(): object
        {
            return new class() {
                public function get(string $key): mixed
                {
                    return null;
                }

                public function set(string $key, mixed $value, int $ttl = 0): bool
                {
                    return true;
                }

                public function delete(string $key): bool
                {
                    return true;
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Update {
    use Flute\Admin\Packages\Update\Support\UpdateLock;
    use Flute\Admin\Packages\Update\Support\UpdateRunner;
    use Flute\Tests\Support\FluteTestCase;

    final class AutoUpdateLockTest extends FluteTestCase
    {
        public function test_nothing_is_installed_while_an_admin_update_holds_the_lock(): void
        {
            $results = ( new UpdateRunner(new HeldUpdateLock()) )->applyAvailable([self::row('module', 'example')]);

            self::assertSame('admin-update.update_in_progress', $results['module:example']['message']);
        }

        public function test_the_engine_and_products_without_updates_are_left_out(): void
        {
            $results = ( new UpdateRunner(new HeldUpdateLock()) )->applyAvailable([
                self::row('cms', 'cms'),
                self::row('module', 'expired', blocked: true),
                self::row('module', 'example'),
                self::row('theme', 'example'),
            ]);

            self::assertSame(['module:example', 'theme:example'], array_keys($results));
        }

        /** @return array<string, mixed> */
        private static function row(string $type, string $id, bool $blocked = false): array
        {
            return [
                'id' => $type . ':' . $id,
                'type' => $type,
                'targetId' => $id,
                'available' => '2.0.0',
                'updates_blocked' => $blocked,
            ];
        }
    }

    class HeldUpdateLock extends UpdateLock
    {
        public function acquire(): bool
        {
            return false;
        }
    }
}
