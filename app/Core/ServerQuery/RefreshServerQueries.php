<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery;

use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Queue\Contracts\JobInterface;

final class RefreshServerQueries implements JobInterface
{
    public const TIMEOUT = 180;

    public function __construct(
        private readonly CachedServerQuery $query,
    ) {
    }

    public function handle(array $payload): void
    {
        $ids = array_map(intval(...), (array) ( $payload['ids'] ?? [] ));
        if ($ids === []) {
            return;
        }

        $servers = Server::query()->where('enabled', true)->where('id', 'IN', new Parameter($ids))->fetchAll();
        $this->query->refreshPending($servers);
    }
}
