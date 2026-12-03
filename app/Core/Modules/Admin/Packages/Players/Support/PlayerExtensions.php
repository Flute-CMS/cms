<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Support;

use Flute\Admin\Packages\Players\Surfaces\PlayerActionSurface;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\User;
use Flute\Core\Players\PlayerCard;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Support\FluteRequest;

/**
 * Quick actions modules add to the player page.
 */
final class PlayerExtensions
{
    /** Module actions that stand in the header row; every action is also an item of the page's action menu. */
    private const LEAD = 2;

    /**
     * Module actions of the page header, none for an admin who cannot manage players: `lead` are the first that are
     * not secondary, `menu` is all of them. One with fields opens them in a window first.
     *
     * @return array{lead: list<array<string, mixed>>, menu: list<array<string, mixed>>}
     */
    public static function header(PageContext $ctx, Player $player): array
    {
        if (!isset($player->id) || !$ctx->can('admin.users')) {
            return ['lead' => [], 'menu' => []];
        }

        $menu = [];
        $lead = [];
        foreach (self::runnable(app(PlayerCard::class), $player, user()->getCurrentUser(), $ctx) as $entry) {
            $action = $entry['action'];
            $item = [
                'label' => $action->label,
                'icon' => $action->icon,
                'danger' => $action->variant === 'danger',
                'attrs' => $action->fields === []
                    ? [
                        'data-flute-action' => $action->id,
                        'data-confirm' => $action->confirm ? __((string) $action->prompt()) : null,
                    ]
                    : [
                        'data-flute-surface-open' => PlayerActionSurface::ID,
                        'data-surface-params' => PlayerActionSurface::params($action),
                    ],
            ];
            $menu[] = $item;
            if (!$action->secondary && count($lead) < self::LEAD) {
                $lead[] = $item;
            }
        }

        return ['lead' => $lead, 'menu' => $menu];
    }

    /**
     * The action whose form the window asks, under the page's own gate; null when it has no fields or is not this viewer's.
     *
     * @return null|array{action: QuickAction, provider: \Flute\Core\Players\Contracts\PlayerQuickAction}
     */
    public static function asked(PageContext $ctx, Player $player, string $id): ?array
    {
        foreach (self::runnable(app(PlayerCard::class), $player, user()->getCurrentUser(), $ctx) as $entry) {
            if ($entry['action']->id === $id && $entry['action']->fields !== []) {
                return $entry;
            }
        }

        return null;
    }

    /**
     * A link or a fragment is offered on the site only: the admin card has nowhere to open it.
     *
     * @return list<array{action: QuickAction, provider: \Flute\Core\Players\Contracts\PlayerQuickAction}>
     */
    private static function runnable(PlayerCard $card, Player $player, ?User $viewer, PageContext $ctx): array
    {
        return array_values(array_filter(
            $card->actions($player, $viewer, self::gate($ctx), true),
            static fn(array $entry): bool => $entry['action']->runs(),
        ));
    }

    /**
     * Each needs manage-players on top of its provider's permission, and edit rights on the linked account.
     *
     * @param string $pageUrl where the admin lands after an action that answered with no result of its own
     * @param null|callable(): FluteRequest $request
     */
    public static function actions(
        ActionRegistry $registry,
        PageContext $ctx,
        Player $player,
        ?User $linked,
        string $pageUrl,
        ?PlayerCard $card = null,
        ?User $viewer = null,
        ?callable $request = null,
    ): ActionRegistry {
        if (!isset($player->id)) {
            return $registry;
        }

        $card ??= app(PlayerCard::class);
        $viewer ??= function_exists('user') ? user()->getCurrentUser() : null;
        $request ??= static fn(): FluteRequest => request();

        foreach (self::runnable($card, $player, $viewer, $ctx) as $entry) {
            $action = $entry['action'];
            // A module never replaces an action of the page itself; one with fields runs from its form only.
            if ($registry->has($action->id) || $action->fields !== []) {
                continue;
            }

            $provider = $entry['provider'];
            $registry->register(ActionDescriptor::make($action->id)
                ->authorize('admin.users')
                ->authorizeRecord(static fn(): ?object => $linked, 'users.edit', 'admin.users')
                ->requiresElevation($action->elevated)
                ->handler(static function () use ($provider, $player, $request, $pageUrl): ActionResult {
                    $outcome = $provider->handle($player, $request());

                    if ($outcome instanceof ActionResult) {
                        return $outcome;
                    }

                    $result = ActionResult::make()->location($pageUrl);

                    return is_string($outcome) && $outcome !== '' ? $result->toast($outcome) : $result;
                }));
        }

        return $registry;
    }

    /** @return callable(string): bool */
    private static function gate(PageContext $ctx): callable
    {
        return static fn(string $permission): bool => $ctx->can($permission);
    }
}
