<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Controllers;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\PlayerScoped;
use Flute\Core\Modules\Profile\Services\ProfileOverviewService;
use Flute\Core\Modules\Profile\Services\ProfileTabService;
use Flute\Core\Modules\Profile\Support\ProfileTab;
use Flute\Core\Players\Contracts\PlayerIdentityResolver;
use Flute\Core\Players\PlayerCard;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Support\BaseController;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * Public page of a player: a linked account redirects to its profile; an unseen identity gets a "not here yet" page, no row.
 */
final class PlayerPageController extends BaseController
{
    /** Identity types a visitor may address by URL, with the label shown for them. */
    public const PUBLIC_TYPES = [
        PlayerIdentity::TYPE_STEAM => 'Steam',
        PlayerIdentity::TYPE_MINECRAFT => 'Minecraft',
        PlayerIdentity::TYPE_MINECRAFT_OFFLINE => 'Minecraft',
        PlayerIdentity::TYPE_STEAM_OFFLINE => 'CS 1.6',
    ];

    public function __construct(
        private readonly PlayerService $players,
        private readonly PlayerCard $card,
        private readonly SurfaceRegistry $registry,
    ) {
    }

    #[Get(uri: '/players/{player}', name: 'players.show', where: ['player' => '\d{1,18}'])]
    public function show(string $player): mixed
    {
        $record = Player::findByPK((int) $player);
        if (!$record instanceof Player) {
            return $this->errors()->notFound();
        }

        $account = $this->visibleAccount($record);
        if ($account instanceof User) {
            return redirect((string) url(route('profile.show', ['id' => $account->getUrl()])));
        }

        $viewer = user()->getCurrentUser();
        $tabs = $this->tabs($record, $viewer);
        $active = (string) request()->input('tab', '');

        breadcrumb()->add(__('def.home'), (string) url('/'))->add($this->name($record));

        return view('flute::pages.player.index', [
            'player' => $record,
            'name' => $this->name($record),
            'badges' => $this->card->badges($record, $viewer),
            'lines' => [...$this->identityLines($record), ...$this->card->lines($record, $viewer)],
            'tabs' => $tabs,
            'activeTab' => isset($tabs[$active]) ? $active : (string) array_key_first($tabs),
            'staff' => Audience::isStaff(Audience::gate($viewer)),
        ]);
    }

    /** The linked account, unless it is a hidden profile this visitor may not open: then the player stands alone. */
    private function visibleAccount(Player $player): ?User
    {
        $account = PlayerService::linkedUser($player);

        return $account instanceof User && $account->profileOpensForViewer() ? $account : null;
    }

    #[Get(uri: '/players/{player}/mini', name: 'players.mini', where: ['player' => '\d{1,18}'])]
    public function mini(string $player): mixed
    {
        $record = Player::findByPK((int) $player);
        if (!$record instanceof Player) {
            return $this->errors()->notFound();
        }

        return view('flute::partials.player-card', [
            'player' => $record,
            'name' => $this->name($record),
            'account' => $this->visibleAccount($record),
            'badges' => $this->card->badges($record, user()->getCurrentUser()),
            'lines' => [...$this->identityLines($record), ...$this->card->lines($record, user()->getCurrentUser())],
        ]);
    }

    #[Get(uri: '/players/{type}/{value}', name: 'players.identity', where: [
        'type' => '[a-z][a-z_]{1,31}',
        'value' => '[^/]{1,128}',
    ])]
    public function byIdentity(string $type, string $value): mixed
    {
        $ref = new IdentityRef($type, rawurldecode($value));
        $known = isset(self::PUBLIC_TYPES[$type]) || $this->hasResolver($ref);
        $normalized = $known ? $this->players->normalizeRef($ref) : null;
        if ($normalized === null) {
            return $this->errors()->notFound();
        }

        $record = $this->players->resolvePlayer($normalized);
        if ($record instanceof Player) {
            return redirect((string) url('players/' . $record->id));
        }

        breadcrumb()->add(__('def.home'), (string) url('/'))->add(__('profile.player.title'));

        return view('flute::pages.player.unknown', [
            'type' => self::PUBLIC_TYPES[$type] ?? $type,
            'value' => $normalized->value,
            'blocks' => $this->card->unseen($normalized, user()->getCurrentUser()),
        ]);
    }

    private function name(Player $player): string
    {
        if ($player->name !== null && $player->name !== '') {
            return $player->name;
        }

        foreach ($this->identities($player) as $identity) {
            $name = $identity->meta['name'] ?? null;
            if (is_string($name) && $name !== '') {
                return $name;
            }
        }

        return __('profile.player.title') . ' #' . $player->id;
    }

    /** @return array<PlayerIdentity> */
    private function identities(Player $player): array
    {
        // The relation is not loaded on a player fetched by key.
        if ($player->identities === []) {
            $player->identities = [...PlayerIdentity::findAll(['player_id' => $player->id])];
        }

        return $player->identities;
    }

    /**
     * Ids that are public on the game side anyway; a site account id is not one of them.
     *
     * @return list<CardLine>
     */
    private function identityLines(Player $player): array
    {
        $lines = [];
        foreach ($this->identities($player) as $identity) {
            if (!isset(self::PUBLIC_TYPES[$identity->type])) {
                continue;
            }
            $lines[] = new CardLine(
                self::PUBLIC_TYPES[$identity->type],
                $identity->externalRef,
                url: $identity->type === PlayerIdentity::TYPE_STEAM
                    ? 'https://steamcommunity.com/profiles/' . $identity->externalRef
                    : null,
                order: 0,
            );
        }

        return $lines;
    }

    /**
     * @return array<string, array{title: string, icon: string, body: string}>
     */
    private function tabs(Player $player, ?User $viewer): array
    {
        $tabs = [];

        $overview = '';
        foreach (app(ProfileOverviewService::class)->allCards() as $card) {
            $body = $card instanceof PlayerScoped ? $this->scoped($card, $player) : null;
            if ($body !== null) {
                $overview .= (string) view('flute::partials.player-overview-card', [
                    'title' => $card->getTitle(),
                    'body' => $body,
                ]);
            }
        }
        if ($overview !== '') {
            $tabs['overview'] = ['title' => __('profile.player.overview'), 'icon' => '', 'body' => $overview];
        }

        foreach ($this->card->tabs($player, $viewer) as $entry) {
            $tabs[self::slug($entry['tab']->id)] = [
                'title' => __($entry['tab']->label),
                'icon' => $entry['tab']->icon,
                'body' => $entry['body'],
            ];
        }

        foreach (app(ProfileTabService::class)->getAllRegisteredTabs() as $tab) {
            if (!$tab instanceof ProfileTab || !$tab instanceof PlayerScoped) {
                continue;
            }
            $body = $this->scoped($tab, $player);
            if ($body !== null) {
                $tabs[self::slug($tab->getPath())] ??= [
                    'title' => __($tab->getTitle()),
                    'icon' => (string) $tab->getIcon(),
                    'body' => $body,
                ];
            }
        }

        return $tabs;
    }

    private function scoped(PlayerScoped $provider, Player $player): ?string
    {
        try {
            return $provider->forPlayer($player);
        } catch (Throwable $e) {
            logs()->warning('Player-scoped profile provider failed: ' . $e->getMessage(), [
                'provider' => $provider::class,
            ]);

            return null;
        }
    }

    private function hasResolver(IdentityRef $ref): bool
    {
        foreach ($this->registry->providersAs(
            SurfaceKeys::PLAYER_IDENTITY_RESOLVER,
            PlayerIdentityResolver::class,
        ) as $resolver) {
            if ($resolver->supports($ref)) {
                return true;
            }
        }

        return false;
    }

    private static function slug(string $id): string
    {
        return trim((string) preg_replace('/[^a-z0-9]+/i', '-', $id), '-');
    }
}
