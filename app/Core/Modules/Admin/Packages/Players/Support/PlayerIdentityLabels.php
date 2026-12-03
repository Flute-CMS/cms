<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Players\Support;

use Flute\Core\Database\Entities\PlayerIdentity;

/**
 * Label and icon of an identity type; an unknown type shows its humanized name, never a raw i18n key.
 */
final class PlayerIdentityLabels
{
    public static function label(string $type): string
    {
        $key = 'admin-players.identity.' . $type;
        $label = __($key);

        return $label !== $key ? $label : ucfirst(str_replace(['_', '-'], ' ', $type));
    }

    public static function icon(string $type): string
    {
        return match ($type) {
            PlayerIdentity::TYPE_STEAM => 'si.brands.steam',
            PlayerIdentity::TYPE_MINECRAFT => 'tb.outline.brand-minecraft',
            PlayerIdentity::TYPE_USER => 'sl.linear.user-id',
            default => 'sl.linear.gamepad',
        };
    }
}
