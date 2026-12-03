<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Services;

use Flute\Core\App;
use Flute\Core\Update\Runner\LocalFeed;
use Flute\Core\Update\Runner\PlatformFeed;

class UpdateService
{
    private const CACHE_KEY = 'flute_updates';

    /**
     * Selected update channel: stable|early
     */
    protected string $channel = 'stable';

    public function setChannel(string $channel): void
    {
        $this->channel = in_array($channel, ['stable', 'early'], true) ? $channel : 'stable';
    }

    public function getChannel(): string
    {
        return $this->channel;
    }

    /**
     * The engine release waiting to install, from what the feed already knows: this is read on every admin render.
     * Modules and themes are in the update center's UpdateListQuery.
     *
     * @return array{cms?: array<string, mixed>}
     */
    public function getAvailableUpdates(): array
    {
        $offer = app(PlatformFeed::class)->known($this->channel);
        if ($offer !== null) {
            return ['cms' => [
                'version' => $offer['version'],
                'current_version' => App::VERSION,
                'release_date' => $offer['released_at'] ?? null,
                'size' => $offer['sidecar']['size'],
                'changelog_html' => markdown()->parse((string) ( $offer['changelog_md'] ?? '' )),
            ]];
        }

        $release = LocalFeed::configured(\BASE_PATH)->latestFor($this->channel, App::VERSION);

        return $release === null ? [] : ['cms' => ['version' => $release->version, 'current_version' => App::VERSION]];
    }

    /**
     * Last update check on this channel.
     *
     * @return array{at: int, ok: bool, error: ?string}|null
     */
    public function lastCheck(): ?array
    {
        $meta = cache()->get(self::CACHE_KEY . '_checked_' . $this->channel);

        if (!is_array($meta) || !is_int($meta['at'] ?? null)) {
            return null;
        }

        return [
            'at' => $meta['at'],
            'ok' => ( $meta['ok'] ?? false ) === true,
            'error' => is_string($meta['error'] ?? null) ? $meta['error'] : null,
        ];
    }

    public function rememberCheck(bool $ok, ?string $error = null): void
    {
        cache()->set(
            self::CACHE_KEY . '_checked_' . $this->channel,
            ['at' => time(), 'ok' => $ok, 'error' => $error === null ? null : mb_substr($error, 0, 200)],
            30 * 86400,
        );
    }
}
