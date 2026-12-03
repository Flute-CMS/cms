<?php

declare(strict_types = 1);

namespace Flute\Core\Calendar;

use DateTimeImmutable;
use Flute\Core\Calendar\Contracts\CalendarSource;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Throwable;

/**
 * "What happens on the project and when": every registered source in one feed.
 */
final class Calendar
{
    public const CACHE_TAG = 'calendar';

    private const TTL = 60;

    /** One source never floods the feed. */
    private const PER_SOURCE = 500;

    public function __construct(
        private readonly SurfaceRegistry $registry,
    ) {
    }

    /** @return array<string, string> source key => label translation key */
    public function sources(): array
    {
        $out = [];
        foreach ($this->registry->providersAs(SurfaceKeys::CALENDAR_SOURCE, CalendarSource::class) as $source) {
            $out[$source->key()] = $source->label();
        }

        return $out;
    }

    /**
     * Events starting within [$from, $to), earliest first. Cached for a minute per
     * window, source set and language; a source that throws is logged and left out.
     *
     * @param ?list<string> $sources source keys to keep; null = all
     * @return list<CalendarEvent>
     */
    public function between(DateTimeImmutable $from, DateTimeImmutable $to, ?array $sources = null): array
    {
        if ($to <= $from) {
            return [];
        }

        $key =
            'calendar.'
            . md5(implode('|', [
                $from->getTimestamp(),
                $to->getTimestamp(),
                $sources === null ? '*' : implode(',', $sources),
                app()->getLang(),
            ]));

        return cache()->callback(
            $key,
            fn(): array => $this->collect($from, $to, $sources),
            self::TTL,
            [
                self::CACHE_TAG,
            ],
        );
    }

    /** Call after a source's dates changed, when a minute is too long to wait. */
    public static function invalidate(): void
    {
        cache()->deleteByTag(self::CACHE_TAG);
    }

    /**
     * @param ?list<string> $only
     * @return list<CalendarEvent>
     */
    private function collect(DateTimeImmutable $from, DateTimeImmutable $to, ?array $only): array
    {
        $events = [];
        foreach ($this->registry->providersAs(SurfaceKeys::CALENDAR_SOURCE, CalendarSource::class) as $source) {
            try {
                $key = $source->key();
                if ($only !== null && !in_array($key, $only, true)) {
                    continue;
                }

                $seen = [];
                foreach ($source->events($from, $to) as $event) {
                    if (
                        !$event instanceof CalendarEvent
                        || isset($seen[$event->id])
                        || $event->startsAt < $from
                        || $event->startsAt >= $to
                        || count($seen) >= self::PER_SOURCE
                    ) {
                        continue;
                    }
                    $seen[$event->id] = true;
                    $events[] = $event->from($key);
                }
            } catch (Throwable $e) {
                logs()->warning('Calendar source failed: ' . $e->getMessage(), ['source' => $source::class]);
            }
        }

        usort(
            $events,
            static fn(CalendarEvent $a, CalendarEvent $b): int => (
                [$a->startsAt, $a->source, $a->id] <=> [
                    $b->startsAt,
                    $b->source,
                    $b->id,
                ]
            ),
        );

        return $events;
    }
}
