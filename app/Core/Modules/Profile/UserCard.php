<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Contracts\UserCardAction;
use Flute\Core\Modules\Profile\Contracts\UserCardLine;
use Flute\Core\Modules\Profile\Contracts\UserMenuItem;
use Flute\Core\Modules\Profile\Contracts\UserSettingsSection;
use Flute\Core\Modules\Profile\Values\MenuItem;
use Flute\Core\Players\Values\Audience;
use Flute\Core\Players\Values\CardLine;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Surfaces\Attributes\UserCardAction as UserCardActionMark;
use Flute\Core\Surfaces\Concerns\CollectsProviders;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;

/**
 * What modules add to a user wherever the site shows one: mini-profile rows, actions,
 * account-menu entries, settings sections. `$can` defaults to the viewer's own rights.
 */
final class UserCard
{
    use CollectsProviders;

    /** Wire surface that runs {@see UserCardAction}s. */
    public const ACTIONS_SURFACE = 'user.actions';

    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /**
     * @param null|callable(string): bool $can
     * @return list<CardLine>
     */
    public function lines(User $subject, ?User $viewer, ?callable $can = null): array
    {
        $can ??= Audience::gate($viewer);
        $owner = Audience::isOwner($viewer, $subject);
        $staff = Audience::isStaff($can);

        $lines = $this->collect(
            $this->registry,
            SurfaceKeys::USER_CARD_LINE,
            UserCardLine::class,
            $can,
            static function (UserCardLine $provider) use ($subject, $viewer, $owner, $staff): ?CardLine {
                $line = $provider->provide($subject, $viewer);

                return $line !== null && Audience::allows($line->visibility, $owner, $staff) ? $line : null;
            },
        );
        usort($lines, static fn(CardLine $a, CardLine $b): int => $a->order <=> $b->order);

        return $lines;
    }

    /**
     * Actions this viewer may take over this user. Built again for the request that runs
     * one, so an action its provider no longer offers cannot be reached by name.
     *
     * @param null|callable(string): bool $can
     * @return list<array{action: QuickAction, provider: UserCardAction}>
     */
    public function actions(User $subject, ?User $viewer, ?callable $can = null): array
    {
        $can ??= Audience::gate($viewer);
        $owner = Audience::isOwner($viewer, $subject);
        $staff = Audience::isStaff($can);

        $actions = $this->collect(
            $this->registry,
            SurfaceKeys::USER_CARD_ACTION,
            UserCardAction::class,
            $can,
            static function (UserCardAction $provider) use ($subject, $viewer, $owner, $staff): ?array {
                $action = $provider->getAction($subject, $viewer);

                return (
                    $action !== null && Audience::allows($action->visibility, $owner, $staff)
                        ? ['action' => $action, 'provider' => $provider]
                        : null
                );
            },
        );
        usort($actions, static fn(array $a, array $b): int => $a['action']->order <=> $b['action']->order);

        return $actions;
    }

    /**
     * Could this viewer get any action over this user? Read from what the providers declare
     * (`permission`, `audience` of `#[UserCardAction]`), without asking any of them — for a list that
     * shows a menu per row and loads its items when one is opened.
     *
     * @param null|callable(string): bool $can
     */
    public function offers(User $subject, ?User $viewer, ?callable $can = null): bool
    {
        if ($viewer === null) {
            return false;
        }
        $can ??= Audience::gate($viewer);
        $owner = Audience::isOwner($viewer, $subject);
        $staff = Audience::isStaff($can);
        foreach ($this->registry->declared(SurfaceKeys::USER_CARD_ACTION, $can) as $declared) {
            $audience = $declared instanceof UserCardActionMark ? $declared->audience : null;
            if ($audience === null || Audience::allows($audience, $owner, $staff)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param null|callable(string): bool $can
     * @return list<MenuItem>
     */
    public function menu(User $user, ?callable $can = null): array
    {
        $items = $this->collect(
            $this->registry,
            SurfaceKeys::USER_MENU_ITEM,
            UserMenuItem::class,
            $can ?? Audience::gate($user),
            static fn(UserMenuItem $provider): ?MenuItem => $provider->provide($user),
        );
        usort($items, static fn(MenuItem $a, MenuItem $b): int => $a->order <=> $b->order);

        return $items;
    }

    /**
     * Sections of one settings tab (null = every tab), in registration order.
     *
     * @param callable(string): bool $can
     * @return list<UserSettingsSection>
     */
    public function settingsSections(?string $tab, callable $can): array
    {
        return $this->collect(
            $this->registry,
            SurfaceKeys::USER_SETTINGS_SECTION,
            UserSettingsSection::class,
            $can,
            static fn(UserSettingsSection $section): ?UserSettingsSection => $tab === null || $section->tab() === $tab
                ? $section
                : null,
        );
    }
}
