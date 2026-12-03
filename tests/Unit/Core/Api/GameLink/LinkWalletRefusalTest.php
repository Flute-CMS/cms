<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Api\GameLink;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\LinkWallet;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Tests\Support\FluteTestCase;

/** A module's rule stops a balance debit on its servers before anything is written. */
final class LinkWalletRefusalTest extends FluteTestCase
{
    public function test_a_refusing_rule_answers_charge_disabled(): void
    {
        $wallet = new LinkWallet();
        $wallet->refuseOn(static fn(Server $server): bool => $server->mod === 'example');
        $server = new Server();
        $server->mod = 'example';

        try {
            $wallet->charge(new User(), 10.0, 'VIP', 'menu:vip', $server, once: 'k');
            self::fail('the charge went through');
        } catch (ApiException $e) {
            self::assertSame('charge_disabled', $e->errorCode);
        }
    }
}
