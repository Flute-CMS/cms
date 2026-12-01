<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Listeners;

use Flute\Admin\Packages\Players\Queries\PlayerListQuery;
use Flute\Admin\Packages\Search\Events\AdminSearchEvent;
use Flute\Admin\Packages\Search\Services\AdminSearchResult;
use Flute\Admin\Packages\Search\Services\SearchMatch;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Players\SteamId;

/**
 * Players in ⌘K, using the same read model as the Players list; '@' alone lists the most recently active players.
 */
class PlayerSearchListener
{
    private const LIMIT = 8;

    public static function handle(AdminSearchEvent $event): void
    {
        $term = trim($event->getValue());
        $scoped = $event->getScope() === 'players';

        if (
            !$event->wants('players')
            || !user()->can('admin.users.view')
            || !$scoped && mb_strlen($term, 'UTF-8') < 2
        ) {
            return;
        }

        $state = TableState::fromQuery(['q' => $term, 'per_page' => self::LIMIT]);
        /** @var list<array{name: string, url: string, avatar: string, subtitle: string, userId: ?int, balance: string, lastSeenAt: string, status: array{label: string}, roles: list<array{name: string}>, identities: list<array{label: string, ref: string}>}> $rows */
        $rows = ( new PlayerListQuery() )->paginate($state, withTotal: false)['rows'];
        $isIdentity =
            $term !== '' && ( SteamId::toSteam64($term) !== null || preg_match('/^[0-9a-f-]{32,36}$/i', $term) === 1 );

        foreach ($rows as $i => $row) {
            $score = match (true) {
                $term === '' => 60 - $i,
                $isIdentity => 95,
                default => max(SearchMatch::score($term, (string) $row['name']), 55),
            };

            $identities = array_map(
                static fn(array $id): string => $id['label'] . ': ' . $id['ref'],
                array_slice($row['identities'], 0, 2),
            );

            $event->add(
                (new AdminSearchResult(
                    (string) $row['name'],
                    (string) $row['url'],
                    'sl.linear.user',
                    __('search.category_players'),
                    $score,
                ))
                    ->setGroup('players')
                    ->setImage((string) $row['avatar'])
                    ->setSubtitle((string) ( $row['subtitle'] ?: implode(' · ', $identities) ))
                    ->setHint((string) ( $row['status']['label'] ?? '' ))
                    ->setRecord($row['userId'] !== null ? (string) $row['userId'] : '')
                    ->setMeta(array_values(array_filter(
                        [
                            [
                                'label' => __('search.meta.status'),
                                'value' => (string) ( $row['status']['label'] ?? '' ),
                            ],
                            ['label' => __('search.meta.balance'), 'value' => (string) $row['balance']],
                            [
                                'label' => __('search.user_roles'),
                                'value' => implode(', ', array_column(array_slice($row['roles'], 0, 3), 'name')),
                            ],
                            ['label' => __('search.meta.last_seen'), 'value' => (string) $row['lastSeenAt']],
                            ...array_map(
                                static fn(array $id): array => ['label' => $id['label'], 'value' => $id['ref']],
                                array_slice($row['identities'], 0, 3),
                            ),
                        ],
                        static fn(array $m): bool => $m['value'] !== '' && $m['value'] !== '—',
                    ))),
            );
        }
    }
}
