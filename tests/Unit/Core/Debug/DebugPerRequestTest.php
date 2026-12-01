<?php

declare(strict_types = 1);

namespace Flute\Core\ServiceProviders {
    if (!function_exists(__NAMESPACE__ . '\\is_debug')) {
        function is_debug(): bool
        {
            return ( $GLOBALS['__debug_per_request_test'] ?? false ) === true;
        }
    }
}

namespace Flute\Tests\Unit\Core\Debug {
    use Flute\Core\Debug\Profiler\Collector\LogsCollector;
    use Flute\Core\ServiceProviders\SymfonyErrorHandlerServiceProvider;
    use Flute\Tests\Support\FluteTestCase;
    use Monolog\Handler\TestHandler;
    use Monolog\Level;
    use Monolog\LogRecord;
    use RuntimeException;
    use Symfony\Component\HttpFoundation\Request;
    use Symfony\Component\HttpFoundation\Response;

    final class DebugPerRequestTest extends FluteTestCase
    {
        protected function tearDown(): void
        {
            unset($GLOBALS['__debug_per_request_test']);
            ( new \ReflectionProperty(LogsCollector::class, 'handler') )->setValue(null, null);
        }

        public function test_uncaught_exception_page_follows_the_current_request(): void
        {
            $GLOBALS['__debug_per_request_test'] = true;
            self::assertStringContainsString('secret-source-detail', $this->renderUncaught());

            $GLOBALS['__debug_per_request_test'] = false;
            self::assertStringNotContainsString('secret-source-detail', $this->renderUncaught());
        }

        public function test_buffered_logs_do_not_reach_the_next_request(): void
        {
            $handler = new TestHandler(Level::Debug);
            ( new \ReflectionProperty(LogsCollector::class, 'handler') )->setValue(null, $handler);

            $handler->handle(new LogRecord(new \DateTimeImmutable(), 'flute', Level::Warning, 'previous request'));

            LogsCollector::forgetRecords();

            $collector = new LogsCollector();
            $collector->collect(Request::create('/'), new Response());

            self::assertSame(0, $collector->getData()['total']);
        }

        private function renderUncaught(): string
        {
            ob_start();
            SymfonyErrorHandlerServiceProvider::handleUncaught(new RuntimeException('secret-source-detail'));

            return (string) ob_get_clean();
        }
    }
}
