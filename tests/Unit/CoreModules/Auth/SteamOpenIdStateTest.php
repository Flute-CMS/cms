<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Auth;

use Flute\Tests\Support\FluteTestCase;
use Hybridauth\Provider\HttpsSteam;

/**
 * Steam has no `state`: the fs_state nonce pins the round-trip to the session (login CSRF).
 */
final class SteamOpenIdStateTest extends FluteTestCase
{
    protected function setUp(): void
    {
        parent::setUp();

        require_once $this->projectPath('app/Core/Modules/Auth/Hybrid/HttpsSteam.php');
    }

    public function test_matching_state_is_accepted(): void
    {
        self::assertTrue(HttpsSteam::stateMatches('abc123', 'abc123'));
    }

    public function test_missing_or_foreign_state_is_rejected(): void
    {
        // Victim session never started a Steam round-trip.
        self::assertFalse(HttpsSteam::stateMatches(null, 'attacker-state'));
        self::assertFalse(HttpsSteam::stateMatches('', ''));
        // Attacker's nonce in the replayed callback URL.
        self::assertFalse(HttpsSteam::stateMatches('victim-state', 'attacker-state'));
        // Callback without the parameter, or an array-smuggled one.
        self::assertFalse(HttpsSteam::stateMatches('victim-state', null));
        self::assertFalse(HttpsSteam::stateMatches('victim-state', ['victim-state']));
    }
}
