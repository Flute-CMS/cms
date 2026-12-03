<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Debug\Exception;

use Flute\Core\Debug\Exception\FluteExceptionContext;
use Illuminate\Support\Collection;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FluteExceptionContextTest extends TestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = BASE_PATH . 'storage/app/fx-context-test-' . bin2hex(random_bytes(4));
        mkdir($this->dir . '/vendor', 0o777, true);
    }

    protected function tearDown(): void
    {
        @unlink($this->dir . '/view.php');
        @unlink($this->dir . '/vendor/view.php');
        @rmdir($this->dir . '/vendor');
        @rmdir($this->dir);
    }

    public function test_secrets_in_the_query_are_redacted_in_the_address_too(): void
    {
        $server = $_SERVER;
        $_SERVER['REQUEST_URI'] = '/reset?token=abc123&page=2&api_key=k9';
        $_SERVER['HTTP_HOST'] = 'site.test';
        $_SERVER['HTTP_REFERER'] = 'http://site.test/login?token=abc123';

        try {
            $request = FluteExceptionContext::fromThrowable(new RuntimeException('Boom'))['request'];
        } finally {
            $_SERVER = $server;
        }

        self::assertSame('/reset?token=[REDACTED]&page=2&api_key=[REDACTED]', $request['uri']);
        self::assertSame('http://site.test/reset?token=[REDACTED]&page=2&api_key=[REDACTED]', $request['url']);
        self::assertSame('http://site.test/login?token=[REDACTED]', $request['headers']['referer']);
    }

    public function test_a_worker_request_is_timed_from_its_own_start(): void
    {
        $server = $_SERVER;
        $_SERVER['FLUTE_REQUEST_START'] = microtime(true) - 0.05;

        try {
            $elapsed = FluteExceptionContext::fromThrowable(new RuntimeException('Boom'))['metrics']['elapsed_ms'];
        } finally {
            $_SERVER = $server;
        }

        self::assertGreaterThanOrEqual(50.0, $elapsed);
        self::assertLessThan(5000.0, $elapsed);
    }

    public function test_frames_tell_vendor_code_and_compiled_views_apart(): void
    {
        $view = $this->compiled(
            'view.php',
            'throw new \RuntimeException("view boom");',
            '/site/views/tab-bar.blade.php',
        );
        $vendorView = $this->compiled('vendor/view.php', '$next();', '/site/views/vendor.blade.php');

        try {
            ( new Collection([1]) )->each(static fn() => $vendorView($view));
            self::fail('The compiled view did not throw.');
        } catch (RuntimeException $e) {
            $trace = FluteExceptionContext::fromThrowable($e)['trace'];
        }

        self::assertSame(array_keys($trace), array_column($trace, 'index'));

        $thrown = $trace[0];
        self::assertSame($this->relative('view.php'), $thrown['file']);
        self::assertFalse($thrown['vendor']);
        self::assertSame('/site/views/tab-bar.blade.php', $thrown['view']);
        self::assertSame('/site/views/tab-bar.blade.php', $thrown['view_abs']);

        $vendorFrame = $this->frameIn($trace, $this->relative('vendor/view.php'));
        self::assertTrue($vendorFrame['vendor']);
        self::assertNull($vendorFrame['view']);

        $collectionFrame = $this->frameIn($trace, 'vendor/illuminate/');
        self::assertTrue($collectionFrame['vendor']);

        $testFrame = $this->frameIn($trace, 'tests/Unit/');
        self::assertFalse($testFrame['vendor']);
        self::assertNull($testFrame['view']);
    }

    /**
     * Writes a file shaped like a compiled Blade view: a closure, then the footer naming its source.
     */
    private function compiled(string $name, string $body, string $source): \Closure
    {
        $file = $this->dir . '/' . $name;
        file_put_contents(
            $file,
            "<?php\nreturn static function (?\\Closure \$next = null): void {\n    {$body}\n};\n/**PATH {$source} ENDPATH**/\n",
        );

        return require $file;
    }

    private function relative(string $name): string
    {
        return substr($this->dir, strlen(BASE_PATH)) . '/' . $name;
    }

    /**
     * @param list<array<string, mixed>> $trace
     * @return array<string, mixed>
     */
    private function frameIn(array $trace, string $prefix): array
    {
        foreach ($trace as $frame) {
            if (str_starts_with((string) $frame['file'], $prefix)) {
                return $frame;
            }
        }

        self::fail('No frame in ' . $prefix);
    }
}
