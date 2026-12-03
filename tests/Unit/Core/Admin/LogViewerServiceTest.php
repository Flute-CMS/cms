<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Logs\Services\LogViewerService;
use Flute\Tests\Support\FluteTestCase;

final class LogViewerServiceTest extends FluteTestCase
{
    public function test_parser_accepts_dotted_and_dashed_channels_and_keeps_stack_trace(): void
    {
        $entries = ( new TestableLogViewerService() )->parse(
            "[2026-05-21 10:15:30] auth-login.api.ERROR: Failed login token=secret\n"
            . "#0 /app/Core/Auth.php(10): run()\n"
            . '[2026-05-21 10:16:30] cms.worker.INFO: Done {"file":"/tmp/index.php","line":7}',
        );

        self::assertCount(2, $entries);
        self::assertSame('auth-login.api', $entries[0]['channel']);
        self::assertSame('error', $entries[0]['level']);
        self::assertStringContainsString('token="***"', $entries[0]['message']);
        self::assertStringContainsString('#0 /app/Core/Auth.php(10): run()', $entries[0]['full_message']);
        self::assertSame('cms.worker', $entries[1]['channel']);
    }

    public function test_tail_returns_the_last_lines_and_never_reads_an_unbroken_file_whole(): void
    {
        $base = $this->tempBase();
        $service = new TestableLogViewerService();

        $lines = $base . 'lines.log';
        $this->writeFile(
            $lines,
            implode("\n", array_map(static fn(int $i): string => 'line ' . $i, range(1, 20000))) . "\n",
        );
        self::assertSame("line 19998\nline 19999\nline 20000\n", $service->tail($lines, 3));

        $flat = $base . 'flat.log';
        $this->writeFile($flat, str_repeat('x', 6 * 1024 * 1024));
        self::assertLessThan(6 * 1024 * 1024, strlen($service->tail($flat, 10)));

        unlink($lines);
        unlink($flat);
    }

    public function test_log_name_with_backslash_traversal_is_reduced_to_the_file_name(): void
    {
        $service = new TestableLogViewerService();

        self::assertSame('app.log', $service->safeName('..\\..\\storage\\app.log'));
        self::assertSame('app.log', $service->safeName('../../app.log'));
    }

    private function tempBase(): string
    {
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-log-viewer-' . bin2hex(random_bytes(6));
        mkdir($base, 0o777, true);

        return str_replace('\\', '/', ( realpath($base) ?: $base ) . DIRECTORY_SEPARATOR);
    }

    private function writeFile(string $path, string $content): void
    {
        $dir = dirname($path);
        if (!is_dir($dir)) {
            mkdir($dir, 0o777, true);
        }

        file_put_contents($path, $content);
    }
}

final class TestableLogViewerService extends LogViewerService
{
    public function __construct(
        private readonly ?string $testBasePath = null,
    ) {
    }

    public function parse(string $content): array
    {
        return $this->parseLogContent($content);
    }

    public function safeName(string $name): string
    {
        return $this->sanitizeLogFileName($name);
    }

    public function tail(string $file, int $lines): string
    {
        return $this->readLastLines($file, $lines);
    }

    protected function basePath(): ?string
    {
        return $this->testBasePath === null
            ? parent::basePath()
            : rtrim(str_replace('\\', '/', $this->testBasePath), '/') . '/';
    }
}
