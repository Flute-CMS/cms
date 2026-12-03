<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Platform\Fixtures;

use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Queue\Contracts\JobInterface;

final class ReadsPlatformLinkJob implements JobInterface
{
    /** @var list<array{activated: bool, token: ?string}> */
    public static array $seen = [];

    public function handle(array $payload): void
    {
        $store = app(PlatformInstallationStore::class);
        self::$seen[] = ['activated' => $store->isActivated(), 'token' => $store->installationToken()];
        if (( $payload['sync'] ?? false ) === true) {
            $store->recordSync(null, null, null);
        }
    }
}
