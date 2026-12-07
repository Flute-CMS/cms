<?php

declare(strict_types = 1);

namespace Flute\Core\Theme {
    use Flute\Tests\Unit\Core\Theme\ThemeHealthTest as T;

    // Namespace-local stand-ins for the default switch-back: no container, database or mailer in the unit bootstrap.
    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(string $class): object
        {
            return new class {
                public function activateTheme(string $key): void
                {
                    T::$activations[] = $key;

                    if (T::$onActivate !== null) {
                        ( T::$onActivate )($key);
                    }

                    if (in_array($key, T::$unusable, true)) {
                        throw new \Exception("Theme {$key} is not installed.");
                    }
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\db')) {
        function db(): object
        {
            return new class {
                public function __call(string $name, array $arguments): mixed
                {
                    if ($name === 'update') {
                        T::$updates[] = $arguments;
                    }

                    return $name === 'fetchAll' ? [['user_id' => 1], ['user_id' => 4]] : $this;
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\notification')) {
        function notification(): object
        {
            return new class {
                public function createTextNotificationsForUserIds(array $ids, string $title, string $text): int
                {
                    T::$notices[] = [$ids, $title, $text];

                    return count($ids);
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $with = [], ?string $locale = null): string
        {
            return $key . ' ' . json_encode($with) . ' ' . ( $locale ?? '-' );
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key): mixed
        {
            return match ($key) {
                'app.key' => 'unit-test-key',
                'app.demo' => \Flute\Tests\Unit\Core\Theme\ThemePreviewWorld::$demo,
                default => null,
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Theme {
    use Flute\Core\Cache\Contracts\CacheInterface;
    use Flute\Core\Theme\ThemeHealth;
    use Flute\Tests\Support\FluteTestCase;

    /** A theme that keeps throwing for visitors right after activation is switched back. */
    final class ThemeHealthTest extends FluteTestCase
    {
        /** @var array<string, mixed> */
        private array $store = [];

        /** @var list<array{string, string}> */
        private array $reverts = [];

        /** @var list<string> */
        public static array $activations = [];

        /** @var list<string> */
        public static array $unusable = [];

        /** @var list<array{array, string, string}> */
        public static array $notices = [];

        /** @var list<array<int, mixed>> */
        public static array $updates = [];

        public static ?\Closure $onActivate = null;

        private ThemeHealth $health;

        private CacheInterface $cache;

        protected function setUp(): void
        {
            parent::setUp();
            $this->store = [];
            $this->reverts = [];
            self::$activations = self::$unusable = self::$notices = self::$updates = [];
            self::$onActivate = null;

            $cache = $this->createStub(CacheInterface::class);
            $cache
                ->method('get')
                ->willReturnCallback(fn(string $key, mixed $default = null): mixed => $this->store[$key] ?? $default);
            $cache
                ->method('set')
                ->willReturnCallback(function (string $key, mixed $value): bool {
                    $this->store[$key] = $value;

                    return true;
                });
            $cache
                ->method('delete')
                ->willReturnCallback(function (string $key): bool {
                    unset($this->store[$key]);

                    return true;
                });

            $this->cache = $cache;
            $this->health = new ThemeHealth($cache, function (string $previous, string $theme): void {
                $this->reverts[] = [$previous, $theme];
            });
        }

        public function test_three_errors_in_the_theme_switch_back_once(): void
        {
            $this->health->arm('standard', 'ai-neon');

            $this->health->report(self::viewError('ai-neon'));
            $this->health->report(self::viewError('ai-neon'));
            self::assertSame([], $this->reverts, 'two errors are not enough');

            $this->health->report(self::viewError('ai-neon'));
            self::assertSame([['standard', 'ai-neon']], $this->reverts);

            $this->health->report(self::viewError('ai-neon'));
            self::assertCount(1, $this->reverts, 'the watch is over after the switch');
            self::assertSame([], $this->store);
        }

        public function test_an_error_thrown_from_a_theme_file_counts_like_a_view_error(): void
        {
            $this->health->arm('standard', 'ai-neon');
            $inTheme = new \ErrorException(
                'boom',
                0,
                E_ERROR,
                '/srv/site/app/Themes/ai-neon/views/pages/home.blade.php',
                3,
            );

            $this->health->report($inTheme);
            $this->health->report(new \RuntimeException('wrapped', 0, $inTheme));
            $this->health->report($inTheme);

            self::assertCount(1, $this->reverts);
        }

        public function test_errors_outside_the_armed_theme_are_ignored(): void
        {
            $this->health->arm('standard', 'ai-neon');

            for ($i = 0; $i < 5; $i++) {
                $this->health->report(new \RuntimeException('database is gone'));
                $this->health->report(self::viewError('standard'));
                $this->health->report(self::viewError('ai-neon-2'));
                // A message that repeats request input is not evidence against the theme.
                $this->health->report(new \RuntimeException('Invalid ID: app/Themes/ai-neon/views/x.blade.php'));
                $echoed = new \RuntimeException('Invalid ID: (View: /srv/site/app/Themes/ai-neon/views/x.blade.php)');
                $this->health->report(
                    new \Illuminate\View\ViewException(
                        $echoed->getMessage() . ' (View: /srv/site/app/Themes/standard/views/pages/home.blade.php)',
                        0,
                        1,
                        __FILE__,
                        1,
                        $echoed,
                    ),
                );
            }

            self::assertSame([], $this->reverts);
            self::assertSame(0, current($this->store)['count']);
        }

        public function test_nothing_is_counted_without_an_activation(): void
        {
            for ($i = 0; $i < 5; $i++) {
                $this->health->report(self::viewError('ai-neon'));
            }

            self::assertSame([], $this->reverts);
        }

        public function test_the_watch_ends_with_the_window(): void
        {
            $this->health->arm('standard', 'ai-neon');
            $this->health->report(self::viewError('ai-neon'));
            $this->health->report(self::viewError('ai-neon'));

            $key = (string) array_key_first($this->store);
            $this->store[$key]['until'] = time() - 1;
            $this->health->report(self::viewError('ai-neon'));

            self::assertSame([], $this->reverts);
            self::assertSame([], $this->store);
        }

        public function test_the_default_theme_is_never_watched(): void
        {
            $this->health->arm('standard', 'ai-neon');
            $this->health->arm('ai-neon', 'standard');

            self::assertSame([], $this->store, 'going back to standard ends the watch');
        }

        public function test_a_failing_cache_or_revert_never_reaches_the_visitor(): void
        {
            $down = $this->createStub(CacheInterface::class);
            $down->method('get')->willThrowException(new \RuntimeException('cache down'));
            ( new ThemeHealth($down) )->report(self::viewError('ai-neon'));

            $health = new ThemeHealth($this->cache, static fn() => throw new \LogicException('cannot switch'));
            $health->arm('standard', 'ai-neon');

            for ($i = 0; $i < ThemeHealth::LIMIT; $i++) {
                $health->report(self::viewError('ai-neon'));
            }

            self::assertSame([], $this->store, 'one attempt, then the watch is over');
        }

        public function test_the_default_switch_back_activates_the_previous_theme_and_tells_the_owners(): void
        {
            $this->failThrice(new ThemeHealth($this->cache), previous: 'cs2-base');

            self::assertSame(['cs2-base'], self::$activations);
            self::assertCount(1, self::$notices);
            self::assertSame([1, 4], self::$notices[0][0]);
            self::assertStringContainsString('def.theme_reverted_title', self::$notices[0][1]);
            self::assertStringContainsString('{"theme":"ai-neon","previous":"cs2-base"}', self::$notices[0][2]);
        }

        public function test_a_previous_theme_that_cannot_be_activated_gives_way_to_the_default_one(): void
        {
            self::$unusable = ['cs2-base'];
            $this->failThrice(new ThemeHealth($this->cache), previous: 'cs2-base');

            self::assertSame(['cs2-base', 'standard'], self::$activations);
            self::assertStringContainsString('"previous":"standard"', self::$notices[0][2]);
        }

        public function test_when_no_activation_goes_through_the_rows_say_standard_and_the_owners_are_told(): void
        {
            self::$unusable = ['cs2-base', 'standard'];
            $this->failThrice(new ThemeHealth($this->cache), previous: 'cs2-base');

            self::assertSame(['cs2-base', 'standard'], self::$activations);
            self::assertSame(
                [[['status' => 'disabled'], ['status' => 'active']], [['status' => 'active'], ['key' => 'standard']]],
                self::$updates,
            );
            self::assertStringContainsString('"previous":"standard"', self::$notices[0][2]);
            self::assertSame([], $this->store);
        }

        public function test_the_switch_back_is_not_watched_itself(): void
        {
            $health = new ThemeHealth($this->cache);
            // What ThemeActions does on every activation.
            self::$onActivate = static fn(string $key) => $health->arm('ai-neon', $key);
            $this->failThrice($health, previous: 'cs2-base');

            self::assertSame(['cs2-base'], self::$activations);
            self::assertSame([], $this->store, 'the failing theme never becomes the way back');

            $health->arm('ai-neon', 'cs2-base');
            self::assertNotSame([], $this->store, 'a later activation by a human is watched again');
        }

        private function failThrice(ThemeHealth $health, string $previous): void
        {
            $health->arm($previous, 'ai-neon');

            for ($i = 0; $i < ThemeHealth::LIMIT; $i++) {
                $health->report(self::viewError('ai-neon'));
            }
        }

        private static function viewError(string $theme): \Throwable
        {
            $inner = new \ErrorException(
                'Undefined variable $x',
                0,
                E_WARNING,
                '/srv/site/storage/app/views/1f3a.php',
                12,
            );

            return new \Illuminate\View\ViewException(
                $inner->getMessage() . " (View: /srv/site/app/Themes/{$theme}/views/modules/shop/index.blade.php)",
                0,
                1,
                $inner->getFile(),
                $inner->getLine(),
                $inner,
            );
        }
    }
}
