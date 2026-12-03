<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use Flute\Admin\Packages\Server\Support\ServerAuditor;
use Flute\Tests\Support\FluteTestCase;

final class ServerAuditorMaskTest extends FluteTestCase
{
    public function test_secret_commands_keep_only_their_name_and_drop_the_reply(): void
    {
        self::assertSame(['rcon_password ***', null], ServerAuditor::loggable('rcon_password hunter2', 'ok'));
        self::assertSame(['sv_password', null], ServerAuditor::loggable('sv_password', '"sv_password" = "hunter2"'));
        self::assertSame(
            ['css_flute_setup ***', null],
            ServerAuditor::loggable('css_flute_setup https://x t0ken', null),
        );
        self::assertSame(['sv_setsteamaccount ***', null], ServerAuditor::loggable('sv_setsteamaccount GSLT123', null));
    }

    public function test_ordinary_commands_are_logged_as_sent(): void
    {
        self::assertSame(['status', 'hostname: x'], ServerAuditor::loggable(' status ', 'hostname: x'));
    }
}
