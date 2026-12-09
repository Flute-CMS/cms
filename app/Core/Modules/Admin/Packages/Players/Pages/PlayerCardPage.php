<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Pages;

use Flute\Admin\Packages\Players\Handlers\MergePlayerAction;
use Flute\Admin\Packages\Players\Handlers\UnlinkIdentityAction;
use Flute\Admin\Packages\Players\Handlers\UnmergePlayerAction;
use Flute\Admin\Packages\Players\Support\MergeCandidates;
use Flute\Admin\Packages\Players\Support\PlayerExtensions;
use Flute\Admin\Packages\Players\Support\PlayerMergePanel;
use Flute\Admin\Packages\Players\Support\PlayerSummary;
use Flute\Admin\Packages\Players\Tables\PlayerCardTables;
use Flute\Admin\Packages\User\Support\UserPageActions;
use Flute\Admin\Packages\User\Surfaces\UserFormBuilder;
use Flute\Admin\Packages\User\Surfaces\UserRolesPanel;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\PlayerTimeline;
use Flute\Core\Players\Values\PlayerTab;

/**
 * One player record page, at /admin/players/{player}, or /admin/players/user/{user} for a site account without a players row.
 */
final class PlayerCardPage extends Page
{
    /** Fragment id of the whole page body; quick actions reload it after a change. */
    public const BODY = 'player-detail';

    private const GROUP_OTHER = 'other';

    private const GROUP_ACCOUNT = 'account';

    private const HISTORY_STEP = 20;

    private const HISTORY_MAX = 200;

    /** Rail sections in the order they stand. */
    private const GROUPS = [
        PlayerTab::GROUP_MONEY,
        PlayerTab::GROUP_MODERATION,
        PlayerTab::GROUP_GAME,
        PlayerTab::GROUP_PROGRESS,
        PlayerTab::GROUP_COMMUNITY,
        self::GROUP_OTHER,
        self::GROUP_ACCOUNT,
    ];

    public function title(): ?string
    {
        return 'admin-players.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.users.view';
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = UserPageActions::register(new ActionRegistry());

        $registry->register(
            ActionDescriptor::make('mergePlayer')
                ->authorize('admin.users')
                ->requiresElevation()
                ->handler(MergePlayerAction::class),
        );
        $registry->register(
            ActionDescriptor::make('unmergePlayer')
                ->authorize('admin.users')
                ->requiresElevation()
                ->handler(UnmergePlayerAction::class),
        );
        $registry->register(
            ActionDescriptor::make('unlinkIdentity')
                ->authorize('admin.users')
                ->requiresElevation()
                ->handler(UnlinkIdentityAction::class),
        );

        [$player, $user] = $this->subject($ctx);
        if ($player instanceof Player && isset($player->id)) {
            PlayerExtensions::actions(
                $registry,
                $ctx,
                $player,
                $user,
                (string) url(route('admin.players.show', ['player' => $player->id])),
            );
        }

        return $registry;
    }

    public function httpStatus(PageContext $ctx): int
    {
        return $this->subject($ctx)[0] instanceof Player ? 200 : 404;
    }

    public function schema(PageContext $ctx): Schema
    {
        [$player, $user] = $this->subject($ctx);

        if (!$player instanceof Player) {
            return Schema::make([
                Component::make('page-header', 'player-card-header')->props([
                    'title' => 'admin-players.title',
                    'icon' => 'sl.linear.user-circle',
                ]),
                Component::make('empty-state', 'player-not-found')
                    ->props([
                        'icon' => 'sl.linear.user-cross',
                        'title' => 'admin-players.not_found',
                        'description' => 'admin-players.not_found_text',
                    ])
                    ->child(Component::make('link', 'player-not-found-back')->props([
                        'label' => 'admin-players.back',
                        'href' => url('/admin/players'),
                        'icon' => 'sl.linear.arrow-left',
                        'variant' => 'secondary',
                    ])),
            ]);
        }

        $timeline = app(PlayerTimeline::class);
        $canManage = $ctx->can('admin.users');

        return Schema::make([
            Component::make('stack', self::BODY)
                ->props(['gap' => 'lg'])
                ->children([
                    $this->hero($ctx, $player, $user, $timeline),
                    $this->main($ctx, $player, $user, $timeline, $canManage),
                ]),
        ]);
    }

    /**
     * @return array{0: ?Player, 1: ?User}
     */
    private function subject(PageContext $ctx): array
    {
        $userId = (int) $ctx->routeParam('user', 0);
        if ($userId > 0) {
            $user = user()->find($userId);

            return (
                $user instanceof User ? [app(PlayerService::class)->playersOf($user)[0] ?? null, $user] : [null, null]
            );
        }

        $id = (int) $ctx->routeParam('player', 0);
        $player = $id > 0 ? Player::findByPK($id) : null;

        return $player instanceof Player ? [$player, PlayerService::linkedUser($player)] : [null, null];
    }

    private function hero(PageContext $ctx, Player $player, ?User $user, PlayerTimeline $timeline): Component
    {
        $roles = [];
        foreach ($user?->getSortedRoles() ?? [] as $role) {
            $roles[] = ['name' => (string) $role->name, 'color' => $role->color ?: null];
        }

        $self = $user !== null && user()->getCurrentUser()?->id === $user->id;

        return Component::make('raw', 'player-hero')->props([
            'html' => (string) view('admin::players.hero', [
                'player' => $player,
                'user' => $user,
                'badges' => $timeline->badges($player),
                'quickActions' => PlayerExtensions::header($ctx, $player),
                'roles' => $roles,
                'primary' => PlayerSummary::primaryIdentity($player, $user),
                'can' => [
                    'balance' => $user !== null && user()->canAdjustBalanceOf($user),
                    'payments' => $ctx->can('admin.payments'),
                    'roles' => $ctx->can('admin.users') && $ctx->can('admin.roles'),
                    'manage' => $ctx->can('admin.users'),
                    'self' => $self,
                ],
            ])->toHtml(),
        ]);
    }

    /**
     * The summary opens the card; everything else stands in the rail under the section it belongs to,
     * and a module section with nothing in it yet waits folded at the end of the rail.
     */
    private function main(
        PageContext $ctx,
        Player $player,
        ?User $user,
        PlayerTimeline $timeline,
        bool $canManage,
    ): Component {
        $groups = array_fill_keys(self::GROUPS, []);

        if ($user instanceof User) {
            $groups[PlayerTab::GROUP_MONEY][] = $this->tab('admin-players.tabs.money', [
                $this->card('player-payments', 'admin-players.sections.payments', [PlayerCardTables::payments($user)]),
                $this->card('player-ledger', 'admin-players.sections.ledger', [PlayerCardTables::ledger($user)]),
                ...(
                    user()->can('admin.payments')
                    && \Flute\Admin\Packages\Payment\Support\PaymentCharts::hasPaid(['user' => $user->id])
                        ? [\Flute\Admin\Packages\Payment\Support\PaymentCharts::revenueCard(
                            'player-spend',
                            'admin.chart.metrics.spend',
                            ['user' => $user->id],
                        )]
                        : []
                ),
            ]);
            $groups[PlayerTab::GROUP_MODERATION][] = $this->tab('admin-players.tabs.access', [
                $this->card('player-roles', 'admin-players.roles', [UserRolesPanel::table($user)->prop(
                    'emptyAction',
                    $ctx->can('admin.users') && $ctx->can('admin.roles')
                        ? [
                            'label' => 'admin-players.actions.role',
                            'icon' => 'sl.linear.shield-user',
                            'surface' => 'players.role',
                            'rowId' => $user->id,
                        ]
                        : null,
                )]),
                $this->card('player-bans', 'admin-players.sections.bans', [PlayerCardTables::bans($user)->prop(
                    'emptyLink',
                    isset($player->id)
                        ? [
                            'label' => 'admin-players.card.no_bans_link',
                            'icon' => 'sl.linear.shield-user',
                            'href' => (string) url('/staff', ['player' => $player->id]),
                        ]
                        : null,
                )]),
            ]);
        }

        // Only a persisted player: providers key their data by player id.
        // Bodies are asked for when a tab is opened or about to be: each is a module's own queries.
        foreach (isset($player->id) ? $timeline->tabs($player, false) : [] as $entry) {
            $slug = preg_replace('/[^a-z0-9]+/i', '-', $entry['tab']->id);
            $group = isset($groups[$entry['tab']->group]) ? $entry['tab']->group : self::GROUP_OTHER;
            $tab = $this->tab(
                $entry['tab']->label,
                [
                    Component::make('card', 'player-module-' . $slug)->children([
                        Component::make('lazy', 'player-module-body-' . $slug)->props([
                            'src' => (string) url('/admin/players/tab', [
                                'id' => $player->id,
                                'tab' => $entry['tab']->id,
                            ]),
                        ]),
                    ]),
                ],
                (string) $slug,
            );
            $count = $entry['tab']->count;
            if ($count !== null) {
                $tab->prop($count === 0 ? 'fold' : 'badge', $count === 0 ? true : $count);
            }
            $groups[$group][] = $tab;
        }

        // The forms would only answer 403 for an account above the actor's rank.
        if ($user instanceof User && $canManage && user()->canEditUser($user)) {
            $groups[self::GROUP_ACCOUNT][] = $this->tab('admin-players.tabs.account', [
                $this->card('player-account', 'admin-players.sections.profile', [
                    UserFormBuilder::mainForm($user, UserFormBuilder::surfaceAction('update', $user)),
                ]),
                ...UserFormBuilder::securityTab($user),
                ...UserFormBuilder::sessionsTab($user),
                ...UserFormBuilder::socialsTab($user),
            ]);
        }

        if ($canManage && isset($player->id)) {
            $candidates = MergeCandidates::forPlayer($player);
            $merge = $this->tab('admin-players.tabs.merge', PlayerMergePanel::components($player, $candidates));
            if ($candidates !== []) {
                $merge->prop('badge', count($candidates));
            }
            $groups[self::GROUP_ACCOUNT][] = $merge;
        }

        $tabs = [
            $this->tab('admin-players.tabs.overview', [
                $this->card('player-summary', 'admin-players.card.summary', [
                    Component::make('fact-list', 'player-facts')->props([
                        'items' => PlayerSummary::facts($player, $user, static fn(string $p): bool => $ctx->can($p)),
                        'layout' => 'tiles',
                    ]),
                ]),
                Component::make('split', 'player-overview')
                    ->props(['side' => 'sm', 'compact' => true])
                    ->children([
                        $this->card(
                            'player-timeline',
                            'admin-players.sections.activity',
                            $this->history($ctx, $player, $timeline, $user),
                        ),
                        ...$this->side($ctx, $player, $user, $canManage),
                    ]),
            ]),
        ];
        foreach ($groups as $key => $members) {
            foreach ($members as $member) {
                if (!$member->getProp('fold')) {
                    $member->prop('group', 'admin-players.groups.' . $key);

                    break;
                }
            }
            array_push($tabs, ...$members);
        }

        return Component::make('tabs', 'player-detail-tabs')
            ->props([
                'layout' => 'side',
                'search' => 'admin-players.rail.search',
                'foldLabel' => 'admin-players.rail.empty',
            ])
            ->children($tabs);
    }

    /**
     * @param list<Component> $children
     */
    private function tab(string $label, array $children, ?string $key = null): Component
    {
        // A named key gives the section a readable address (#tab-money) that survives modules adding sections.
        return Component::make('tab')
            ->props(['label' => $label, 'key' => $key ?? (string) preg_replace('/^.*\./', '', $label)])
            ->child(Component::make('stack', null)->props(['gap' => 'lg'])->children($children));
    }

    /**
     * @return list<Component>
     */
    private function side(PageContext $ctx, Player $player, ?User $user, bool $canManage): array
    {
        $cards = [];

        if (!$user instanceof User) {
            $cards[] = Component::make('alert', 'player-no-account')->props([
                'variant' => 'info',
                'icon' => 'sl.linear.link-broken',
                'title' => 'admin-players.no_account_title',
                'text' => 'admin-players.no_account_text',
            ]);
        }

        $cards[] = $this->card('player-account-facts', 'admin-players.card.account', [
            Component::make('fact-list', 'player-account-facts-list')->props([
                'items' => PlayerSummary::account($player, $user),
            ]),
        ]);

        $cards[] = $this->card('player-identities', 'admin-players.sections.linked', [
            Component::make('raw', 'player-identities-list')->props([
                'html' => (string) view('admin::players.identities', [
                    'identities' => PlayerSummary::identities($player),
                    'canUnlink' => $canManage && $user instanceof User,
                ])->toHtml(),
            ]),
        ]);

        return $cards;
    }

    /**
     * @param list<Component> $children
     */
    private function card(string $id, string $title, array $children): Component
    {
        return Component::make('card', $id)->props(['title' => $title])->children($children);
    }

    /**
     * The latest events, and a way to the older ones: each step shows twenty more.
     *
     * @return list<Component>
     */
    private function history(PageContext $ctx, Player $player, PlayerTimeline $timeline, ?User $user): array
    {
        $shown = min(self::HISTORY_MAX, max(self::HISTORY_STEP, (int) $ctx->input('history')));
        // Fetched wider than shown: the money events are cut out of the page after it is read.
        $events = PlayerCardTables::withoutMoney($timeline->events($player, [], $shown + 40), $shown, $user);
        $children = [PlayerCardTables::timeline($events)];

        if ($events['hasMore'] && $shown < self::HISTORY_MAX) {
            $children[] = Component::make('link', 'player-timeline-more')->props([
                'label' => 'admin-players.more',
                'href' => url((string) request()->getPathInfo(), ['history' => $shown + self::HISTORY_STEP]),
                'icon' => 'sl.linear.alt-arrow-down',
                'variant' => 'secondary',
            ]);
        }

        return $children;
    }
}
