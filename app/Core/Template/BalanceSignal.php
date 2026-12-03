<?php

declare(strict_types = 1);

namespace Flute\Core\Template;

use Flute\Core\Events\ResponseEvent;

/**
 * The viewer's balance (money or a module's own currency) moved during this request: the answer carries
 * `HX-Trigger: flute:balance`, and a header element with `hx-trigger="flute:balance from:body"` fetches itself again.
 */
final class BalanceSignal
{
    public const EVENT = 'flute:balance';

    /** @var array<int, true> */
    private static array $users = [];

    /** Call once the move is written; a move of another account than the viewer's is ignored. */
    public static function raise(int $userId): void
    {
        self::$users[$userId] = true;
    }

    public static function onResponse(ResponseEvent $event): void
    {
        $viewer = user()->getCurrentUser()?->id;
        $moved = $viewer !== null && isset(self::$users[$viewer]);
        self::$users = [];
        if (!$moved) {
            return;
        }

        $headers = $event->getResponse()->headers;
        $current = trim((string) $headers->get('HX-Trigger', ''));
        $events = $current === '' ? [] : json_decode($current, true);
        if (!is_array($events)) {
            // A bare list of names, as htmx also accepts.
            $events = array_fill_keys(array_filter(array_map(trim(...), explode(',', $current))), []);
        }
        $events[self::EVENT] = [];
        $headers->set('HX-Trigger', json_encode($events, JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR));
    }
}
