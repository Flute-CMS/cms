<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Support;

use Cycle\Database\Injection\Parameter;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\Picker;
use Flute\Admin\UI\Form\Fields\Select;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;

final class BroadcastAudienceFields
{
    private const L = 'admin-notifications.wizard.audience.';

    private const ICONS = [
        'all' => 'sl.linear.users-group-rounded',
        'roles' => 'sl.linear.shield-user',
        'users' => 'sl.linear.user-check',
        'online' => 'sl.linear.monitor',
        'active' => 'sl.linear.calendar',
        'buyers' => 'sl.linear.wallet',
        'players' => 'sl.linear.gamepad',
    ];

    /**
     * @param array<string, mixed> $draft
     * @return list<Component>
     */
    public static function fields(array $draft): array
    {
        $options = [];
        $meta = [];
        foreach (BroadcastRecipientResolver::TARGETS as $target) {
            $options[$target] = __(self::L . $target);
            $meta[$target] = ['icon' => self::ICONS[$target]];
        }

        return [
            Select::make('target', __('admin-notifications.broadcast.target'))
                ->options($options)
                ->optionsMeta($meta)
                ->required()
                ->value((string) ( $draft['target'] ?? 'all' )),
            self::when(
                'roles',
                Picker::make('roles', __('admin-notifications.broadcast.roles'))
                    ->source('roles')
                    ->value(array_map('strval', (array) ( $draft['roles'] ?? [] ))),
            ),
            self::when(
                'users',
                Picker::make('users', __('admin-notifications.broadcast.users'))
                    ->source('users')
                    ->help(self::L . 'users_help')
                    ->value(array_map('strval', (array) ( $draft['users'] ?? [] ))),
            ),
            self::when(
                'players',
                Picker::make('server', __(self::L . 'server'))
                    ->source('servers')
                    ->single()
                    ->placeholder(__(self::L . 'any_server'))
                    ->value(( $draft['server'] ?? 0 ) > 0 ? (string) $draft['server'] : ''),
            ),
            self::when(
                implode(',', BroadcastRecipientResolver::PERIOD_TARGETS),
                Input::make('days', __(self::L . 'days'))
                    ->type('number')
                    ->suffix(__(self::L . 'days_suffix'))
                    ->help(self::L . 'days_help')
                    ->value((string) BroadcastRecipientResolver::days($draft)),
            ),
        ];
    }

    /** @param array<string, mixed> $draft */
    public static function label(array $draft): string
    {
        $target = (string) ( $draft['target'] ?? 'all' );
        $days = BroadcastRecipientResolver::days($draft);

        return match ($target) {
            'roles' => __(self::L . 'roles')
                . ': '
                . implode(', ', self::names(Role::class, (array) ( $draft['roles'] ?? [] ))),
            'users' => self::people((array) ( $draft['users'] ?? [] )),
            'active', 'buyers' => (string) __(self::L . $target . '_for', ['days' => $days]),
            'players' => (string) __(self::L . 'players_for', [
                'days' => $days,
                'server' => ( $draft['server'] ?? 0 ) > 0
                    ? implode('', self::names(Server::class, [(int) $draft['server']]))
                    : __(self::L . 'any_server'),
            ]),
            'online' => (string) __(self::L . 'online'),
            default => (string) __(self::L . 'all'),
        };
    }

    private static function when(string $value, Component $field): Component
    {
        return Component::make('when', 'broadcast-when-' . str_replace(',', '-', $value))
            ->props(['field' => 'target', 'value' => $value])
            ->child($field);
    }

    /** @param array<mixed> $ids */
    private static function people(array $ids): string
    {
        $shown = array_map(intval(...), array_slice($ids, 0, 5));
        $found = [];
        foreach (self::byIds(User::class, $shown) as $user) {
            $found[$user->id] = (string) $user->name;
        }
        $names = array_map(static fn(int $id): string => $found[$id] ?? '#' . $id, $shown);
        $more = count($ids) - count($names);

        return implode(', ', $names) . ( $more > 0 ? ' +' . $more : '' );
    }

    /**
     * @param class-string<Role|Server> $entity
     * @param array<mixed> $ids
     * @return list<string>
     */
    private static function names(string $entity, array $ids): array
    {
        $found = [];
        foreach (self::byIds($entity, array_map(intval(...), $ids)) as $row) {
            $found[$row->id] = (string) $row->name;
        }

        $names = [];
        foreach ($ids as $id) {
            if (isset($found[(int) $id])) {
                $names[] = $found[(int) $id];
            }
        }

        return $names;
    }

    /**
     * @param class-string<Role|Server|User> $entity
     * @param array<int> $ids
     * @return list<Role|Server|User>
     */
    private static function byIds(string $entity, array $ids): array
    {
        $ids = array_values(array_unique(array_filter($ids, static fn(int $id): bool => $id > 0)));

        return $ids === [] ? [] : array_values($entity::query()->where('id', 'IN', new Parameter($ids))->fetchAll());
    }
}
