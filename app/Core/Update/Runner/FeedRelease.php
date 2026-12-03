<?php

declare(strict_types = 1);

namespace Flute\Core\Update\Runner;

final class FeedRelease
{
    /** @param array<string, mixed> $sidecar the decoded `<archive>.sig.json` */
    public function __construct(
        public readonly string $version,
        public readonly string $channel,
        public readonly string $archivePath,
        public readonly array $sidecar,
    ) {
    }
}
