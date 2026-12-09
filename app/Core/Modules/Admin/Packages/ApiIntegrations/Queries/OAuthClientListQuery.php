<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Queries;

use Cycle\ORM\Select;
use Flute\Admin\Packages\ApiIntegrations\Support\OAuthClientOptions;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\OAuthClient;

/**
 * Read model for OAuth clients: search, sort whitelist and pagination over {@see TableState}; never exposes the secret hash.
 */
final class OAuthClientListQuery
{
    private const SORT = [
        'name' => 'name',
        'clientId' => 'clientId',
        'createdAt' => 'createdAt',
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $total = $this->build($state)->count();

        $field = self::SORT[$state->sort() ?? ''] ?? 'createdAt';
        // Unsorted means newest first; TableState defaults the direction to ascending.
        $dir = $state->sort() !== null && $state->direction() === 'asc' ? 'ASC' : 'DESC';

        $clients = $this
            ->build($state)
            ->orderBy($field, $dir)
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        $rows = [];
        foreach ($clients as $client) {
            $rows[] = $this->toRow($client);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return Select<OAuthClient> */
    private function build(TableState $state): Select
    {
        $select = rep(OAuthClient::class)->select();

        $q = trim($state->search());
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $select->where(static function ($qb) use ($like): void {
                $qb->where('name', 'like', $like)->orWhere('clientId', 'like', $like);
            });
        }

        return $select;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(OAuthClient $client): array
    {
        $format = default_date_format();
        $labels = OAuthClientOptions::scopeOptions();

        return [
            'id' => $client->id,
            'name' => $client->name,
            'clientId' => $client->clientId,
            'type' => $client->isPublic()
                ? __('admin-api-integrations.oauth.type.public')
                : __('admin-api-integrations.oauth.type.confidential'),
            'scopes' => array_map(
                static fn(string $scope): string => $labels[$scope]['label'] ?? $scope,
                $client->scopes,
            ),
            'createdAt' => isset($client->createdAt) ? $client->createdAt->format($format) : '',
        ];
    }
}
