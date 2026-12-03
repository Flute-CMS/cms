<?php

declare(strict_types = 1);

namespace Flute\Core\Services {
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Unit\Core\Services\Fixtures\SessionServiceTestRuntime;

    require_once dirname(__DIR__, 3) . '/Support/services_config_stub.php';

    if (!function_exists(__NAMESPACE__ . '\\app')) {
        function app(?string $name = null): mixed
        {
            return SessionServiceTestRuntime::app($name);
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\cookie')) {
        function cookie(): object
        {
            return SessionServiceTestRuntime::cookie();
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\request')) {
        function request(): FluteRequest
        {
            return SessionServiceTestRuntime::$request ?? FluteRequest::create('https://cms.test', 'GET');
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\storage_path')) {
        function storage_path(string $path = ''): string
        {
            return sys_get_temp_dir() . '/flute-session-service-test' . ( $path === '' ? '' : '/' . $path );
        }
    }
}

namespace Flute\Core\Support {
    use Flute\Tests\Unit\Core\Services\Fixtures\SessionServiceTestRuntime;

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(?string $key = null, mixed $default = null): mixed
        {
            return SessionServiceTestRuntime::config($key, $default);
        }
    }
}

namespace Flute\Tests\Unit\Core\Services {
    use Flute\Core\Modules\Translation\Events\LangChangedEvent;
    use Flute\Core\Services\SessionService;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Core\Services\Fixtures\SessionServiceTestRuntime;
    use Symfony\Component\EventDispatcher\EventDispatcher;

    final class SessionServiceTest extends FluteTestCase
    {
        private string $originalName;
        private array $originalCookieParams;

        protected function setUp(): void
        {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_abort();
            }

            $this->originalName = session_name();
            $this->originalCookieParams = session_get_cookie_params();
            SessionServiceTestRuntime::reset();
        }

        protected function tearDown(): void
        {
            if (session_status() === PHP_SESSION_ACTIVE) {
                session_abort();
            }

            session_name($this->originalName);
            session_set_cookie_params($this->originalCookieParams);
            $_SESSION = [];
            SessionServiceTestRuntime::reset();
        }

        public function test_malformed_session_cookie_config_is_normalized_before_php_session_setup(): void
        {
            SessionServiceTestRuntime::$config['app.session'] = [
                'name' => '<script>',
                'lifetime' => -100,
                'path' => [],
                'domain' => [],
                'secure' => 'yes',
                'http_only' => 'no',
                'same_site' => 'none',
            ];
            SessionServiceTestRuntime::$config['app.url'] = 'http://cms.test';
            SessionServiceTestRuntime::$request = FluteRequest::create('https://cms.test', 'GET');

            new SessionService(new EventDispatcher(), SessionServiceTestRuntime::$request);

            $params = session_get_cookie_params();
            self::assertSame('flute_session', session_name());
            self::assertSame(0, $params['lifetime']);
            self::assertSame('/', $params['path']);
            self::assertSame('', $params['domain']);
            self::assertTrue($params['secure']);
            self::assertTrue($params['httponly']);
            self::assertSame('None', $params['samesite']);
        }

        public function test_language_cookie_is_used_only_when_available_and_scalar(): void
        {
            SessionServiceTestRuntime::$cookies['current_lang'] = ['ru'];
            SessionServiceTestRuntime::$appValues['lang.locale'] = 'en';
            SessionServiceTestRuntime::$request = FluteRequest::create(
                'https://cms.test',
                'GET',
                [],
                [],
                [],
                [
                    'HTTP_ACCEPT_LANGUAGE' => 'ru-RU,ru;q=0.9',
                ],
            );

            new SessionService(new EventDispatcher(), SessionServiceTestRuntime::$request);

            self::assertSame('en', SessionServiceTestRuntime::$lang);
        }

        public function test_language_event_updates_session_state(): void
        {
            $dispatcher = new EventDispatcher();
            $session = new SessionService($dispatcher, SessionServiceTestRuntime::$request);

            // Dispatch under the event NAME: that is the key SessionService subscribes to.
            $dispatcher->dispatch(new LangChangedEvent('ru'), LangChangedEvent::NAME);

            self::assertSame('ru', $session->get('lang'));
        }

        /**
         * Reads after close() answer from memory: re-opening would re-take the session lock and stall other requests.
         */
        public function test_reads_after_close_do_not_reopen_the_session(): void
        {
            $session = new SessionService(new EventDispatcher(), SessionServiceTestRuntime::$request);
            $session->set('user_id', 7);
            $session->close();

            self::assertFalse($session->isStarted());
            self::assertSame(7, $session->get('user_id'));
            self::assertTrue($session->has('user_id'));
            self::assertSame('fallback', $session->get('missing', 'fallback'));
            self::assertSame(7, $session->all()['user_id'] ?? null);
            self::assertFalse($session->isStarted(), 'a read after close() re-opened the session');
        }

        /**
         * A prefetch must release the session lock up front, or a burst of them queues the real navigation.
         */
        public function test_prefetch_releases_the_session_and_flash_reads_do_not_reopen_it(): void
        {
            SessionServiceTestRuntime::$request = FluteRequest::create(
                'https://cms.test/admin',
                'GET',
                [],
                [],
                [],
                [
                    'HTTP_X_FLUTE_PREFETCH' => 'true',
                ],
            );

            $session = new SessionService(new EventDispatcher(), SessionServiceTestRuntime::$request);

            self::assertTrue($session->isClosed());
            self::assertSame([], $session->getFlashBag()->peekAll());
            self::assertFalse($session->isStarted(), 'flash access after close() re-opened the session');
        }
    }
}
