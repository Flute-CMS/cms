<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

use Flute\Core\Queue\Contracts\JobInterface;

final class FetchMapPicture implements JobInterface
{
    public const TIMEOUT = 90;

    public function handle(array $payload): void
    {
        $mod = $payload['mod'] ?? null;
        $id = $payload['id'] ?? null;
        $name = $payload['name'] ?? null;
        if (is_string($mod) && is_string($id) && is_string($name)) {
            MapPictures::download($mod, $id, $name);
        }
    }
}
