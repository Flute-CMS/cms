<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Concerns {
    use Flute\Tests\Unit\Core\Router\RouteNameCollisionTest;

    function is_debug(): bool
    {
        return RouteNameCollisionTest::$debug ?? function_exists('is_debug') && \is_debug();
    }

    function logs(string $channel = 'flute'): object
    {
        return RouteNameCollisionTest::$logger ?? \logs($channel);
    }
}

namespace Flute\Tests\Unit\Core\Router {
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Support\RouteRegistrationCollisionHost;
    use LogicException;
    use Symfony\Component\HttpFoundation\Response;

    final class RouteNameCollisionTest extends FluteTestCase
    {
        /** @var bool|null null delegates to the real helper */
        public static ?bool $debug = null;

        /** @var object|null null delegates to the real helper */
        public static ?object $logger = null;

        protected function tearDown(): void
        {
            self::$debug = null;
            self::$logger = null;

            parent::tearDown();
        }

        public function test_duplicate_route_name_throws_in_debug(): void
        {
            self::$debug = true;
            $host = new RouteRegistrationCollisionHost();

            $host->addRoute('GET', '/first', ['FirstController', 'index'])->name('shared.name');

            $this->expectException(LogicException::class);
            $this->expectExceptionMessageMatches("/Route name collision: 'shared\.name'/");

            $host->addRoute('GET', '/second', ['SecondController', 'index'])->name('shared.name');
        }

        public function test_duplicate_route_name_is_logged_in_production(): void
        {
            self::$debug = false;
            self::$logger = new class() {
                public array $errors = [];

                public function error(string $message, array $context = []): void
                {
                    $this->errors[] = $message;
                }
            };

            $host = new RouteRegistrationCollisionHost();
            $host->addRoute('GET', '/first', ['FirstController', 'index'])->name('shared.name');
            $host->addRoute('GET', '/second', ['SecondController', 'index'])->name('shared.name');

            self::assertCount(1, self::$logger->errors);
            self::assertStringContainsString("'shared.name'", self::$logger->errors[0]);
            self::assertStringContainsString('/first', self::$logger->errors[0]);
            self::assertStringContainsString('/second', self::$logger->errors[0]);
            self::assertSame('/second', $host->routes->get('shared.name')->getPath());
        }

        public function test_auto_named_duplicate_path_of_a_different_controller_is_reported(): void
        {
            self::$debug = true;
            $host = new RouteRegistrationCollisionHost();

            $host->addRoute('GET', '/twin', ['FirstController', 'index']);

            $this->expectException(LogicException::class);

            $host->addRoute('GET', '/twin', ['SecondController', 'index']);
        }

        public function test_distinct_names_and_identical_re_registration_stay_silent(): void
        {
            self::$debug = true;
            $host = new RouteRegistrationCollisionHost();

            $host->addRoute('GET', '/first', ['FirstController', 'index'])->name('first');
            $host->addRoute('GET', '/second', ['SecondController', 'index'])->name('second');
            $host->addRoute('GET', '/twin', ['TwinController', 'index']);
            $host->addRoute('GET', '/twin', ['TwinController', 'index']);
            $host->addRoute('GET', '/closure', static fn(): Response => new Response('ok'));

            self::assertNotNull($host->routes->get('first'));
            self::assertNotNull($host->routes->get('second'));
        }
    }
}
