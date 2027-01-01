<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Flute\Core\Runtime\UpdateGate;
use Flute\Tests\Support\FluteTestCase;
use FluteUpdateRunner;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

// The runner stops at the switch in a process that has loaded the app, as any other test here has.
#[RunTestsInSeparateProcesses]
final class UpdateJournalTest extends FluteTestCase
{
    private string $base;

    /** @var list<string> */
    private array $calls = [];

    protected function setUp(): void
    {
        require_once self::projectPath('bootstrap/update-runner.php');
        $this->base = sys_get_temp_dir() . '/flute-journal-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'storage/app/update', 0o775, true);
        $this->calls = [];
    }

    protected function tearDown(): void
    {
        FluteUpdateRunner::release($this->base);
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_write_is_atomic_and_readable(): void
    {
        $journal = ['format' => 1, 'id' => 'a1', 'phase' => 'prepare', 'step' => 'check', 'log' => []];

        FluteUpdateRunner::write($this->base, $journal);

        $read = FluteUpdateRunner::read($this->base);
        self::assertIsInt($read['heartbeat_at'] ?? null);
        unset($read['heartbeat_at']);
        self::assertSame($journal, $read);
        self::assertSame([], glob($this->base . 'storage/app/update/*.tmp') ?: []);
    }

    public function test_fixture_v1_parses(): void
    {
        copy(self::projectPath('tests/Fixtures/update-journal-v1.json'), $this->base . FluteUpdateRunner::JOURNAL);

        $journal = FluteUpdateRunner::read($this->base);

        self::assertSame(
            [
                'format',
                'id',
                'from',
                'to',
                'mode',
                'phase',
                'step',
                'attempt',
                'started_at',
                'heartbeat_at',
                'holder',
                'token_sha256',
                'from_cli',
                'skip_dump',
                'drain_until',
                'maintenance_since',
                'rollback_since',
                'not_before',
                'paths',
                'dirs',
                'files_new',
                'tree_cursor',
                'migrations_applied',
                'db_dump',
                'local_changes',
                'error',
                'log',
            ],
            array_keys($journal ?? []),
        );
        self::assertSame(['stage', 'archive', 'runner'], array_keys($journal['paths']));
        self::assertSame(['file', 'tables', 'index', 'lastKey', 'done'], array_keys($journal['db_dump']));
        self::assertSame(['code', 'message'], array_keys($journal['error']));
        self::assertTrue(FluteUpdateRunner::isApplying($this->base));
        self::assertTrue(UpdateGate::isApplying($this->base));
    }

    public function test_unknown_format_is_not_applying_but_visible(): void
    {
        file_put_contents($this->base . FluteUpdateRunner::JOURNAL, '{"format": 2, "phase": "switch"}');

        self::assertSame(['format' => 2, 'phase' => 'unknown'], FluteUpdateRunner::read($this->base));
        self::assertFalse(FluteUpdateRunner::isApplying($this->base));
        self::assertFalse(UpdateGate::isApplying($this->base));
    }

    public function test_second_acquire_fails_while_first_holds(): void
    {
        if (!function_exists('proc_open')) {
            self::markTestSkipped('proc_open is disabled');
        }

        self::assertTrue(FluteUpdateRunner::acquire($this->base));

        $code = sprintf(
            'require %s; echo FluteUpdateRunner::acquire(%s) ? "held" : "busy";',
            var_export(self::projectPath('bootstrap/update-runner.php'), true),
            var_export($this->base, true),
        );
        self::assertSame('busy', $this->php($code));

        FluteUpdateRunner::release($this->base);
        self::assertSame('held', $this->php($code));
    }

    public function test_gate_and_runner_agree(): void
    {
        self::assertSame(FluteUpdateRunner::APPLYING, UpdateGate::APPLYING);
        self::assertSame(FluteUpdateRunner::HOLDING, UpdateGate::HOLDING);
        self::assertSame(FluteUpdateRunner::JOURNAL, UpdateGate::JOURNAL);
    }

    public function test_tick_stops_at_applying_phase_when_app_was_loaded_before(): void
    {
        require_once self::projectPath('bootstrap/update-runner.php');
        class_alias(UpdateJournalTestApp::class, 'Flute\Core\App');
        $this->journal(['phase' => 'prepare', 'step' => 'runner']);

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $this->recorder());

        self::assertSame(['switch', 'drain'], [$journal['phase'], $journal['step']]);
        self::assertSame(['prepare:runner'], $this->calls);
        self::assertIsInt($journal['maintenance_since']);
    }

    public function test_app_booted_at_switch_dump_leaves_the_renames_to_a_new_process(): void
    {
        $this->journal(['phase' => 'switch', 'step' => 'dump']);
        $code = sprintf(
            'require %s; $calls = []; $rec = function ($p, $s, $j) use (&$calls) { $calls[] = "$p:$s"; '
            . 'if (!class_exists("Flute\\\\Core\\\\App", false)) { class_alias(get_class(new class {}), "Flute\\\\Core\\\\App"); } '
            . 'return $j; }; $j = FluteUpdateRunner::tick(%s, 5.0, $rec, $rec); echo json_encode([$j["phase"], $j["step"], $calls]);',
            var_export(self::projectPath('bootstrap/update-runner.php'), true),
            var_export($this->base, true),
        );

        self::assertSame(['switch', 'dirs', ['switch:dump']], json_decode($this->php($code), true));
    }

    public function test_step_failing_three_times_moves_to_rollback(): void
    {
        $this->journalRaw([
            'phase' => 'migrate',
            'step' => 'migrations',
            'attempt' => 3,
            'holder' => 'dead-1',
            'heartbeat_at' => time() - 120,
            'migrations_applied' => [],
        ]);

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $this->recorder());

        self::assertSame('failed', $journal['phase']);
        self::assertSame('attempts', $journal['error']['code']);
        self::assertNotContains('migrate:migrations', $this->calls);
        self::assertSame(
            [
                'rollback:dirs',
                'rollback:files',
                'rollback:trees',
                'rollback:data',
                'rollback:opcache',
                'rollback:close',
            ],
            $this->calls,
        );
    }

    public function test_fresh_holder_is_left_alone(): void
    {
        $this->journalRaw(['phase' => 'migrate', 'step' => 'config', 'holder' => 'other-1', 'heartbeat_at' => time()]);

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $this->recorder());

        self::assertSame(['migrate', 'config'], [$journal['phase'], $journal['step']]);
        self::assertSame([], $this->calls);
    }

    public function test_failing_app_step_in_rollback_is_skipped_with_schema_left_expanded(): void
    {
        $this->journal(['phase' => 'rollback', 'step' => 'migrations', 'migrations_applied' => ['0_default_x']]);
        $appSteps = static function (): array {
            throw new RuntimeException('app_broken: the new code does not boot');
        };

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $appSteps, $this->recorder());

        self::assertSame('failed', $journal['phase']);
        self::assertContains('schema_left_expanded', array_column($journal['log'], 'code'));
        self::assertSame('rollback:dirs', $this->calls[0]);
    }

    public function test_rollback_migrations_skipped_without_booting_when_none_applied(): void
    {
        $this->journal(['phase' => 'rollback', 'step' => 'migrations', 'migrations_applied' => []]);
        $appSteps = static function (): array {
            throw new RuntimeException('must not boot');
        };

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $appSteps, $this->recorder());

        self::assertSame('failed', $journal['phase']);
        self::assertNotContains('schema_left_expanded', array_column($journal['log'] ?? [], 'code'));
        self::assertNotContains('rollback:migrations', $this->calls);
    }

    public function test_rollback_over_600s_becomes_stuck(): void
    {
        $this->journal(['phase' => 'rollback', 'step' => 'dirs', 'rollback_since' => time() - 601]);

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $this->recorder());

        self::assertSame('stuck', $journal['phase']);
        self::assertSame([], $this->calls);
        self::assertTrue(FluteUpdateRunner::isApplying($this->base), 'a stuck update keeps the site in maintenance');
    }

    public function test_maintenance_over_600s_rolls_back(): void
    {
        $this->journal(['phase' => 'verify', 'step' => 'smoke', 'maintenance_since' => time() - 601]);

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $this->recorder());

        self::assertSame('failed', $journal['phase']);
        self::assertSame('maintenance_timeout', $journal['error']['code']);
        self::assertNotContains('verify:smoke', $this->calls);
    }

    public function test_runner_step_failing_in_rollback_ends_stuck(): void
    {
        $this->journal(['phase' => 'rollback', 'step' => 'dirs', 'rollback_since' => time()]);
        $runnerSteps = static function (): array {
            throw new RuntimeException('rename_failed: app/Core');
        };

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $runnerSteps);

        self::assertSame('stuck', $journal['phase']);
        self::assertSame('rename_failed', $journal['rollback_error']['code']);
    }

    public function test_a_retried_rollback_resumes_from_the_step_that_failed(): void
    {
        $this->journal([
            'phase' => 'stuck',
            'step' => 'files',
            'rollback_since' => time() - 3600,
            'rollback_error' => ['code' => 'rename_failed', 'message' => 'app/Core'],
        ]);

        self::assertTrue(FluteUpdateRunner::retryRollback($this->base));
        $journal = FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $this->recorder());

        self::assertSame('failed', $journal['phase']);
        self::assertSame('rollback:files', $this->calls[0] ?? null);
        self::assertNotContains('rollback:dirs', $this->calls);
        self::assertArrayNotHasKey('rollback_error', $journal);
    }

    public function test_only_a_stuck_update_is_retried(): void
    {
        $this->journal(['phase' => 'rollback', 'step' => 'dirs', 'rollback_since' => time()]);

        self::assertFalse(FluteUpdateRunner::retryRollback($this->base));
        self::assertSame('rollback', FluteUpdateRunner::read($this->base)['phase'] ?? null);
    }

    public function test_the_estimate_holds_while_a_step_runs(): void
    {
        $journal = ['mode' => 'update', 'phase' => 'switch', 'step' => 'drain'];
        $now = FluteUpdateRunner::status([...$journal, 'started_at' => time() - 100, 'step_since' => time() - 40]);
        $later = FluteUpdateRunner::status([...$journal, 'started_at' => time() - 1100, 'step_since' => time() - 1040]);

        self::assertGreaterThan(0, $now['done']);
        self::assertSame((int) ceil(( 60 / $now['done'] ) * ( $now['total'] - $now['done'] )), $now['eta']);
        self::assertSame($now['eta'], $later['eta']);
    }

    public function test_failure_in_prepare_fails_and_drops_the_stage(): void
    {
        mkdir($this->base . 'storage/app/update/stage/u1/app', 0o775, true);
        $this->journal(['id' => 'u1', 'phase' => 'prepare', 'step' => 'extract']);
        $appSteps = static function (): array {
            throw new RuntimeException('zip_slip: ../etc/passwd');
        };

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $appSteps, $this->recorder());

        self::assertSame(['failed', 'zip_slip'], [$journal['phase'], $journal['error']['code']]);
        self::assertDirectoryDoesNotExist($this->base . 'storage/app/update/stage/u1');
    }

    public function test_step_may_fail_the_update_keeping_its_findings(): void
    {
        mkdir($this->base . 'storage/app/update/stage/u1/app', 0o775, true);
        $this->journal(['id' => 'u1', 'phase' => 'prepare', 'step' => 'check']);
        $appSteps = static fn(string $phase, string $step, array $journal): array => [
            'phase' => 'failed',
            'error' => ['code' => 'php_version', 'message' => ''],
            'preflight' => [['code' => 'php_version']],
        ] + $journal;

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $appSteps, $this->recorder());

        self::assertSame(['failed', 'php_version'], [$journal['phase'], $journal['error']['code']]);
        self::assertSame([['code' => 'php_version']], FluteUpdateRunner::read($this->base)['preflight']);
        self::assertDirectoryDoesNotExist($this->base . 'storage/app/update/stage/u1');
    }

    public function test_update_walks_every_step_in_order(): void
    {
        $this->journal(['phase' => 'prepare', 'step' => 'check', 'from_cli' => false]);

        $journal = [];
        for ($i = 0; $i < 10; $i++) {
            $journal = FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $this->recorder());
        }

        self::assertSame('done', $journal['phase']);
        self::assertSame(
            [
                'prepare:check',
                'prepare:fetch',
                'prepare:verify',
                'prepare:extract',
                'prepare:hashes',
                'prepare:modified',
                'prepare:runner',
                'switch:drain',
                'switch:dump',
                'switch:dirs',
                'switch:files',
                'switch:trees',
                'switch:data',
                'switch:seed',
                'switch:opcache',
                'migrate:config',
                'migrate:site_copies',
                'migrate:migrations',
                'verify:smoke',
                'finish:finish',
            ],
            $this->calls,
        );
    }

    public function test_cli_update_dumps_in_backup_not_in_switch(): void
    {
        $this->journal(['phase' => 'prepare', 'step' => 'runner', 'from_cli' => true]);

        FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $this->recorder());

        self::assertSame(
            ['prepare:runner', 'backup:dump', 'switch:drain', 'switch:dirs'],
            array_slice($this->calls, 0, 4),
        );
    }

    public function test_step_asking_for_more_runs_again_and_waiting_ends_the_turn(): void
    {
        $this->journal(['phase' => 'migrate', 'step' => 'migrations', 'left' => 2]);
        $appSteps = function (string $phase, string $step, array $journal): array {
            $this->calls[] = $phase . ':' . $step;
            if ($step === 'migrations' && $journal['left'] > 0) {
                $journal['left']--;
                $journal['next'] = 'more';
            }

            return $journal;
        };

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $appSteps, $this->recorder());

        self::assertSame(['migrate:migrations', 'migrate:migrations', 'migrate:migrations'], $this->calls);
        self::assertSame(['verify', 'smoke'], [$journal['phase'], $journal['step']], 'verify runs in a new process');
        self::assertArrayNotHasKey('next', $journal);

        $this->journal(['phase' => 'switch', 'step' => 'drain']);
        $runnerSteps = function (string $phase, string $step, array $journal): array {
            $this->calls[] = $phase . ':' . $step;
            $journal['next'] = 'wait';

            return $journal;
        };
        $this->calls = [];
        $journal = FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $runnerSteps);

        self::assertSame(['switch:drain'], $this->calls);
        self::assertSame('drain', $journal['step']);
    }

    public function test_journal_without_optional_keys_still_runs(): void
    {
        file_put_contents($this->base . FluteUpdateRunner::JOURNAL, json_encode([
            'format' => 1,
            'id' => 'old',
            'phase' => 'switch',
            'step' => 'opcache',
        ]));

        $journal = FluteUpdateRunner::tick($this->base, 5.0, $this->recorder(), $this->recorder());

        self::assertSame(['migrate', 'config'], [$journal['phase'], $journal['step']]);
        self::assertSame(['switch:opcache'], $this->calls);
    }

    public function test_http_entry_answers_before_the_step(): void
    {
        mkdir($this->base . 'public', 0o775, true);
        file_put_contents($this->base . 'public/maintenance.html', '<p>updating</p>');
        $this->journal(['phase' => 'migrate', 'step' => 'config']);

        $code = sprintf(
            'require %s; register_shutdown_function(function () { echo "|", http_response_code(); }); '
            . 'echo FluteUpdateRunner::enterHttp(%s) ? "|answered" : "|passed";',
            var_export(self::projectPath('bootstrap/update-runner.php'), true),
            var_export($this->base, true),
        );

        self::assertSame('<p>updating</p>|answered|503', $this->php($code));
        $journal = FluteUpdateRunner::read($this->base);
        self::assertSame('app_missing', $journal['error']['code'], 'the step ran after the answer and failed');
    }

    public function test_a_worker_that_waited_out_the_update_sends_the_visitor_to_a_fresh_one(): void
    {
        $this->journal(['phase' => 'done', 'step' => null]);
        $_SERVER['REQUEST_URI'] = '/shop?page=2';
        $GLOBALS['worker_epoch_test'] = ['file' => $this->base . 'epoch', 'calls' => 0, 'bumpAt' => 0];
        require_once self::projectPath('tests/Unit/Core/Runtime/Fixtures/frankenphp_handle_request.php');

        FluteUpdateRunner::enterWorker($this->base);

        self::assertSame(307, http_response_code());
        self::assertSame([''], $GLOBALS['worker_epoch_test']['out']);
    }

    public function test_cli_refuses_other_commands_with_75(): void
    {
        $this->journal(['phase' => 'switch', 'step' => 'drain']);
        $code = sprintf(
            'require %s; echo FluteUpdateRunner::enterCli(%s, ["flute", %s]);',
            var_export(self::projectPath('bootstrap/update-runner.php'), true),
            var_export($this->base, true),
            '%s',
        );

        self::assertSame('75', $this->php(sprintf($code, '"cache:clear"'), quiet: false));

        $this->journal(['phase' => 'stuck', 'step' => 'dirs']);
        self::assertSame('2', $this->php(sprintf($code, '"update:core"'), quiet: false), 'update:core is let in');

        FluteUpdateRunner::write($this->base, ['format' => 1, 'phase' => 'done']);
        self::assertNull(FluteUpdateRunner::enterCli($this->base, ['flute', 'cache:clear']));
    }

    public function test_cron_retries_a_stuck_rollback_once_its_pause_is_over(): void
    {
        $code = sprintf(
            'require %s; echo FluteUpdateRunner::enterCli(%s, ["flute", "cron:run"]);',
            var_export(self::projectPath('bootstrap/update-runner.php'), true),
            var_export($this->base, true),
        );
        $phase = fn(): mixed => FluteUpdateRunner::read($this->base)['phase'] ?? null;

        $this->journalRaw(['phase' => 'stuck', 'step' => 'close', 'heartbeat_at' => time() - 60]);
        self::assertSame('2', $this->php($code, quiet: false));
        self::assertSame('stuck', $phase());

        $this->journalRaw(['phase' => 'stuck', 'step' => 'close', 'heartbeat_at' => time() - 301]);
        self::assertSame('0', $this->php($code, quiet: false));
        self::assertSame('failed', $phase());
    }

    public function test_cron_leaves_the_opcache_of_a_web_update_to_a_web_request(): void
    {
        $steps = static fn(string $phase, string $step, array $journal): array => $journal;
        $phase = fn(array $fields): string => $this->tickFromConsole([
            'phase' => 'switch',
            'step' => 'opcache',
            ...$fields,
        ], $steps);

        self::assertSame('switch', $phase(['step_since' => time() - 30]));
        self::assertSame('migrate', $phase(['step_since' => time() - 61]), 'nobody visits the site');
        self::assertSame(
            'migrate',
            $phase(['step_since' => time(), 'from_cli' => true]),
            'the update runs in this console',
        );

        $this->journal(['phase' => 'switch', 'step' => 'opcache', 'step_since' => time()]);
        self::assertSame('migrate', FluteUpdateRunner::tick($this->base, runnerSteps: $steps)['phase'] ?? null);
    }

    /** @param array<string, mixed> $fields */
    private function tickFromConsole(array $fields, callable $steps): string
    {
        $this->journal($fields);
        $console = new \ReflectionProperty(FluteUpdateRunner::class, 'console');
        $console->setValue(null, true);

        try {
            return (string) ( FluteUpdateRunner::tick($this->base, runnerSteps: $steps)['phase'] ?? '' );
        } finally {
            $console->setValue(null, false);
        }
    }

    /** @param array<string, mixed> $fields */
    private function journal(array $fields): void
    {
        FluteUpdateRunner::write($this->base, [
            'format' => 1,
            'id' => 'u1',
            'mode' => 'update',
            'attempt' => 0,
            'holder' => null,
            ...$fields,
        ]);
    }

    /** @param array<string, mixed> $fields */
    private function journalRaw(array $fields): void
    {
        file_put_contents($this->base . FluteUpdateRunner::JOURNAL, json_encode([
            'format' => 1,
            'id' => 'u1',
            'mode' => 'update',
            'attempt' => 0,
            'holder' => null,
            ...$fields,
        ]));
    }

    private function recorder(): \Closure
    {
        return function (string $phase, string $step, array $journal): array {
            $this->calls[] = $phase . ':' . $step;

            return $journal;
        };
    }

    private function php(string $code, bool $quiet = true): string
    {
        $process = proc_open([PHP_BINARY, '-r', $code], [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes);
        self::assertIsResource($process);
        $out = (string) stream_get_contents($pipes[1]);
        $err = (string) stream_get_contents($pipes[2]);
        proc_close($process);
        if ($quiet) {
            self::assertSame('', trim($err), $err);
        }

        return $out;
    }
}

final class UpdateJournalTestApp
{
}
