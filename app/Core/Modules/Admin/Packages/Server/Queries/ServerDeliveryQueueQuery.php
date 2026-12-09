<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Queries;

use Cycle\Database\Injection\Parameter;
use Cycle\ORM\Select;
use DateTimeImmutable;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\CommandDelivery;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Servers\CommandDeliveryQueue;
use Flute\Core\Servers\DeliveryStatus;
use Flute\Core\Support\ElapsedTime;

/**
 * Delivery queue of one server or all servers, newest first.
 */
final class ServerDeliveryQueueQuery
{
    /** Status filter value that lifts the default "needs attention" scope. */
    public const ALL = 'all';

    /** Sort allow-list: public column key => Cycle entity field. */
    private const SORT = [
        'createdAt' => 'createdAt',
        'status' => 'status',
    ];

    /**
     * @param ?int $serverId null = every server (the `server` filter narrows it)
     * @param bool $problems without a status filter, show only what needs attention
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state, ?int $serverId = null, bool $problems = false): array
    {
        $total = $this->build($state, $serverId, $problems)->count();

        $field = self::SORT[$state->sort() ?? ''] ?? 'createdAt';
        $dir = $state->sort() !== null && strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

        $deliveries = $this
            ->build($state, $serverId, $problems)
            ->orderBy($field, $dir)
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        $names = [];
        foreach ($serverId === null ? Server::findAll() : [] as $server) {
            $names[$server->id] = $server->name;
        }

        $rows = [];
        $players = $this->playerNames($deliveries);
        foreach ($deliveries as $delivery) {
            if ($delivery instanceof CommandDelivery) {
                $rows[] = $this->toRow($delivery, $names, $players);
            }
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return array<string, string> source => module title, for the filter */
    public function sources(): array
    {
        $sources = db()
            ->select('source_module')
            ->from('command_deliveries')
            ->distinct()
            ->fetchAll(\PDO::FETCH_COLUMN);
        $titles = [];
        foreach ($sources as $source) {
            $titles[$source] = app(ModuleManager::class)->titleOf($source);
        }
        asort($titles);

        return $titles;
    }

    /** @return Select<CommandDelivery> */
    private function build(TableState $state, ?int $serverId, bool $problems): Select
    {
        $select = rep(CommandDelivery::class)->select();
        $filters = $state->filters();

        $serverId ??= ctype_digit((string) ( $filters['server'] ?? '' )) ? (int) $filters['server'] : null;
        if ($serverId !== null) {
            $select->where('server_id', $serverId);
        }

        $source = (string) ( $filters['source'] ?? '' );
        if ($source !== '') {
            $select->where('source_module', $source);
        }

        $status = (string) ( $filters['status'] ?? '' );
        if (in_array($status, CommandDelivery::STATUSES, true)) {
            $select->where('status', $status);
        } elseif ($problems && $status !== self::ALL) {
            $stuck = ElapsedTime::shift(new DateTimeImmutable(), -max(1, (int) config('gamelink.stuck_after', 900)));
            $select->where(static function ($qb) use ($stuck): void {
                $qb->where(static function ($ended): void {
                    // A delivery an administrator withdrew is settled, not a problem.
                    $ended
                        ->where(
                            'status',
                            'in',
                            new Parameter([
                                CommandDelivery::STATUS_FAILED,
                                CommandDelivery::STATUS_EXPIRED,
                            ]),
                        )
                        ->where(static function ($reason): void {
                            $reason->where('last_error', null)->orWhere(
                                'last_error',
                                '!=',
                                CommandDeliveryQueue::REASON_CANCELLED,
                            );
                        });
                })->orWhere(static function ($waiting) use ($stuck): void {
                    $waiting->where('status', CommandDelivery::STATUS_PENDING)->where('createdAt', '<', $stuck);
                });
            });
        }

        $q = trim($state->search());
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $select->where(static function ($qb) use ($like): void {
                $qb
                    ->where('command', 'like', $like)
                    ->orWhere('source_module', 'like', $like)
                    ->orWhere('player_name', 'like', $like)
                    ->orWhere('identity_value', 'like', $like)
                    ->orWhere('dedupe_key', 'like', $like);
            });
        }

        return $select;
    }

    /**
     * Names of the known players a delivery carries only an identity of: a SteamID or a UUID tells the owner nothing.
     *
     * @param iterable<mixed> $deliveries
     * @return array<int, string> player id => name
     */
    private function playerNames(iterable $deliveries): array
    {
        $ids = [];
        foreach ($deliveries as $delivery) {
            if (
                $delivery instanceof CommandDelivery
                && $delivery->player_name === null
                && $delivery->player_id !== null
            ) {
                $ids[$delivery->player_id] = $delivery->player_id;
            }
        }

        if ($ids === []) {
            return [];
        }

        $names = db()
            ->select('id', 'name')
            ->from('players')
            ->where('id', 'in', new Parameter(array_values($ids)))
            ->where('name', '!=', '')
            ->fetchAll();

        return array_column($names, 'name', 'id');
    }

    /**
     * @param array<int, string> $names server id => name
     * @param array<int, string> $players player id => name
     * @return array<string, mixed>
     */
    private function toRow(CommandDelivery $delivery, array $names, array $players): array
    {
        return [
            'id' => $delivery->id,
            'status' => $delivery->status,
            'server' => $names[$delivery->server_id] ?? '#' . $delivery->server_id,
            'what' => DeliveryStatus::what($delivery),
            'note' => implode(' · ', array_filter([
                (string) __('gamelink.delivery.from', [
                    'source' => app(ModuleManager::class)->titleOf($delivery->source_module),
                ]),
                $delivery->attempts > 1
                    ? (string) __('gamelink.delivery.attempt', [
                        'n' => $delivery->attempts,
                        'max' => $delivery->max_attempts,
                    ])
                    : '',
            ])),
            'player' =>
                $delivery->player_name ?? $players[$delivery->player_id ?? 0] ?? (string) $delivery->identity_value,
            'player_url' => $delivery->player_id !== null
                ? url(route('admin.players.show', ['player' => $delivery->player_id]))
                : null,
            'last_error' => DeliveryStatus::reasonLabel($delivery->last_error),
            'createdAt' => $delivery->createdAt->format(default_date_format()),
        ];
    }
}
