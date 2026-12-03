<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Update\Runner;

use Flute\Core\Update\Runner\LocalFeed;
use Flute\Tests\Support\FluteTestCase;

final class LocalFeedTest extends FluteTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        $this->dir = sys_get_temp_dir() . '/flute-feed-' . bin2hex(random_bytes(6));
        mkdir($this->dir);
        $releases = [];
        foreach ([
            '2.0.1' => 'stable',
            '2.0.10' => 'stable',
            '2.1.0-beta.1' => 'beta',
            '2.0.2' => 'stable',
        ] as $v => $ch) {
            file_put_contents($this->dir . "/{$v}.sig.json", json_encode(['version' => $v]));
            $releases[] = ['version' => $v, 'channel' => $ch, 'archive' => "{$v}.zip", 'sidecar' => "{$v}.sig.json"];
        }
        $releases[] = ['version' => '9.9.9', 'channel' => 'stable', 'archive' => 'x.zip', 'sidecar' => 'missing.json'];
        $releases[] = [
            'version' => 'latest',
            'channel' => 'stable',
            'archive' => 'x.zip',
            'sidecar' => '2.0.1.sig.json',
        ];
        file_put_contents($this->dir . '/feed.json', json_encode(['releases' => $releases]));
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->dir));
    }

    public function test_feed_picks_newest_allowed_by_channel(): void
    {
        $feed = new LocalFeed($this->dir . '/feed.json');

        $stable = $feed->latest('stable', '2.0.0');
        self::assertSame('2.0.10', $stable?->version, 'semver order, not string order');
        self::assertSame($this->dir . '/2.0.10.zip', $stable->archivePath);
        self::assertSame(['version' => '2.0.10'], $stable->sidecar);
        self::assertSame('2.1.0-beta.1', $feed->latest('beta', '2.0.0')?->version, 'beta sees stable too');
        self::assertNull($feed->latest('stable', '2.0.10'));
    }

    public function test_find_by_version_and_missing_feed(): void
    {
        self::assertSame('2.0.2', ( new LocalFeed($this->dir . '/feed.json') )->find('2.0.2')?->version);
        self::assertNull(( new LocalFeed($this->dir . '/feed.json') )->find('9.9.9'), 'its sidecar is missing');
        self::assertNull(( new LocalFeed($this->dir . '/none.json') )->latest('stable', '2.0.0'));
    }
}
