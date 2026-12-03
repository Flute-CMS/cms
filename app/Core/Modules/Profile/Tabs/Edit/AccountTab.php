<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Edit;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileEditData;
use Flute\Core\Modules\Profile\Support\ProfileTab;
use Illuminate\View\View;

class AccountTab extends ProfileTab
{
    public function getId(): string
    {
        return 'account';
    }

    public function getPath(): string
    {
        return 'account';
    }

    public function getIcon(): string
    {
        return 'sl.linear.shield-check';
    }

    public function getOrder(): int
    {
        return 5;
    }

    public function getDescription(): ?string
    {
        return __('profile.edit.account.description');
    }

    public function getGroup(): ?string
    {
        return 'account';
    }

    public function getTitle(): string
    {
        return __('profile.edit.account.title');
    }

    public function getContent(User $user): View
    {
        return view('flute::partials.profile-tabs.edit.account', [
            'user' => $user,
            'devices' => ProfileEditData::devices($user),
        ]);
    }
}
