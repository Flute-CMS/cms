<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Queries;

use Cycle\ORM\Select;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\WebhookSubscription;

/**
 * Read model for webhooks: search, sort whitelist and pagination; never exposes the encrypted signing secret.
 */
final class WebhookListQuery
{
    private const SORT = [
        'url' => 'url',
        'active' => 'active',
        'failureCount' => 'failureCount',
        'createdAt' => 'createdAt',
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $total = $this->build($state)->count();

        $field = self::SORT[$state->sort() ?? ''] ?? 'createdAt';
        $dir = strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

        $subs = $this
            ->build($state)
            ->orderBy($field, $dir)
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        $rows = [];
        foreach ($subs as $sub) {
            $rows[] = $this->toRow($sub);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return Select<WebhookSubscription> */
    private function build(TableState $state): Select
    {
        $select = rep(WebhookSubscription::class)->select();

        $q = trim($state->search());
        if ($q !== '') {
            $select->where('url', 'like', '%' . addcslashes($q, '%_\\') . '%');
        }

        return $select;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(WebhookSubscription $sub): array
    {
        $format = default_date_format();

        return [
            'id' => $sub->id,
            'url' => $sub->url,
            'events' => $sub->events,
            'active' => $sub->active,
            'failureCount' => $sub->failureCount,
            'lastStatus' => $sub->lastStatus !== null ? (string) $sub->lastStatus : '',
            'createdAt' => isset($sub->createdAt) ? $sub->createdAt->format($format) : '',
        ];
    }
}
