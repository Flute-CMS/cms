<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Flute\Tests\Support\FluteTestCase;

final class UpdateEndpointTest extends FluteTestCase
{
    private const TOKEN = 'a3f1c2d4e5b6a7980a1b2c3d4e5f60718293a4b5c6d7e8f90a1b2c3d4e5f6071';

    private string $base;

    /** @var resource|null */
    private $server = null;

    private int $port = 0;

    protected function setUp(): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open is not available.');
        }

        $this->base = sys_get_temp_dir() . '/flute-endpoint-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'public', 0o775, true);
        mkdir($this->base . 'bootstrap', 0o775, true);
        mkdir($this->base . 'storage/app/update', 0o775, true);
        copy(self::projectPath('public/update.php'), $this->base . 'public/update.php');
        copy(self::projectPath('bootstrap/update-runner.php'), $this->base . 'bootstrap/update-runner.php');

        // A random port can belong to another worker's server, which answers for its own journal.
        $probe = stream_socket_server('tcp://127.0.0.1:0');
        self::assertIsResource($probe);
        $this->port = (int) substr((string) strrchr((string) stream_socket_get_name($probe, false), ':'), 1);
        fclose($probe);
        $this->server = proc_open(
            [\PHP_BINARY, '-S', '127.0.0.1:' . $this->port, '-t', $this->base . 'public'],
            [1 => ['file', '/dev/null', 'w'], 2 => ['file', '/dev/null', 'w']],
            $pipes,
        );
        for ($i = 0; $i < 50 && @fsockopen('127.0.0.1', $this->port) === false; $i++) {
            usleep(50_000);
        }
    }

    protected function tearDown(): void
    {
        if (is_resource($this->server)) {
            proc_terminate($this->server);
            proc_close($this->server);
        }
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_no_journal_is_not_found(): void
    {
        self::assertSame(404, $this->request('GET', self::TOKEN)[0]);
    }

    public function test_endpoint_rejects_wrong_token(): void
    {
        $this->journal(['phase' => 'switch', 'step' => 'dirs']);

        self::assertSame(404, $this->request('GET', str_repeat('0', 64))[0]);
        self::assertSame(404, $this->request('POST', '')[0]);
    }

    public function test_token_in_query_string_is_ignored(): void
    {
        $this->journal(['phase' => 'switch', 'step' => 'dirs']);

        self::assertSame(404, $this->request('GET', '', '?token=' . self::TOKEN)[0]);
    }

    public function test_status_carries_progress_without_secrets(): void
    {
        $this->journal(['phase' => 'migrate', 'step' => 'config', 'started_at' => time() - 60]);

        [$status, $body] = $this->request('GET', self::TOKEN);

        self::assertSame(200, $status);
        self::assertSame(['migrate', 'config'], [$body['phase'], $body['step']]);
        self::assertSame(14, $body['done']);
        self::assertSame(19, $body['total']);
        self::assertGreaterThan(0, $body['eta']);
        self::assertArrayNotHasKey('token_sha256', $body);
        self::assertArrayNotHasKey('paths', $body);
    }

    public function test_steps_before_the_switch_are_left_to_the_admin_page(): void
    {
        $this->journal(['phase' => 'prepare', 'step' => 'fetch']);

        [$status, $body] = $this->request('POST', self::TOKEN);

        self::assertSame(409, $status);
        self::assertSame('fetch', $body['step']);
        self::assertSame('fetch', json_decode((string) file_get_contents($this->journalFile()), true)['step']);
    }

    public function test_a_stuck_rollback_is_retried_from_the_page(): void
    {
        copy(self::projectPath('bootstrap/update-switch.php'), $this->base . 'bootstrap/update-switch.php');
        $this->journal(['phase' => 'stuck', 'step' => 'close', 'heartbeat_at' => time()]);

        self::assertSame('stuck', $this->request('GET', self::TOKEN)[1]['phase'], 'watching retries nothing');
        [$status, $body] = $this->request('POST', self::TOKEN);

        self::assertSame(200, $status);
        self::assertSame('failed', $body['phase'], 'the rollback went through: the site is open again');
        self::assertContains('rollback_retried', array_column($body['log'], 'code'));
    }

    /** @param array<string, mixed> $set */
    private function journal(array $set): void
    {
        file_put_contents(
            $this->journalFile(),
            (string) json_encode([
                'format' => 1,
                'id' => 'e1',
                'mode' => 'update',
                'from' => '2.0.0',
                'to' => '2.0.1',
                'from_cli' => true,
                'skip_dump' => true,
                'token_sha256' => hash('sha256', self::TOKEN),
                'paths' => ['stage' => 'storage/app/update/stage/e1'],
                'log' => [],
                ...$set,
            ]),
        );
    }

    /** @return array{int, array<string, mixed>} */
    private function request(string $method, string $token, string $query = ''): array
    {
        $context = stream_context_create(['http' => [
            'method' => $method,
            'header' => $token === '' ? '' : 'X-Flute-Update-Token: ' . $token,
            'ignore_errors' => true,
            'timeout' => 5,
        ]]);
        $body = (string) @file_get_contents(
            'http://127.0.0.1:' . $this->port . '/update.php' . $query,
            false,
            $context,
        );
        preg_match('#^HTTP/\S+ (\d{3})#', $http_response_header[0] ?? '', $match);

        return [(int) ( $match[1] ?? 0 ), (array) json_decode($body, true)];
    }

    private function journalFile(): string
    {
        return $this->base . 'storage/app/update/journal.json';
    }
}
