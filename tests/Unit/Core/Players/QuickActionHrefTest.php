<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Players;

use Flute\Core\Players\Values\QuickAction;
use PHPUnit\Framework\TestCase;

final class QuickActionHrefTest extends TestCase
{
    public function test_a_link_names_where_it_wants_the_place_of_its_button(): void
    {
        $action = new QuickAction('r', 'R', url: '/reports/new?target=5&server_id={server_id}&msg={message_id}#form');

        self::assertSame('/reports/new?target=5&server_id=3&msg=a%20b#form', $action->href([
            'player' => 5,
            'server_id' => 3,
            'message_id' => 'a b',
            'source' => 'reports',
        ]));
        self::assertSame('/reports/new?target=5&server_id=&msg=#form', $action->href(), 'no place, no value');
        self::assertSame('/reports/new?target=5&server_id=&msg=#form', $action->href(['server_id' => ['x']]));
    }

    public function test_a_link_that_asks_for_nothing_stays_as_written(): void
    {
        $place = ['server_id' => 3];

        foreach (['/players/5', 'https://steamcommunity.com/profiles/1', '/x?a={unknown}'] as $url) {
            self::assertSame($url, ( new QuickAction('s', 'S', url: $url) )->href($place));
        }
        self::assertNull(( new QuickAction('s', 'S') )->href($place));
    }
}
