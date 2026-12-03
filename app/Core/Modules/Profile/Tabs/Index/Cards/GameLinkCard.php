<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Index\Cards;

use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileOverviewCard;

/** Asks the owner to link a game account while none is linked. */
final class GameLinkCard extends ProfileOverviewCard
{
    public function getId(): string
    {
        return 'gamelink';
    }

    public function getTitle(): string
    {
        return __('gamelink.profile.title');
    }

    public function getIcon(): string
    {
        return 'sl.linear.gamepad';
    }

    public function getOrder(): int
    {
        return 40;
    }

    public function canView(User $user): bool
    {
        return user()->getCurrentUser()?->id === $user->id && app(LinkAccounts::class)->needsLink($user);
    }

    public function getContent(User $user): string
    {
        if (!$this->canView($user)) {
            return '';
        }
        template()->addNamespace('gamelink', path('app/Core/Api/GameLink/Resources/views'));

        return (string) view('gamelink::profile-card');
    }
}
