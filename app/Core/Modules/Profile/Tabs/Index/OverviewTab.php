<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Index;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileTab;

class OverviewTab extends ProfileTab
{
    public function getId(): string
    {
        return 'overview';
    }

    public function getPath(): string
    {
        return 'overview';
    }

    public function getIcon(): string
    {
        return 'sl.linear.user-id';
    }

    public function getTitle(): string
    {
        return __('profile.overview.title');
    }

    public function getDescription(): ?string
    {
        return __('profile.overview.description');
    }

    public function getOrder(): int
    {
        return 0;
    }

    public function getContent(User $user): string
    {
        return view('flute::partials.profile.overview', ['user' => $user])->render();
    }
}
