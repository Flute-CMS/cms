<?php

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;

if (!function_exists('player_for_user')) {
    /**
     * Player linked to a site account (identity type=user), or null before the account is backfilled.
     */
    function player_for_user(User|int $user): ?Player
    {
        $id = $user instanceof User ? $user->id : $user;

        return PlayerIdentity::findOne([
            'type' => PlayerIdentity::TYPE_USER,
            'externalRef' => (string) $id,
        ])?->player;
    }
}

if (!function_exists('user_for_player')) {
    /**
     * Site account behind a player, or null for game-only players.
     */
    function user_for_player(Player|int $player): ?User
    {
        $id = $player instanceof Player ? $player->id : $player;

        $identity = PlayerIdentity::findOne([
            'player_id' => $id,
            'type' => PlayerIdentity::TYPE_USER,
        ]);

        if ($identity === null || !ctype_digit($identity->externalRef)) {
            return null;
        }

        return User::findByPK((int) $identity->externalRef);
    }
}
