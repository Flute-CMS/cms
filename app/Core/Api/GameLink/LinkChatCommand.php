<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink;

/** The in-game link command as a player types it: SourceMod-style chats take `!`, the rest `/`. */
final class LinkChatCommand
{
    private const BANG_GAMES = ['730', '240', '440', '550', '4000'];

    public static function of(string $game): string
    {
        return ( in_array($game, self::BANG_GAMES, true) ? '!' : '/' ) . 'link';
    }
}
