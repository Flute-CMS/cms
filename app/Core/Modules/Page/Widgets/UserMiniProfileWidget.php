<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Widgets;

class UserMiniProfileWidget extends AbstractWidget
{
    public function getName(): string
    {
        return 'widgets.user_mini_profile';
    }

    public function getIcon(): string
    {
        return 'sl.linear.user-circle';
    }

    public function render(array $settings): ?string
    {
        $user = user()->getCurrentUser();

        return view('flute::widgets.user-mini-profile', [
            'user' => $user,
            'settings' => $settings,
        ])->render();
    }

    public function getCategory(): string
    {
        return 'users';
    }

    public function getDescription(): string
    {
        return 'widgets.user_mini_profile_desc';
    }

    public function getDefaultWidth(): int
    {
        return 3;
    }
}
