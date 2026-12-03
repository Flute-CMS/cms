<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Edit;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Support\ProfileTab;
use Illuminate\View\View;

class PaymentsTab extends ProfileTab
{
    public function getId(): string
    {
        return 'payments';
    }

    public function getPath(): string
    {
        return 'payments';
    }

    public function getIcon(): string
    {
        return 'sl.linear.wallet';
    }

    public function getDescription(): ?string
    {
        return __('profile.edit.finance.description');
    }

    public function getGroup(): ?string
    {
        return 'billing';
    }

    public function getTitle(): string
    {
        return __('profile.edit.finance.title');
    }

    public function isFullWidth(): bool
    {
        return true;
    }

    public function getContent(User $user): View
    {
        return view('flute::partials.profile-tabs.edit.finance', [
            'user' => $user,
        ]);
    }
}
