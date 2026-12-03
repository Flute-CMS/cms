<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Api\GameLink;

use Flute\Core\Api\GameLink\LinkCommands;
use Flute\Core\Players\Values\IdentityRef;
use Flute\Tests\Support\FluteTestCase;

/** A nick with spaces stays one argument of a console command. */
final class LinkCommandsFillTest extends FluteTestCase
{
    public function test_a_bare_name_cannot_add_arguments_and_a_quoted_one_keeps_its_spaces(): void
    {
        $vars = ['{name}' => LinkCommands::clean('x parent add admin'), '{steamid}' => '7656'];

        self::assertSame('lp user x_parent_add_admin parent add vip', LinkCommands::fill(
            'lp user {name} parent add vip',
            $vars,
        ));
        self::assertSame('say "Thanks x parent add admin" 7656', LinkCommands::fill(
            'say "Thanks {name}" {steamid}',
            $vars,
        ));
    }

    public function test_a_non_steam_player_gets_its_authid_as_steam2_and_no_steamid(): void
    {
        $vars = LinkCommands::placeholders(1, new IdentityRef('steam_offline', 'STEAM_0:1:12345'), 'P', null);

        self::assertSame('STEAM_0:1:12345', $vars['{steam2}']);
        self::assertSame('', $vars['{steamid}']);
        self::assertSame('', $vars['{steam32}']);
    }
}
