<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\App;

use Flute\Tests\Support\IntegrationTestCase;

/**
 * Once installed, the installer routes are never registered: every GET into the wizard is 404.
 * Real HTTP via the PHP built-in server against public/index.php.
 */
final class InstallerReentryGuardIntegrationTest extends IntegrationTestCase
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

    public function test_installer_welcome_entry_is_unreachable_when_already_installed(): void
    {
        $this->startServer();

        // Not registered once installed, so the welcome route is a 404, not a redirect.
        $welcome = $this->request('/install');
        self::assertSame(404, $welcome['status'], $welcome['body']);

        // The installer welcome wizard is NOT rendered and no fatal occurred.
        self::assertStringNotContainsString('installer-welcome', $welcome['body']);
        self::assertStringNotContainsString('installer::page', $welcome['body']);
        self::assertStringNotContainsString('Fatal error', $welcome['body']);

        // Control: home answers 200, so the 404 above is the absent route, not a broken app.
        $home = $this->request('/');
        self::assertSame(200, $home['status'], $home['body']);
    }

    public function test_installer_step_routes_are_unreachable_when_already_installed(): void
    {
        $this->startServer();

        // Other wizard routes share the guarded boot path: absent too, never a fatal or markup.
        foreach (['/install/check', '/install/run/finish'] as $path) {
            $response = $this->request($path);
            self::assertSame(404, $response['status'], $path . ' => ' . $response['body']);
            self::assertStringNotContainsString('Fatal error', $response['body']);
            self::assertStringNotContainsString('installer-welcome', $response['body']);
        }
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
            // The routes are under test, not the host's JIT: a CI runner turns tracing JIT on for this SAPI.
            '-d',
            'opcache.jit=disable',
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
     * GET without following redirects, so a 302 and its Location header are observable.
     *
     * @return array{status:int,location:?string,body:string}
     */
    private function request(string $path): array
    {
        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'follow_location' => 0,
                'ignore_errors' => true,
                'timeout' => 10,
            ],
        ]);

        $body = @file_get_contents("http://localhost:{$this->port}{$path}", false, $context);
        if ($body === false) {
            // Without the server's own words a dropped connection says nothing about its cause.
            $error = error_get_last()['message'] ?? 'no error recorded';
            $status = [];
            // A server that died is still being reaped when its dropped connection is noticed.
            for ($wait = 0; $wait < 20 && is_resource($this->process); $wait++) {
                $status = proc_get_status($this->process);
                if (!$status['running']) {
                    break;
                }

                usleep(100_000);
            }

            self::fail(sprintf(
                'No HTTP response for %s on port %d (%s; server running: %s, exit code: %s, signal: %s; opcache.jit of this PHP: %s). Server output: %s',
                $path,
                $this->port,
                $error,
                var_export($status['running'] ?? null, true),
                var_export($status['exitcode'] ?? null, true),
                var_export($status['termsig'] ?? null, true),
                var_export(ini_get('opcache.jit'), true),
                $this->readProcessError() ?: '(none)',
            ));
        }

        $headers = $http_response_header ?? [];

        return [
            'status' => $this->statusCode($headers),
            'location' => $this->locationHeader($headers),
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

    /**
     * @param array<int,string> $headers
     */
    private function locationHeader(array $headers): ?string
    {
        foreach ($headers as $header) {
            if (preg_match('/^Location:\s*(.+)$/i', $header, $matches) === 1) {
                return trim($matches[1]);
            }
        }

        return null;
    }
}
