<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Requests racing on a new throttle key, before its bucket row exists: every one is answered and each real one costs a token.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ThrottlerRaceIntegrationTest extends IntegrationTestCase
{
    private const WORKERS = 4;

    private string $criterion = '';

    public function test_first_concurrent_looks_at_a_new_key_all_succeed(): void
    {
        $results = $this->race(simulated: true);

        self::assertSame(array_fill(0, self::WORKERS, 'ok:5'), $results, implode(' | ', $results));
        self::assertSame(5, $this->tokens());
    }

    public function test_first_concurrent_attempts_at_a_new_key_each_cost_a_token(): void
    {
        $results = $this->race(simulated: false);

        sort($results);
        self::assertSame(['ok:1', 'ok:2', 'ok:3', 'ok:4'], $results, implode(' | ', $results));
        self::assertSame(1, $this->tokens());
    }

    protected function tearDown(): void
    {
        if ($this->criterion !== '') {
            db()->delete('buckets', ['id' => $this->key()])->run();
        }

        parent::tearDown();
    }

    private function key(): string
    {
        return base64_encode(hash('sha256', "units\n12\n" . $this->criterion, true));
    }

    private function tokens(): ?int
    {
        $row = db()->select('tokens')->from('buckets')->where('id', $this->key())->run()->fetch();

        // 5 per 60 s: the row counts a token as 12 units.
        return is_array($row) ? intdiv((int) $row['tokens'], 12) : null;
    }

    /**
     * @return list<string> worker outputs
     */
    private function race(bool $simulated): array
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();
        $this->criterion = 'phpunit_throttle_' . bin2hex(random_bytes(6));

        $startAt = (string) ( microtime(true) + 1.5 );
        $worker = __DIR__ . '/Fixtures/throttler-race-worker.php';
        $procs = [];
        $pipes = [];

        for ($i = 0; $i < self::WORKERS; $i++) {
            $procs[$i] = proc_open(
                [PHP_BINARY, $worker, $startAt, $this->criterion, $simulated ? '1' : '0'],
                [1 => ['pipe', 'w'], 2 => ['pipe', 'w']],
                $pipes[$i],
            );
        }

        $out = [];
        foreach ($procs as $i => $proc) {
            $out[$i] = trim((string) stream_get_contents($pipes[$i][1]));
            $err = trim((string) stream_get_contents($pipes[$i][2]));
            proc_close($proc);
            if ($out[$i] === '') {
                $out[$i] = 'no output: ' . $err;
            }
        }

        return $out;
    }
}
