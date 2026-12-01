<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Support;

use Flute\Core\Database\Entities\Server;
use Flute\Core\Http\CspNonce;
use Flute\Core\ServerQuery\CachedServerQuery;
use Flute\Core\Servers\ConnectAddresses;

/**
 * One game server as a block shows it in a line: name, live online and the way in
 * (copy button, spare-address choice, connect link). Fail-soft: no live status = offline.
 */
final class ServerLine
{
    /** The hooks of the copy button and of the choice of a spare address that a template may carry. */
    public const CONNECT_HOOKS = [
        'data-copy-value',
        'data-copied-label',
        'data-server-connect',
        'data-addresses',
        'data-country-url',
        'data-remember-auto',
        'data-remember-own',
        'data-check-ms',
        'data-server-connect-for',
        'data-server-connect-pick',
        'data-dropdown-open',
        'data-dropdown',
        'data-dropdown-placement',
        'data-selected',
        'data-selection-mode',
        'data-menu-value',
        'data-slot',
    ];

    /**
     * Public-safe projection of an enabled server: name, address, online; no rcon or panel data.
     *
     * @return array<string, mixed>|null
     */
    public static function load(int $id): ?array
    {
        try {
            // @mago-expect analysis:mixed-assignment — Cycle fetchOne returns mixed
            $server = Server::query()->where('id', $id)->where('enabled', true)->fetchOne();
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.server_line.lookup_failed', ['error' => $e->getMessage()]);

            return null; // empty → renderer does not cache; next request retries
        }

        if (!$server instanceof Server) {
            return null;
        }

        try {
            $service = new CachedServerQuery();
            $results = $service->forDisplay([$server]);
            $result = $results[$server->id] ?? null;
        } catch (\Throwable $e) {
            logs('sections')->warning('sections.server_line.query_failed', ['error' => $e->getMessage()]);
            $result = null;
        }

        if ($result === null) {
            return null; // status not known yet (another request is asking): not shown as down, not cached
        }

        $connect = ConnectAddresses::payload($server);

        return [
            'name' => $server->name,
            'address' => $connect['addresses'][0]['address'],
            'connect' => $connect,
            'link' => (string) ConnectAddresses::connectUrl($server->mod, $connect['addresses'][0]['address']),
            'online' => $result->online,
            'players' => $result->players,
            'max_players' => $result->maxPlayers,
        ];
    }

    /** The kit's script of the address choice, once, when the server has a spare address. */
    public static function script(?array $server): string
    {
        if ($server === null || count(self::addresses($server)) < 2) {
            return '';
        }

        return (
            '<script type="module" src="'
            . e(app(\Flute\Core\Template\TemplateAssets::class)->assetFunction(
                'Core/UI/Resources/assets/kit/server-connect.js',
                true,
            ))
            . '"'
            . CspNonce::attribute()
            . '></script>'
        );
    }

    /**
     * Template values of one server: the row plus the labels and timings its markup reads.
     *
     * @param array<string, mixed> $server
     * @return array<string, mixed>
     */
    public static function model(array $server): array
    {
        $online = !empty($server['online']);
        $players = (int) ( $server['players'] ?? 0 );
        $addresses = self::addresses($server);
        $id = (string) (int) ( is_array($server['connect'] ?? null) ? $server['connect']['id'] ?? 0 : 0 );
        $spare = count($addresses) > 1;
        $timing = ConnectAddresses::timing();

        return [
            'name' => is_scalar($server['name'] ?? null) ? (string) $server['name'] : '',
            'has_spare' => $spare,
            'server_id' => $id,
            'spare_id' => $spare ? $id : '',
            'menu_id' => 'fs-server-connect-' . $id,
            'addresses_json' => $spare
                ? (string) json_encode($addresses, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES)
                : '',
            'picks' => $spare
                ? array_map(static fn(array $a): array => [
                    'pick' => $a['address'],
                    'pick_label' => ( $a['label'] ?? '' ) !== ''
                        ? (string) $a['label']
                        : ( !empty($a['primary']) ? __('def.server_connect.primary') : $a['address'] ),
                    'server_id' => $id,
                ], $addresses)
                : [],
            'address' => is_scalar($server['address'] ?? null) ? (string) $server['address'] : '',
            'link' => is_scalar($server['link'] ?? null) ? (string) $server['link'] : '',
            'has_connect' => is_array($server['connect'] ?? null),
            'online' => $online,
            'players' => $players,
            'max_players' => (int) ( $server['max_players'] ?? 0 ),
            'state_class' => $online ? 'is-online' : 'is-offline',
            'offline_label' => __('sections.catalog.hero.offline'),
            'copy_label' => __('def.copy'),
            'copied_label' => __('def.copied'),
            'connect_label' => __('def.server_connect.connect'),
            'choose_label' => __('def.server_connect.choose'),
            'auto_label' => __('def.server_connect.auto'),
            'country_url' => (string) url('visitor/country'),
            'remember_auto' => $timing['auto_hours'],
            'remember_own' => $timing['own_days'],
            'check_ms' => $timing['check_ms'],
        ];
    }

    /**
     * @param array<string, mixed> $server
     * @return list<array{address: string, label?: string, primary?: bool}>
     */
    private static function addresses(array $server): array
    {
        $connect = is_array($server['connect'] ?? null) ? $server['connect'] : [];

        return array_values(array_filter(
            is_array($connect['addresses'] ?? null) ? $connect['addresses'] : [],
            static fn($a): bool => is_array($a) && is_string($a['address'] ?? null) && $a['address'] !== '',
        ));
    }
}
