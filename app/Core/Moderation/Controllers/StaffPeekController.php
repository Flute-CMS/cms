<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation\Controllers;

use Flute\Core\Moderation\ClaimedRecords;
use Flute\Core\Moderation\Inbox;
use Flute\Core\Moderation\InboxClaims;
use Flute\Core\Moderation\InboxTally;
use Flute\Core\Moderation\OnlineRoster;
use Flute\Core\Moderation\QueueReader;
use Flute\Core\Players\Actor;
use Flute\Core\Players\PlayerAvatars;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Support\BaseController;

/** What the page asks for on the side: the popover of the header button and the fresh counters. */
final class StaffPeekController extends BaseController
{
    private const MINE = 3;

    public function __construct(
        private readonly Inbox $inbox,
        private readonly QueueReader $queues,
        private readonly OnlineRoster $roster,
        private readonly PlayerAvatars $avatars,
        private readonly InboxClaims $claims,
        private readonly ClaimedRecords $claimed,
        private readonly InboxTally $tally,
    ) {
    }

    /** What the header button shows when opened: the items to look at first, no actions. */
    #[Get(uri: '/staff/peek', name: 'staff.peek', middleware: ['auth'])]
    public function peek(): mixed
    {
        $actor = Actor::fromUser(user()->getCurrentUser());
        if (!$this->inbox->opensFor($actor)) {
            return $this->errors()->forbidden();
        }

        $sources = $this->inbox->sources($actor);
        $mine = $sources === [] ? [] : $this->claimed->of($this->claims->active(), $actor, self::MINE);
        $held = array_map(static fn(array $entry): string => $entry['source']->key() . ':' . $entry['item']->id, $mine);
        $entries = array_values(array_filter(
            $this->queues->waiting($actor),
            static fn(array $entry): bool => !in_array($entry['source']->key() . ':' . $entry['item']->id, $held, true),
        ));

        return response()->make(
            (string) view('flute::partials.staff.peek', [
                'waiting' => $this->tally->count($actor),
                'mine' => $mine,
                'me' => $actor->user(),
                'entries' => $entries,
                'faces' => $this->avatars->of(array_map(
                    static fn(array $entry): int => (int) $entry['item']->playerId,
                    [...$mine, ...$entries],
                )),
                'hasSources' => $sources !== [],
                'online' => $this->roster->count(),
            ]),
            200,
            ['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store'],
        );
    }

    /** The counters of an open moderation page, asked for on a timer: short and never held. */
    #[Get(uri: '/staff/pulse', name: 'staff.pulse', middleware: ['auth'])]
    public function pulse(): mixed
    {
        $actor = Actor::fromUser(user()->getCurrentUser());
        if (!$this->inbox->opensFor($actor)) {
            return $this->errors()->forbidden();
        }

        $tally = $this->tally->tally($actor);

        return response()->json(
            [
                'waiting' => array_sum($tally['counts']),
                'counts' => $tally['counts'],
                'overdue' => $tally['overdue'],
                'working' => $this->claimed->count($this->claims->active(), $actor),
                'online' => $this->roster->count(),
            ],
            200,
            ['X-Robots-Tag' => 'noindex', 'Cache-Control' => 'no-store'],
        );
    }
}
