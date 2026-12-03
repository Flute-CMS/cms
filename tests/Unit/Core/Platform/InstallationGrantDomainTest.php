<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Update {
    if (!function_exists(__NAMESPACE__ . '\\logs')) {
        function logs(string $channel = ''): object
        {
            return new class {
                public function warning(string $message, array $context = []): void
                {
                    $GLOBALS['flute_grant_domain_log'][] = $message;
                }
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Platform {
    use Flute\Core\Platform\Update\InstallationGrantCache;
    use PHPUnit\Framework\Attributes\DataProvider;
    use PHPUnit\Framework\TestCase;

    final class InstallationGrantDomainTest extends TestCase
    {
        private string $directory;
        private string $path;

        protected function setUp(): void
        {
            $this->directory = sys_get_temp_dir() . '/flute-grant-domain-' . bin2hex(random_bytes(8));
            $this->path = $this->directory . '/' . hash('sha256', 'demo');
            $GLOBALS['flute_grant_domain_log'] = [];
        }

        protected function tearDown(): void
        {
            foreach (glob($this->directory . '/{,.}*', GLOB_BRACE) ?: [] as $entry) {
                if (is_file($entry)) {
                    unlink($entry);
                }
            }
            @rmdir($this->directory);
        }

        /** @return iterable<string, array{string, string, bool}> */
        public static function domains(): iterable
        {
            yield 'the site host' => ['example.com', 'example.com', true];
            yield 'a parent of the site host' => ['shop.example.com', 'example.com', true];
            yield 'a port and case in the grant' => ['example.com', 'Example.COM:8088', true];
            yield 'another domain' => ['example.com', 'example.net', false];
            yield 'a subdomain of the site host' => ['example.com', 'shop.example.com', false];
            yield 'no domain at all' => ['example.com', '', false];
        }

        #[DataProvider('domains')]
        public function test_only_a_grant_for_the_site_domain_replaces_the_one_on_disk(
            string $host,
            string $domain,
            bool $stored,
        ): void {
            $old = self::grant(time() - 28800, $host);
            self::assertTrue(InstallationGrantCache::store($this->directory, 'demo', $old, $host));
            $incoming = self::grant(time(), $domain);
            $expected = $stored ? $incoming : $old;

            self::assertSame($stored, InstallationGrantCache::store($this->directory, 'demo', $incoming, $host));
            self::assertSame($expected, json_decode((string) file_get_contents($this->path), true));

            file_put_contents($this->path, json_encode($old, JSON_THROW_ON_ERROR));
            InstallationGrantCache::refreshIfDue($this->directory, 'demo', static fn(): array => $incoming, $host);
            self::assertSame($expected, json_decode((string) file_get_contents($this->path), true));
            self::assertCount($stored ? 0 : 1, $GLOBALS['flute_grant_domain_log']);
            $state = json_decode((string) file_get_contents($this->path . '.refresh'), true);
            self::assertLessThanOrEqual(time() + 300, $state['next']);
        }

        public function test_a_fresh_grant_for_the_domain_app_url_left_is_replaced_at_once(): void
        {
            $old = self::grant(time() - 60, 'old.example');
            self::assertTrue(InstallationGrantCache::store($this->directory, 'demo', $old, 'old.example'));
            $moved = self::grant(time(), 'new.example');
            $requests = 0;
            $fetch = static function () use (&$requests, $moved): array {
                ++$requests;

                return $moved;
            };

            InstallationGrantCache::refreshIfDue($this->directory, 'demo', $fetch, 'old.example');
            self::assertSame(0, $requests);
            InstallationGrantCache::refreshIfDue($this->directory, 'demo', $fetch, 'new.example');
            self::assertSame(1, $requests);
            self::assertSame($moved, json_decode((string) file_get_contents($this->path), true));
        }

        /** @return array{payload: string, signature: string} */
        private static function grant(int $issued, string $domain): array
        {
            return [
                'payload' => base64_encode(json_encode([
                    'domain' => $domain,
                    'issued_at' => $issued,
                    'refresh_at' => $issued + 21600,
                    'grace_until' => $issued + 172800,
                ], JSON_THROW_ON_ERROR)),
                'signature' => base64_encode(str_repeat('s', 64)),
            ];
        }
    }
}
