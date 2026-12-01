<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Index\Cards;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileOverviewCard;

class SecurityCard extends ProfileOverviewCard
{
    public function getId(): string
    {
        return 'security';
    }

    public function getTitle(): string
    {
        return __('profile.overview.private_title');
    }

    public function getSubtitle(): ?string
    {
        return __('profile.overview.private_hint');
    }

    /** Seven facts read best as a two-column block below the tiles, not as a tall tile. */
    public function isWide(): bool
    {
        return true;
    }

    public function getIcon(): string
    {
        return 'sl.linear.lock';
    }

    public function getOrder(): int
    {
        return 10;
    }

    public function canView(User $user): bool
    {
        return (
            user()->isLoggedIn()
            && ( user()->id === $user->id || user()->can('admin.users') || user()->can('admin.users.view') )
        );
    }

    public function getContent(User $user): string
    {
        return view('flute::partials.profile.overview.security', ['user' => $user])->render();
    }
}
