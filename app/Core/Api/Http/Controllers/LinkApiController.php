<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Api\GameLink\LinkGuard;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Api\GameLink\LinkLiveState;
use Flute\Core\Api\GameLink\Menu\MenuContext;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Core\Support\FluteRequest;

/**
 * Base of the GameLink endpoints: the server comes from {@see LinkGuard}.
 */
abstract class LinkApiController extends ApiController
{
    public const SETTING_ALLOW_CHARGE = 'link_allow_charge';
    public const SETTING_ALLOW_LOGIN = LinkAccounts::SETTING_ALLOW_LOGIN;

    protected function linkServer(FluteRequest $request): Server
    {
        $server = $request->attributes->get(LinkGuard::ATTRIBUTE);

        return $server instanceof Server ? $server : app(LinkGuard::class)->server($request);
    }

    /** Parse an identity that is about to act as its linked account. */
    protected function trustedIdentity(Server $server, mixed $raw): IdentityRef
    {
        $identities = app(LinkIdentity::class);
        $ref = $identities->parseFor($server, $raw);

        return $identities->trustsAccount($server, $ref) ? $ref : throw ApiException::identityUnverified();
    }

    protected function menuContext(Server $server, IdentityRef $identity, string $name, string $locale): MenuContext
    {
        // An unauthenticated name sees the menu as a guest: it must not spend or read the account it claims.
        $user = app(LinkIdentity::class)->trustsAccount($server, $identity)
            ? app(LinkAccounts::class)->userFor($identity)
            : null;
        $state = LinkLiveState::get($server->id) ?? [];
        if ($name === '') {
            foreach ((array) ( $state['players'] ?? [] ) as $player) {
                if (( $player['identity'] ?? null ) === LinkIdentity::toWire($identity)) {
                    $name = (string) $player['name'];
                }
            }
        }

        $locale = preg_match('/^[a-z]{2}(-[A-Za-z]{2})?$/', $locale) ? $locale : (string) config('lang.locale', 'en');

        return new MenuContext(
            $server,
            $identity,
            $user,
            $name !== '' ? $name : $identity->value,
            $locale,
            (string) ( $state['platform']['game'] ?? '' ),
            (array) ( $state['platform']['menu'] ?? [] ),
        );
    }
}
