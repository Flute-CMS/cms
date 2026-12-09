<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Moderation;

use Flute\Core\Moderation\Contracts\StaffDeskAction;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxClaims;
use Flute\Core\Moderation\InboxHistory;
use Flute\Core\Moderation\InboxTally;
use Flute\Core\Moderation\QueueReader;
use Flute\Core\Moderation\StaffDesk;
use Flute\Core\Moderation\StaffLists;
use Flute\Core\Players\Actor;
use Flute\Core\Players\Values\QuickAction;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

final class StaffDeskActionsTest extends FluteTestCase
{
    public function test_header_buttons_are_gated_ordered_and_a_failing_one_is_left_out(): void
    {
        $registry = new SurfaceRegistry();
        $history = new InboxHistory(new AuditLogService());
        $inbox = new Inbox($registry, new InboxClaims($history), $history);
        $desk = new StaffDesk(
            $inbox,
            new QueueReader($inbox),
            new StaffLists($inbox, $history),
            new InboxClaims($history),
            new InboxTally($inbox),
            $registry,
        );

        $registry->add(SurfaceKeys::STAFF_DESK_ACTION, self::button('late', 20));
        $registry->add(SurfaceKeys::STAFF_DESK_ACTION, self::button('gated', 1), permission: 'desk.secret');
        $registry->add(SurfaceKeys::STAFF_DESK_ACTION, new class implements StaffDeskAction {
            public function action(Actor $actor): ?QuickAction
            {
                throw new RuntimeException('broken module');
            }
        });
        $registry->add(SurfaceKeys::STAFF_DESK_ACTION, self::button('early', 5));

        self::assertSame(
            ['early', 'late'],
            array_map(static fn(QuickAction $a): string => $a->id, $desk->actions(Actor::guest())),
        );
    }

    private static function button(string $id, int $order): StaffDeskAction
    {
        return new class($id, $order) implements StaffDeskAction {
            public function __construct(
                private readonly string $id,
                private readonly int $order,
            ) {
            }

            public function action(Actor $actor): ?QuickAction
            {
                return new QuickAction($this->id, $this->id, order: $this->order);
            }
        };
    }
}
