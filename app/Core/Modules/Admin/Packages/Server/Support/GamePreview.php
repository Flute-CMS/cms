<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Server\Support;

/**
 * The one-line blurb shown as a game tile's tooltip.
 */
final class GamePreview
{
    public static function about(string $mod): string
    {
        $key = 'admin-server.add.game.about.' . $mod;
        $text = __($key);

        return $text !== $key ? $text : '';
    }
}
