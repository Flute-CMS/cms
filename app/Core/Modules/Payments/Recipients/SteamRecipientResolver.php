<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Recipients;

use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\Payments\Contracts\PaymentRecipientResolver;
use Flute\Core\Players\PlayerService;
use Flute\Core\Players\SteamId;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Site account behind a SteamID. A player without one reads as "not found", so the form does not reveal who played on the servers.
 * Vanity URLs (/id/name) need the Steam Web API and are not read.
 */
final class SteamRecipientResolver implements PaymentRecipientResolver
{
    public function key(): string
    {
        return 'steam';
    }

    public function label(): string
    {
        return __('lk.recipient.steam.label');
    }

    public function icon(): string
    {
        return 'si.brands.steam';
    }

    public function placeholder(): string
    {
        return __('lk.recipient.steam.placeholder');
    }

    public function hint(): ?string
    {
        return __('lk.recipient.steam.hint');
    }

    public function normalize(string $input): ?string
    {
        $input = trim($input);

        if (preg_match('~steamcommunity\.com/profiles/(7656(?:119|120)\d{10})~i', $input, $m)) {
            return $m[1];
        }

        return SteamId::toSteam64($input);
    }

    public function resolve(string $normalized): ?User
    {
        $player = app(PlayerService::class)->resolvePlayer(new IdentityRef(PlayerIdentity::TYPE_STEAM, $normalized));
        $user = $player !== null ? PlayerService::linkedUser($player) : null;

        if ($user === null) {
            $link = UserSocialNetwork::query()
                ->with('socialNetwork')
                ->where('socialNetwork.key', 'Steam')
                ->where('value', $normalized)
                ->fetchOne();
            $user = $link instanceof UserSocialNetwork ? $link->user : null;
        }

        return $user;
    }
}
