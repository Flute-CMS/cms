<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

use Flute\Admin\UI\PageContext;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Api\GameLink\Menu\LinkMenuService;
use Flute\Core\Api\GameLink\Menu\MenuContext;
use Flute\Core\Database\Entities\PlayerSession;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Servers\GameActions;
use Throwable;

/**
 * The game menu as each plugin renderer draws it, for one viewer (a guest, the admin or a recent player).
 * Capabilities mirror what the plugins report, so the site degrades the tree exactly as it would for them.
 */
final class GameMenuPreview
{
    // scene: the backdrop under public/assets/img/games/scenes, a shot of the game rather than its cover.
    private const RENDERERS = [
        'css-centerhtml' => [
            'mods' => ['730'],
            'game' => 'cs2',
            'identity' => 'steam',
            'name' => 'CS2 · CounterStrikeSharp, SwiftlyS2',
            'scene' => '730',
            'caps' => ['max_items_per_page' => 12, 'max_title_len' => 32],
        ],
        'css-chat' => [
            'mods' => ['730'],
            'game' => 'cs2',
            'identity' => 'steam',
            'name' => 'CS2 · CounterStrikeSharp, chat',
            'scene' => '730',
            'caps' => ['max_items_per_page' => 7, 'max_title_len' => 32],
        ],
        'csgo' => [
            'mods' => ['730'],
            'game' => 'csgo',
            'identity' => 'steam',
            'name' => 'CS:GO · SourceMod',
            'scene' => 'csgo',
            'caps' => ['max_items_per_page' => 6, 'max_title_len' => 32],
        ],
        'source' => [
            'mods' => ['240', '440', '550', '500', '300', '320'],
            'game' => 'css',
            'identity' => 'steam',
            'name' => 'CS:S, TF2, L4D · SourceMod',
            'scene' => '240',
            'caps' => ['max_items_per_page' => 7, 'max_title_len' => 32],
        ],
        'amxx' => [
            'mods' => ['10'],
            'game' => 'cs16',
            'identity' => 'steam',
            'name' => 'CS 1.6 · AMX Mod X',
            'scene' => '10',
            'caps' => ['colors' => true, 'max_items_per_page' => 7, 'max_title_len' => 32],
        ],
        'chest' => [
            'mods' => ['minecraft'],
            'game' => 'minecraft',
            'identity' => 'minecraft',
            'name' => 'Minecraft · Paper',
            'scene' => 'minecraft',
            'caps' => ['descriptions' => true, 'colors' => true, 'max_items_per_page' => 28, 'max_title_len' => 32],
        ],
        'nui' => [
            'mods' => ['gta5', 'redm'],
            'game' => 'fivem',
            'identity' => 'rockstar',
            'name' => 'FiveM / RedM',
            'scene' => 'gta5',
            'caps' => [
                'images' => true,
                'descriptions' => true,
                'html' => true,
                'qr' => true,
                'max_items_per_page' => 10,
                'max_title_len' => 48,
            ],
        ],
    ];

    private const RECENT_PLAYERS = 12;

    public const VIEWER_GUEST = 'guest';
    public const VIEWER_ME = 'me';

    public static function viewer(PageContext $ctx): string
    {
        $as = (string) $ctx->input('as', self::VIEWER_GUEST);

        return $as === self::VIEWER_ME || preg_match('/^p\d{1,10}$/', $as) ? $as : self::VIEWER_GUEST;
    }

    /**
     * Who the menu can be shown for: a guest, the admin's own account and players seen lately in this scope.
     *
     * @return array<string, string>
     */
    public static function viewers(?Server $server): array
    {
        $options = [
            self::VIEWER_GUEST => __('admin-server.menu.as_guest'),
            self::VIEWER_ME => __('admin-server.menu.as_me'),
        ];

        try {
            $query = PlayerSession::query()
                ->orderBy('lastSeenAt', 'DESC')
                ->limit(self::RECENT_PLAYERS * 4);
            if ($server !== null) {
                $query->where('server_id', $server->id);
            }
            foreach ($query->fetchAll() as $session) {
                $key = 'p' . $session->player_id;
                if (!isset($options[$key]) && count($options) < ( self::RECENT_PLAYERS + 2 )) {
                    $options[$key] = (string) ( $session->name ?: $session->identity_value );
                }
            }
        } catch (Throwable) {
            // @mago-expect lint:no-empty-catch-clause — sessions are a convenience here; the guest view still works.
        }

        return $options;
    }

    /** @return array<string, string> renderer key => name, for the games of this scope */
    public static function renderers(?Server $server): array
    {
        $names = [];
        foreach (self::keys($server) as $key) {
            $names[$key] = self::RENDERERS[$key]['name'];
        }

        return $names;
    }

    /** The asked renderer, else the one the server reports running, else the first of its game. */
    public static function active(PageContext $ctx, ?Server $server): ?string
    {
        $keys = array_keys(self::renderers($server));
        $asked = (string) $ctx->input('view', '');
        $reported = $server !== null
            ? (string) ( LinkLiveState::get($server->id)['metrics']['menu_renderer'] ?? '' )
            : '';

        return match (true) {
            in_array($asked, $keys, true) => $asked,
            in_array($reported, $keys, true) => $reported,
            default => $keys[0] ?? null,
        };
    }

    /** @return array<string, mixed> what the screen draws: the tree as served to this renderer, and its backdrop */
    public function build(?Server $server, string $locale, string $viewer, string $key): array
    {
        $spec = self::RENDERERS[$key];
        $state = $server !== null ? LinkLiveState::get($server->id) ?? [] : [];
        $live = is_array($state['platform']['menu'] ?? null) ? $state['platform']['menu'] : null;
        if ((int) ( $live['max_items_per_page'] ?? 1 ) < 1) {
            unset($live['max_items_per_page']);
        }
        $reported = (string) ( $state['metrics']['menu_renderer'] ?? '' );
        // The server's own report beats the plugin defaults, but only for the renderer it runs.
        $caps = $live !== null && in_array($reported, [$key, ''], true) ? $live + $spec['caps'] : $spec['caps'];
        $context = $this->context($server, $locale, $viewer, $spec, $caps);

        return [
            'key' => $key,
            'perPage' => (int) $caps['max_items_per_page'],
            'tree' => app(LinkMenuService::class)->render($context),
            'art' => asset(
                'assets/img/games/scenes/' . ( $server?->mod === 'redm' ? 'redm' : $spec['scene'] ) . '.webp',
            ),
        ];
    }

    /** @return list<string> renderer keys for this server's game, or every renderer for all servers */
    private static function keys(?Server $server): array
    {
        if ($server === null) {
            return array_keys(self::RENDERERS);
        }

        $mod = strtolower($server->mod);

        return array_keys(array_filter(self::RENDERERS, static fn(array $spec): bool => in_array(
            $mod,
            $spec['mods'],
            true,
        )));
    }

    /**
     * @param array<string, mixed> $spec
     * @param array<string, mixed> $caps
     */
    private function context(?Server $server, string $locale, string $viewer, array $spec, array $caps): MenuContext
    {
        $base = GameMenuAdmin::context($server, $locale);
        $identity = new IdentityRef(
            $spec['identity'],
            $spec['identity'] === 'minecraft' ? '00000000-0000-0000-0000-000000000000' : '76561197960265729',
        );
        $user = null;
        $name = 'Player';

        if ($viewer === self::VIEWER_ME) {
            $user = user()->getCurrentUser();
            $name = $user->name ?? $name;
            if ($user instanceof User && $server !== null) {
                $identity = app(GameActions::class)->identityFor($user, $server) ?? $identity;
            }
        } elseif (str_starts_with($viewer, 'p')) {
            $session = $this->lastSession((int) substr($viewer, 1), $server);
            if ($session !== null) {
                $identity = new IdentityRef($session->identity_type, $session->identity_value);
                $user = PlayerService::linkedUserOf($session->player_id);
                $name = (string) ( $session->name ?: $session->identity_value );
            }
        }

        return new MenuContext($base->server, $identity, $user, $name, $locale, $spec['game'], $caps);
    }

    private function lastSession(int $playerId, ?Server $server): ?PlayerSession
    {
        $query = PlayerSession::query()->where('player_id', $playerId)->orderBy('lastSeenAt', 'DESC');
        if ($server !== null) {
            $query->where('server_id', $server->id);
        }

        $session = $query->fetchOne();

        return $session instanceof PlayerSession ? $session : null;
    }
}
