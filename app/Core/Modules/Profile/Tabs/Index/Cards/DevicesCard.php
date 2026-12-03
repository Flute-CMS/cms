<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Tabs\Index\Cards;

use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Auth\Services\SessionDeviceService;
use Flute\Core\Modules\Profile\Support\ProfileOverviewCard;

class DevicesCard extends ProfileOverviewCard
{
    // Old sessions pile up; «sign out everywhere» covers the ones past this.
    private const SHOWN = 8;

    public function getId(): string
    {
        return 'devices';
    }

    public function getSection(): string
    {
        return 'devices';
    }

    public function getTitle(): string
    {
        return __('profile.overview.devices_section.title');
    }

    public function getSubtitle(): ?string
    {
        return __('profile.overview.devices_section.subtitle');
    }

    public function getIcon(): string
    {
        return 'sl.linear.devices';
    }

    public function isWide(): bool
    {
        return true;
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
        $isOwner = user()->isLoggedIn() && user()->id === $user->id;
        // The device this very session is bound to (see SessionDeviceService).
        $currentId = $isOwner ? app(SessionDeviceService::class)->currentDeviceId() : null;

        $devices = collect($user->userDevices)
            ->sortByDesc(static fn($device) => $device->lastUsedAt?->getTimestamp() ?? 0)
            ->sortByDesc(static fn($device) => $device->id === $currentId)
            ->map(static fn($device) => [
                'id' => $device->id,
                'title' => self::describe((string) $device->deviceDetails),
                'raw' => (string) $device->deviceDetails,
                'ip' => self::maskIp((string) $device->ip),
                'mobile' => (bool) preg_match('/Android|iPhone|iPad|Mobile/i', (string) $device->deviceDetails),
                'current' => $currentId !== null && $device->id === $currentId,
                'lastUsedAt' => $device->lastUsedAt,
                'createdAt' => $device->createdAt,
            ])
            ->values();

        return view('flute::partials.profile.overview.devices', [
            'user' => $user,
            'devices' => $devices->take(self::SHOWN)->all(),
            'more' => max(0, $devices->count() - self::SHOWN),
            'tokens' => app(PersonalAccessTokenService::class)->listFor($user),
            'isOwner' => $isOwner,
        ])->render();
    }

    private static function maskIp(string $ip): string
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            $parts = explode('.', $ip);

            return $parts[0] . '.' . $parts[1] . '.*.*';
        }

        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return implode(':', array_slice(explode(':', $ip), 0, 3)) . ':*';
        }

        return $ip;
    }

    private static function describe(string $userAgent): string
    {
        $browsers = [
            'Edg/' => 'Edge',
            'OPR/' => 'Opera',
            'YaBrowser/' => 'Yandex',
            'Firefox/' => 'Firefox',
            'Chrome/' => 'Chrome',
            'Safari/' => 'Safari',
        ];

        $platforms = [
            'Android' => 'Android',
            'iPhone' => 'iOS',
            'iPad' => 'iPadOS',
            'Windows' => 'Windows',
            'Mac OS X' => 'macOS',
            'Linux' => 'Linux',
        ];

        $browser = null;
        foreach ($browsers as $needle => $name) {
            if (str_contains($userAgent, $needle)) {
                $browser = $name;

                break;
            }
        }

        $platform = null;
        foreach ($platforms as $needle => $name) {
            if (str_contains($userAgent, $needle)) {
                $platform = $name;

                break;
            }
        }

        $parts = array_filter([$browser, $platform]);

        return $parts === [] ? trim($userAgent) : implode(' · ', $parts);
    }
}
