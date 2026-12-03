<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Flute\Core\Update\Exceptions\RestoreUnavailableException;
use Flute\Core\Update\Exceptions\UpdateInProgressException;
use Flute\Core\Update\Runner\FeedRelease;
use Flute\Core\Update\Runner\UpdateStarter;
use Flute\Tests\Support\FluteTestCase;
use FluteUpdateRunner;

final class UpdateStarterTest extends FluteTestCase
{
    private string $base;

    protected function setUp(): void
    {
        $this->base = sys_get_temp_dir() . '/flute-starter-' . bin2hex(random_bytes(6)) . '/';
        mkdir($this->base . 'storage/app/update', 0o775, true);
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->base));
    }

    public function test_start_writes_a_prepare_journal_that_keeps_only_the_token_hash(): void
    {
        $started = $this->starter()->start($this->release(), fromCli: false);

        $journal = FluteUpdateRunner::read($this->base);
        self::assertSame(['prepare', 'check'], [$journal['phase'], $journal['step']]);
        self::assertSame(hash('sha256', $started['token']), $journal['token_sha256']);
        self::assertStringNotContainsString($started['token'], (string) file_get_contents($this->journalFile()));
        self::assertSame(['archive' => '/feed/core.zip', 'sidecar' => ['format' => 2]], $journal['source']);
        self::assertMatchesRegularExpression(
            '/^[0-9a-f]{8}-[0-9a-f]{4}-4[0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/',
            $journal['id'],
        );
    }

    public function test_start_refuses_second_update(): void
    {
        $this->starter()->start($this->release(), fromCli: false);

        $this->expectException(UpdateInProgressException::class);
        $this->starter()->start($this->release(), fromCli: true);
    }

    public function test_start_cancels_abandoned_prepare(): void
    {
        $first = $this->starter()->start($this->release(), fromCli: false)['journal'];
        mkdir($this->base . 'storage/app/update/stage/' . $first['id'], 0o775, true);
        $this->age(3601, ['paths' => ['stage' => 'storage/app/update/stage/' . $first['id']]]);

        $second = $this->starter()->start($this->release(), fromCli: false)['journal'];

        self::assertNotSame($first['id'], $second['id']);
        self::assertDirectoryDoesNotExist($this->base . 'storage/app/update/stage/' . $first['id']);
    }

    public function test_a_recent_prepare_is_not_abandoned(): void
    {
        $this->starter()->start($this->release(), fromCli: false);
        $this->age(3500);

        $this->expectException(UpdateInProgressException::class);
        $this->starter()->start($this->release(), fromCli: false);
    }

    public function test_cancel_works_only_before_the_switch(): void
    {
        $this->starter()->start($this->release(), fromCli: false);
        $this->starter()->cancel();
        self::assertSame('cancelled', FluteUpdateRunner::read($this->base)['error']['code']);

        $this->starter()->start($this->release(), fromCli: false);
        $this->age(0, ['phase' => 'switch', 'step' => 'dirs']);

        $this->expectException(UpdateInProgressException::class);
        $this->starter()->cancel();
    }

    public function test_restore_needs_every_parked_dir_of_the_version(): void
    {
        $this->history('2.0.0', 'abcdef01-0000-4000-8000-000000000000');
        file_put_contents(
            $this->base . 'storage/app/update/releases/2.0.0.json',
            (string) json_encode([
                'owned' => ['dirs' => ['app/Core', 'vendor'], 'data' => []],
            ]),
        );
        mkdir($this->base . 'app/.Core.flute-2.0.0-abcdef01', 0o775, true);

        self::assertSame([], $this->starter()->available());

        mkdir($this->base . '.vendor.flute-2.0.0-abcdef01', 0o775, true);
        self::assertSame(['2.0.0'], $this->starter()->available());

        $journal = $this->starter()->restore('2.0.0', fromCli: false)['journal'];
        self::assertSame(['restore', 'switch', 'drain'], [$journal['mode'], $journal['phase'], $journal['step']]);
        self::assertSame('abcdef01-0000-4000-8000-000000000000', $journal['restore_id']);
        self::assertFileExists($this->base . $journal['paths']['runner'] . '/update-runner.php');
        self::assertFileExists($this->base . $journal['paths']['runner'] . '/update-switch.php');
    }

    public function test_restore_of_an_unknown_version_is_refused(): void
    {
        $this->expectException(RestoreUnavailableException::class);
        $this->starter()->restore('1.9.0', fromCli: false);
    }

    public function test_a_site_unpacked_from_an_archive_starts_from_its_shipped_manifest(): void
    {
        file_put_contents(
            $this->base . 'flute-release.json',
            (string) json_encode(['version' => '2.0.1', 'files' => []]),
        );

        $this->starter()->start($this->release(), fromCli: false);

        self::assertFileEquals(
            $this->base . 'flute-release.json',
            $this->base . 'storage/app/update/installed-release.json',
        );
    }

    public function test_a_shipped_manifest_of_another_version_is_not_adopted(): void
    {
        file_put_contents($this->base . 'flute-release.json', (string) json_encode(['version' => '1.9.0']));

        $this->starter()->start($this->release(), fromCli: false);

        self::assertFileDoesNotExist($this->base . 'storage/app/update/installed-release.json');
    }

    private function starter(): UpdateStarter
    {
        return new UpdateStarter($this->base, '2.0.1');
    }

    private function release(): FeedRelease
    {
        return new FeedRelease('2.0.2', 'stable', '/feed/core.zip', ['format' => 2]);
    }

    /** @param array<string, mixed> $set */
    private function age(int $seconds, array $set = []): void
    {
        $journal = [...( (array) FluteUpdateRunner::read($this->base) ), ...$set];
        $journal['heartbeat_at'] = time() - $seconds;
        file_put_contents($this->journalFile(), (string) json_encode($journal));
    }

    private function history(string $from, string $id): void
    {
        mkdir($this->base . 'storage/app/update/releases', 0o775, true);
        file_put_contents(
            $this->base . 'storage/app/update/history.json',
            (string) json_encode([
                ['id' => $id, 'mode' => 'update', 'from' => $from, 'to' => '2.0.1', 'at' => time()],
            ]),
        );
    }

    private function journalFile(): string
    {
        return $this->base . FluteUpdateRunner::JOURNAL;
    }
}
