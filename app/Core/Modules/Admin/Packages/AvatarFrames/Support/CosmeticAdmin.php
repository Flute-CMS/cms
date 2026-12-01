<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Support;

use Flute\Admin\UI\Schema\Component;
use Flute\Core\Enums\CosmeticKind;

/** Shared bits of the cosmetics catalogue screens: per-kind URLs, the tab strip, price text. */
final class CosmeticAdmin
{
    public const URLS = [
        'frame' => '/admin/avatar-frames',
        'profile_frame' => '/admin/profile-frames',
        'effect' => '/admin/profile-effects',
        'nick_style' => '/admin/nickname-styles',
    ];

    public const MAX_PRICE = 1_000_000.0;

    public static function url(CosmeticKind $kind): string
    {
        return self::URLS[$kind->value];
    }

    public static function tabs(): Component
    {
        $tabs = [];
        foreach (CosmeticKind::cases() as $kind) {
            if ($kind->enabled()) {
                $tabs[] = ['label' => 'admin-avatar-frames.kinds.' . $kind->value . '.tab', 'href' => self::url($kind)];
            }
        }

        $tabs[] = ['label' => 'admin-avatar-frames.kinds.packs_tab', 'href' => '/admin/cosmetic-packs'];

        return Component::make('page-tabs', 'cosmetics-tabs')->props(['tabs' => $tabs]);
    }

    public static function price(float $price): string
    {
        return $price > 0 ? self::money($price) : __('admin-avatar-frames.price.free');
    }

    public static function money(float $amount): string
    {
        return number_format($amount, fmod($amount, 1.0) === 0.0 ? 0 : 2, '.', ' ') . ' ' . config('lk.currency_view');
    }

    public static function parsePrice(mixed $raw): float
    {
        $price = is_numeric($raw) ? (float) $raw : 0.0;

        return round(min(self::MAX_PRICE, max(0.0, $price)), 2);
    }
}
