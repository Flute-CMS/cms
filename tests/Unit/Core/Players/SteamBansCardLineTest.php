<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Database\Entities\PlayerIdentity;
use Flute\Core\Database\Entities\User;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Integrations\Steam\SteamBans;
use Flute\Core\Players\Surfaces\SteamBansCardLine;
use Flute\Core\Services\SteamService;
use Flute\Tests\Unit\Core\Integrations\ExternalApiTestCase;

final class SteamBansCardLineTest extends ExternalApiTestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    public function test_clean_account_reads_as_none(): void
    {
        self::assertSame(
            __('gamelink.steam_bans.none'),
            SteamBansCardLine::summary(new SteamBans(false, 0, 0, 0, false, 'none')),
        );
    }

    public function test_bans_are_listed_with_the_age_of_the_last_one(): void
    {
        $text = SteamBansCardLine::summary(new SteamBans(true, 2, 1, 1432, true, 'banned'));

        self::assertStringContainsString('2', $text);
        self::assertStringContainsString('1432', $text);
        self::assertSame(4, substr_count($text, ' · '));
    }

    public function test_only_a_staff_viewer_makes_steam_be_asked(): void
    {
        $api = $this->api([], register: fn(ExternalApiRegistry $registry) => $this->registerSteam(
            $registry,
            static fn(): string => 'KEY',
        ));
        $line = new SteamBansCardLine(new SteamService('KEY', $api));
        $player = new Player();
        $identity = new PlayerIdentity();
        $identity->type = PlayerIdentity::TYPE_STEAM;
        $identity->externalRef = '76561197960435530';
        $identity->player = $player;
        $player->identities = [$identity];
        $viewer = new User();
        $viewer->id = 987654;

        self::assertNull($line->provide($player, $viewer));
        self::assertNull($line->provide($player, null));
        self::assertSame([], $this->requests);
    }
}
