<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\ServerQuery\GameCatalog;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class GameNamesTest extends IntegrationTestCase
{
    public function test_game_names_follow_the_language_and_fall_back_to_the_catalog(): void
    {
        $this->bootApp('/');

        app()->setLang('ru');
        $names = GameCatalog::names();
        self::assertSame('SA-MP', $names['samp']);
        self::assertSame('GTA 5', $names['gta5']);
        self::assertSame('Игры и моды на Half-Life', $names['all_hl_games_mods']);
        self::assertSame('Rust', $names[252490]);
        self::assertSame('', $names['other']);

        app()->setLang('en');
        self::assertSame('GTA V', GameCatalog::names()['gta5']);
    }
}
