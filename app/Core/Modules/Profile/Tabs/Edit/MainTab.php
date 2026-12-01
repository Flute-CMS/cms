<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Edit;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileTab;
use Illuminate\View\View;

class MainTab extends ProfileTab
{
    public function getId(): string
    {
        return 'main';
    }

    public function getPath(): string
    {
        return 'main';
    }

    public function getIcon(): string
    {
        return 'sl.linear.user';
    }

    public function getOrder(): int
    {
        return 10;
    }

    public function getDescription(): ?string
    {
        return __('profile.edit.profile.description');
    }

    public function getGroup(): ?string
    {
        return 'account';
    }

    public function getTitle(): string
    {
        return __('profile.edit.profile.title');
    }

    public function getContent(User $user): View
    {
        return view('flute::partials.profile-tabs.edit.main', [
            'user' => $user,
        ]);
    }
}
