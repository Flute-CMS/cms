<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Edit;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileEditData;
use Flute\Core\Modules\Profile\Support\ProfileTab;
use Illuminate\View\View;

class NotificationsTab extends ProfileTab
{
    public function getId(): string
    {
        return 'notifications';
    }

    public function getPath(): string
    {
        return 'notifications';
    }

    public function getIcon(): string
    {
        return 'sl.linear.bell';
    }

    public function getDescription(): ?string
    {
        return __('profile.edit.notifications.description');
    }

    public function getGroup(): ?string
    {
        return 'personal';
    }

    public function getTitle(): string
    {
        return __('profile.edit.notifications.title');
    }

    public function getOrder(): int
    {
        return 90;
    }

    public function getContent(User $user): View
    {
        return view('flute::partials.profile-tabs.edit.notifications', [
            'user' => $user,
            ...ProfileEditData::notifications($user),
        ]);
    }
}
