<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\App;

use Flute\Tests\Support\IntegrationTestCase;

final class PublicEntrypointSmokeTest extends IntegrationTestCase
{
    /** @var resource|null */
    private $process = null;

    /** @var array<int, resource> */
    private array $pipes = [];

    private int $port;

    protected function tearDown(): void
    {
        $this->stopServer();
    }

    public function test_public_entrypoint_serves_offline_page_and_json_404(): void
    {
        $this->startServer();

        $offline = $this->request('/offline');
        self::assertSame(200, $offline['status']);
        self::assertStringContainsString('<!DOCTYPE html>', $offline['body']);
        self::assertStringNotContainsString('Fatal error', $offline['body']);

        $missing = $this->request('/missing-entrypoint-smoke', ['Accept: application/json']);
        self::assertSame(404, $missing['status']);
        self::assertJson($missing['body']);
        self::assertArrayHasKey('error', json_decode($missing['body'], true, 512, JSON_THROW_ON_ERROR));
    }

    private function startServer(): void
    {
        $lastError = '';
        for ($attempt = 0; $attempt < 5; $attempt++) {
            $this->port = random_int(20000, 45000);
            if ($this->tryStartServer()) {
                return;
            }

            $lastError = $this->readProcessError();
            $this->stopServer();
        }

        self::fail('PHP built-in server did not start in time. ' . $lastError);
    }

    private function tryStartServer(): bool
    {
        $root = self::projectPath();
        $command = [
            PHP_BINARY,
            '-d',
            'variables_order=EGPCS',
            '-S',
            "localhost:{$this->port}",
            '-t',
            self::projectPath('public'),
            self::projectPath('public/index.php'),
        ];

        $this->process = proc_open(
            $command,
            [
                0 => ['pipe', 'r'],
                1 => ['pipe', 'w'],
                2 => ['pipe', 'w'],
            ],
            $this->pipes,
            $root,
        );

        if (!is_resource($this->process)) {
            self::markTestSkipped('Unable to start PHP built-in server.');
        }

        $deadline = microtime(true) + 8;
        do {
            $connection = @fsockopen('localhost', $this->port, $errno, $errstr, 0.1);
            if (is_resource($connection)) {
                fclose($connection);

                return true;
            }

            usleep(100_000);
        } while (microtime(true) < $deadline);

        return false;
    }

    private function stopServer(): void
    {
        foreach ($this->pipes as $pipe) {
            if (is_resource($pipe)) {
                fclose($pipe);
            }
        }
        $this->pipes = [];

        if (is_resource($this->process)) {
            proc_terminate($this->process);
            proc_close($this->process);
        }

        $this->process = null;
    }

    private function readProcessError(): string
    {
        $pipe = $this->pipes[2] ?? null;
        if (!is_resource($pipe)) {
            return '';
        }

        stream_set_blocking($pipe, false);

        return trim((string) stream_get_contents($pipe));
    }

    /**
     * @param array<int,string> $headers
     * @return array{status:int,body:string}
     */
    private function request(string $path, array $headers = [], ?string $body = null): array
    {
        $context = stream_context_create([
            'http' => [
                'ignore_errors' => true,
                'method' => $body === null ? 'GET' : 'POST',
                'timeout' => 10,
                'header' => implode("\r\n", $headers),
                'content' => $body ?? '',
            ],
        ]);

        $body = file_get_contents("http://localhost:{$this->port}{$path}", false, $context);
        self::assertIsString($body);

        return [
            'status' => $this->statusCode($http_response_header ?? []),
            'body' => $body,
        ];
    }

    /**
     * @param array<int,string> $headers
     */
    private function statusCode(array $headers): int
    {
        $statusLine = $headers[0] ?? '';
        if (preg_match('/\s(\d{3})\s/', $statusLine, $matches) !== 1) {
            return 0;
        }

        return (int) $matches[1];
    }
}
