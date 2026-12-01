<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Widgets;

use DateTimeImmutable;
use Flute\Core\Database\Entities\User;
use Flute\Core\Support\ElapsedTime;

class UsersOnlineWidget extends AbstractWidget
{
    protected const CACHE_TIME = 30;

    public function getName(): string
    {
        return 'widgets.users_online';
    }

    public function getIcon(): string
    {
        return 'sl.linear.user-circle';
    }

    public function render(array $settings): string
    {
        $maxDisplay = $settings['max_display'] ?? 10;
        $cacheKey = 'flute.widget.users_online.' . $maxDisplay;

        $users = cache()->callback(
            $cacheKey,
            static fn() => User::query()
                ->where('last_logged', '>=', ElapsedTime::shift(new DateTimeImmutable(), -600))
                ->where('hidden', false)
                ->orderBy(['last_logged' => 'DESC'])
                ->limit($maxDisplay)
                ->fetchAll(),
            self::CACHE_TIME,
        );

        return view('flute::widgets.users-online', [
            'users' => $users,
            'display_type' => $settings['display_type'] ?? 'text',
            'max_display' => $maxDisplay,
        ])->render();
    }

    public function getSettings(): array
    {
        return [
            'display_type' => 'text',
            'max_display' => 10,
        ];
    }

    public function hasSettings(): bool
    {
        return true;
    }

    public function renderSettingsForm(array $settings): string|bool
    {
        return view('flute::widgets.settings.users-display', ['settings' => $settings])->render();
    }

    public function getCategory(): string
    {
        return 'users';
    }

    public function getDescription(): string
    {
        return 'widgets.users_online_desc';
    }

    public function getCacheTime(): int
    {
        return self::CACHE_TIME;
    }

    public function getDefaultWidth(): int
    {
        return 3;
    }

    public function saveSettings(array $input): array
    {
        return [
            'display_type' => $input['display_type'] ?? 'text',
            'max_display' => (int) ( $input['max_display'] ?? 10 ),
        ];
    }
}
