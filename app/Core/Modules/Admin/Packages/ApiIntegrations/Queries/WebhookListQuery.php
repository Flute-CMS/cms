<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\ApiIntegrations\Queries;

use Cycle\ORM\Select;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\WebhookSubscription;
use Flute\Core\Webhooks\WebhookEvents;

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
        // Unsorted means newest first; TableState defaults the direction to ascending.
        $dir = $state->sort() !== null && $state->direction() === 'asc' ? 'ASC' : 'DESC';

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
        return [
            'id' => $sub->id,
            'url' => $sub->url,
            'events' => array_map(static fn(string $event): array => (
                $event === WebhookEvents::ANY
                    ? ['label' => __('admin-api-integrations.webhooks.events.all')]
                    : ['label' => WebhookEvents::label($event), 'tooltip' => $event]
            ), $sub->events),
            'active' => $sub->active,
            'format' => $sub->format,
            'failureCount' => $sub->failureCount,
            'lastStatus' => $sub->lastStatus !== null ? (string) $sub->lastStatus : '',
            'lastError' => (string) $sub->lastError,
            'createdAt' => isset($sub->createdAt) ? $sub->createdAt->format(default_date_format(true)) : '',
        ];
    }
}
