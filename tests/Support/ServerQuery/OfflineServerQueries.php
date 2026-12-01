<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\ServerQuery;

use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\ServerQuery\ServerQueryService;

/** Stands in for the network: every server answers offline, no host is resolved. */
final class OfflineServerQueries extends ServerQueryService
{
    public function queryBatch(array $servers, ?int $timeout = null): array
    {
        $results = [];
        foreach ($servers as $server) {
            $results[(int) $server->id] = new QueryResult();
        }

        return $results;
    }

    public function lookUp(array $servers): array
    {
        return [];
    }
}
