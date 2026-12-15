<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\Packages\Logs\Support\JournalPresenter;
use Flute\Admin\Packages\Server\Pages\ServerPanelLinkPage;
use Flute\Admin\Packages\Server\Surfaces\ServerFormBuilder;
use Flute\Core\Database\Entities\AuditLog;
use Flute\Core\Database\Entities\DatabaseConnection;
use Flute\Core\Database\Entities\PanelConnection;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\Server;
use Flute\Core\ServerQuery\QueryResult;
use Flute\Core\Servers\ServerConnections;
use Flute\Core\Servers\ServerConnectTokenService;
use Flute\Core\Servers\Values\Health;
use Throwable;

final class ServerOverview
{
    private const ACTIVITY = 8;

    /** Autocomplete per game family; the chips are the read-only subset. */
    private const COMMANDS = [
        'minecraft' => [
            'list',
            'tps',
            'version',
            'plugins',
            'say ',
            'tell ',
            'kick ',
            'ban ',
            'pardon ',
            'op ',
            'deop ',
            'whitelist add ',
            'whitelist remove ',
            'whitelist list',
            'time set day',
            'weather clear',
            'save-all',
        ],
        'source' => [
            'status',
            'users',
            'say ',
            'kick ',
            'kickid ',
            'banid ',
            'changelevel ',
            'maps *',
            'mp_restartgame 1',
            'sm plugins list',
            'meta list',
            'css_plugins list',
            'bot_kick',
            'sv_cheats 0',
        ],
        'rust' => ['serverinfo', 'status', 'players', 'say ', 'kick ', 'ban ', 'server.save'],
    ];

    private const QUICK = [
        'minecraft' => ['list', 'tps'],
        'source' => ['status'],
        'rust' => ['serverinfo', 'status'],
    ];

    /** @return array{0: list<string>, 1: list<string>} autocomplete, quick chips */
    public static function commands(Server $server): array
    {
        $mod = strtolower($server->mod);
        $family = match (true) {
            $mod === 'minecraft' => 'minecraft',
            $mod === '252490' => 'rust',
            ctype_digit($mod) => 'source',
            default => null,
        };

        return $family === null ? [[], []] : [self::COMMANDS[$family], self::QUICK[$family]];
    }

    /**
     * Players now: GameLink heartbeat first (actions possible), game query otherwise (names only).
     *
     * @param array<string, mixed>|null $link
     * @param array<string, mixed> $snapshot
     * @return array{rows: list<array<string, mixed>>, source: string}
     */
    public static function online(?array $link, array $snapshot): array
    {
        if ($link !== null) {
            $players = array_values(array_filter((array) ( $link['players'] ?? [] ), 'is_array'));
            $hrefs = self::playerLinks($players);
            $rows = [];
            foreach ($players as $p) {
                $identity =
                    (string) ( $p['identity']['type'] ?? '' ) . ':' . (string) ( $p['identity']['value'] ?? '' );
                $rows[] = [
                    'name' => (string) ( $p['name'] ?? '' ),
                    'href' => $hrefs[$identity] ?? null,
                    'meta' => isset($p['ping']) && (int) $p['ping'] > 0 ? (int) $p['ping'] . ' ms' : '',
                    'groups' => array_slice(
                        array_values(array_filter(
                            (array) ( $p['groups'] ?? [] ),
                            static fn($g): bool => is_string($g) && $g !== 'default',
                        )),
                        0,
                        3,
                    ),
                    'identity' => $identity !== ':' ? $identity : null,
                ];
            }

            return ['rows' => $rows, 'source' => 'link'];
        }

        $rows = [];
        foreach ((array) ( $snapshot['list'] ?? [] ) as $p) {
            $time = (int) ( $p['time'] ?? 0 );
            $rows[] = [
                'name' => (string) ( $p['name'] ?? '' ),
                'href' => null,
                'meta' => $time > 0 ? self::duration($time) : '',
                'groups' => [],
                'identity' => null,
            ];
        }

        return ['rows' => $rows, 'source' => 'query'];
    }

    /** @return list<array{label: string, tone: string, actor: string, when: string, at: string, detail: string}> */
    public static function activity(Server $server): array
    {
        try {
            $logs = AuditLog::query()
                ->load('actor')
                ->where('entity', 'server')
                ->where('entityId', (string) $server->id)
                ->orderBy('createdAt', 'DESC')
                ->limit(self::ACTIVITY)
                ->fetchAll();
        } catch (Throwable) {
            return [];
        }

        $items = [];
        foreach ($logs as $log) {
            $suffix = substr($log->action, strlen('admin.server.'));
            $key = 'admin-server.page.events.' . $suffix;
            $event = JournalPresenter::event($log->action);
            $when = JournalPresenter::when($log->createdAt);
            $payload = (array) ( $log->getPayload() ?? [] );
            $items[] = [
                'label' => str_starts_with($log->action, 'admin.server.') && __($key) !== $key
                    ? __($key)
                    : $event['label'],
                'tone' => in_array($suffix, ['rcon_failed', 'deleted'], true) ? 'danger' : 'muted',
                'actor' => $log->actor->name ?? __('admin-audit.labels.system'),
                'when' => $when['day'] . ', ' . $when['time'],
                'at' => $log->createdAt->format(DATE_ATOM),
                'detail' => mb_substr((string) ( $payload['command'] ?? '' ), 0, 80),
            ];
        }

        return $items;
    }

    /**
     * @param array<string, mixed>|null $link
     * @param list<DatabaseConnection> $databases
     * @param array<string, string> $tabs tab key => deep link
     * @return list<array{label: string, tone: string, text: string, tip?: string, href: ?string}>
     */
    public static function health(
        Server $server,
        ?array $link,
        bool $hasToken,
        ?PanelConnection $panel,
        array $databases,
        array $tabs,
    ): array {
        // The game server's own state is the header pill; this card lists only the channels around it.
        $rows = [[
            'label' => __('admin-server.page.health.link'),
            'tone' => !$hasToken ? 'muted' : ( $link !== null ? 'success' : 'warning' ),
            'text' => match (true) {
                !$hasToken => __('admin-server.page.health.not_set'),
                $link !== null => __('admin-server.page.health.synced', [
                    '%ago%' => self::ago((int) ( $link['at'] ?? time() )),
                ]),
                $server->lastSeenAt !== null => __('admin-server.page.health.last_seen', [
                    '%ago%' => self::ago($server->lastSeenAt->getTimestamp()),
                ]),
                default => __('admin-server.page.health.never'),
            },
            'href' => $tabs['plugins'] ?? null,
        ]];

        $rows[] = [
            'label' => __('admin-server.integrations.card.panel'),
            'tone' => $panel === null ? 'muted' : ( $panel->isBroken() ? 'danger' : 'success' ),
            'text' => $panel === null ? __('admin-server.page.health.not_linked') : $panel->name,
            'tip' => $panel === null ? __('admin-server.page.health.link_panel') : '',
            'href' => $panel === null ? ServerPanelLinkPage::url($server) : $tabs['plugins'] ?? null,
        ];

        $rows[] = [
            'label' => 'RCON',
            'tone' => trim((string) $server->rcon) !== '' ? 'success' : 'muted',
            'text' => __(
                trim((string) $server->rcon) !== ''
                    ? 'admin-server.page.health.rcon_on'
                    : 'admin-server.page.health.not_set',
            ),
            'href' => $tabs['settings'] ?? null,
        ];

        $broken = count(array_filter($databases, static fn(DatabaseConnection $c): bool => $c->isBroken()));
        $rows[] = [
            'label' => __('admin-server.integrations.card.databases'),
            'tone' => $databases === [] ? 'muted' : ( $broken > 0 ? 'danger' : 'success' ),
            'text' => $databases === []
                ? __('admin-server.page.health.none')
                : (
                    $broken > 0
                        ? __('admin-server.integrations.card.db_broken', [
                            'broken' => $broken,
                            'count' => count($databases),
                        ])
                        : __('admin-server.integrations.card.db_on', ['count' => count($databases)])
                ),
            'href' => $tabs['plugins'] ?? null,
        ];

        try {
            foreach (app(ServerConnections::class)->cards($server) as $card) {
                $rows[] = [
                    'label' => $card->label,
                    'tone' => match ($card->health) {
                        Health::Ok => 'success',
                        Health::Warn => 'warning',
                        Health::Error => 'danger',
                        Health::NotConfigured => 'muted',
                    },
                    // A module's status line is a sentence: the row keeps the short verdict, the line is its tooltip.
                    'text' => $card->verdict ?? __('admin-server.connections.health.' . $card->health->value),
                    'tip' => $card->statusText,
                    'href' => $card->actionUrl,
                ];
            }
        } catch (Throwable $e) {
            logs()->warning('server.page.cards_failed', ['server' => $server->id, 'error' => $e->getMessage()]);
        }

        return $rows;
    }

    /**
     * @param array<string, mixed>|null $link
     * @param array<string, mixed> $snapshot
     * @param array<string, string> $tabs tab key => deep link
     * @return list<array{status: string, text: string, do: ?array{label: string, href: ?string, action: ?string}}>
     */
    public static function offlineChecks(
        Server $server,
        ?array $link,
        array $snapshot = [],
        array $tabs = [],
    ): array {
        $rows = [];
        $action = static fn(string $label, ?string $href, ?string $do = null): array => [
            'label' => $label,
            'href' => $href,
            'action' => $do,
        ];

        // The hosting panel knows whether the process runs at all.
        $state = (string) ( $snapshot['panel']['state'] ?? '' );
        if ($state !== '') {
            $running = in_array(strtolower($state), ['running', 'online', 'started'], true);
            $rows[] = [
                'status' => $running ? 'ok' : 'fail',
                'text' => __($running ? 'admin-server.page.check.process_on' : 'admin-server.page.check.process_off'),
                'do' => $running ? null : $action('admin-server.panel.start', null, 'panelStart'),
            ];
        }

        $error = is_string($snapshot['error'] ?? null) ? $snapshot['error'] : null;
        $rows[] = [
            'status' => $error === QueryResult::ERROR_UNSUPPORTED ? 'skip' : 'fail',
            'text' => $error !== null
                ? ServerConnectionProbe::failure($server, QueryResult::failed(
                    $error,
                    (string) ( $snapshot['errorMessage'] ?? '' ),
                ))
                : __('admin-server.page.check.port', ['%address%' => $server->ip . ':' . $server->port]),
            'do' => $action('admin-server.page.check.recheck', null, 'recheckServer'),
        ];

        $hasToken = app(ServerConnectTokenService::class)->hasToken($server);
        $setup = $action('admin-server.page.check.link_setup', $tabs['plugins'] ?? null);
        $rows[] = match (true) {
            $link !== null => ['status' => 'ok', 'text' => __('admin-server.page.check.link_on'), 'do' => null],
            $hasToken => [
                'status' => 'warn',
                'text' => $server->lastSeenAt !== null
                    ? __('admin-server.page.check.link_silent', [
                        '%ago%' => self::ago($server->lastSeenAt->getTimestamp()),
                    ])
                    : __('admin-server.page.check.link_never'),
                'do' => $setup,
            ],
            default => ['status' => 'skip', 'text' => __('admin-server.page.check.link_off'), 'do' => $setup],
        };

        return $rows;
    }

    public static function checkedAgo(array $snapshot): ?string
    {
        $at = (int) ( $snapshot['checkedAt'] ?? 0 );

        return $at > 0 ? self::ago($at) : null;
    }

    /**
     * @param array<string, mixed> $snapshot
     * @param array<string, mixed>|null $link
     * @return list<array<string, mixed>>
     */
    public static function facts(Server $server, array $snapshot, ?array $link): array
    {
        $version = (string) ( $snapshot['version'] ?? '' ) ?: (string) ( $link['platform']['software'] ?? '' );
        // A version like "1.1.2.7/Stdio" keeps only the number.
        $version = (string) preg_replace('~^([\d.]+)/\w+$~', '$1', $version);
        // The header already shows the game and the address players connect to.
        $address = $server->ip . ':' . $server->port;
        $items = $address === $server->getConnectionString()
            ? []
            : [['label' => 'admin-server.view.address_label', 'value' => $address, 'copy' => true]];

        if ($version !== '') {
            $items[] = ['label' => 'admin-server.page.version', 'value' => $version];
        }
        if (( $link['platform']['plugin'] ?? '' ) !== '') {
            $items[] = ['label' => 'admin-server.link.plugin', 'value' => (string) $link['platform']['plugin']];
        }

        // Rank icons exist only for games whose statistics plugins have ranks.
        $customRanks = $server->ranks_premier || !in_array((string) $server->ranks, ['', 'default'], true);
        if ($customRanks && in_array((string) $server->mod, ServerFormBuilder::RANKED_MODS, true)) {
            $items[] = [
                'label' => 'admin-server.fields.ranks.label',
                'value' => $server->ranks_premier ? 'CS2 Premier' : ( $server->ranks ?: 'default' ),
            ];
        }
        $items[] = ['label' => 'admin-server.page.server_id', 'value' => '#' . $server->id];
        $items[] = [
            'label' => 'admin-server.view.detail_created',
            'value' => $server->createdAt->format(default_date_format()),
        ];

        return $items;
    }

    /**
     * One query for the whole list.
     *
     * @param list<array<string, mixed>> $players
     * @return array<string, string> "type:value" => url
     */
    private static function playerLinks(array $players): array
    {
        $values = array_values(array_filter(array_map(
            static fn(array $p): string => (string) ( $p['identity']['value'] ?? '' ),
            $players,
        )));

        if ($values === []) {
            return [];
        }

        try {
            $identities = PlayerIdentity::query()->load('player')->where('externalRef', 'in', $values)->fetchAll();
        } catch (Throwable) {
            return [];
        }

        $links = [];
        foreach ($identities as $identity) {
            $links[$identity->type . ':' . $identity->externalRef] = (string) url(route('admin.players.show', [
                'player' => $identity->player->id,
            ]));
        }

        return $links;
    }

    public static function ago(int $timestamp): string
    {
        $diff = max(0, time() - $timestamp);

        return match (true) {
            $diff < 5 => __('admin-server.page.just_now'),
            $diff < 60 => __('admin-server.page.ago_seconds', ['%n%' => $diff]),
            $diff < 86400 => self::duration($diff) . ' ' . __('admin-server.page.ago'),
            default => date(default_date_format(), $timestamp),
        };
    }

    private static function duration(int $seconds): string
    {
        return \Flute\Core\UI\Duration::short($seconds);
    }
}
