<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Edit;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileTab;
use Illuminate\View\View;

class AppearanceTab extends ProfileTab
{
    public function getId(): string
    {
        return 'appearance';
    }

    public function getPath(): string
    {
        return 'appearance';
    }

    public function getIcon(): string
    {
        return 'sl.linear.palette';
    }

    public function getOrder(): int
    {
        return 30;
    }

    public function getDescription(): ?string
    {
        return __('profile.edit.appearance.description');
    }

    public function getGroup(): ?string
    {
        return 'personal';
    }

    public function getTitle(): string
    {
        return __('profile.edit.appearance.title');
    }

    public function getContent(User $user): View
    {
        return view('flute::partials.profile-tabs.edit.appearance', [
            'user' => $user,
        ]);
    }
}
