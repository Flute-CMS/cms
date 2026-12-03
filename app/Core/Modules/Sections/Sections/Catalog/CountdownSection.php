<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Sections\Catalog;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Modules\Sections\Fields\Field;

/**
 * Time left to a date (a wipe, an event, a server opening). The server prints the numbers,
 * layout.js keeps them ticking from `data-fs-until`, so a cached page stays right.
 */
final class CountdownSection extends BuiltinSection
{
    protected const ICON = 'sl.linear.stopwatch';

    protected const CATEGORY = 'content';

    public static function key(): string
    {
        return 'countdown';
    }

    public static function starter(): array
    {
        return [
            'title' => self::starterText('countdown.title'),
            'until' => ( new DateTimeImmutable('+14 days') )->format('Y-m-d 18:00'),
            'after_title' => self::starterText('countdown.after'),
        ];
    }

    public static function fields(): array
    {
        return [
            Field::text('title')->max(80),
            Field::textarea('subtitle')->max(200),
            // Site time zone, `2026-12-31 18:00`.
            Field::text('until')->max(16)->literal()->label('sections.catalog.countdown.until'),
            Field::text('after_title')->max(80)->label('sections.catalog.countdown.after_title'),
            Field::text('cta_label')->max(40),
            Field::link('cta_url'),
        ];
    }

    public static function variants(): array
    {
        return ['default', 'compact'];
    }

    /** The moment in the site's time zone, or null when the field is empty or not a date. */
    public static function until(mixed $value): ?DateTimeImmutable
    {
        $value = is_string($value) ? trim($value) : '';

        if (preg_match('/^\d{4}-\d{2}-\d{2}(?: \d{2}:\d{2})?$/', $value) !== 1) {
            return null;
        }

        try {
            $zone = new DateTimeZone((string) config('app.timezone', 'UTC'));
        } catch (\Throwable) {
            $zone = new DateTimeZone('UTC');
        }

        $at = DateTimeImmutable::createFromFormat(
            '!Y-m-d H:i',
            strlen($value) === 10 ? $value . ' 00:00' : $value,
            $zone,
        );

        return $at === false ? null : $at;
    }

    /** @return array{d: int, h: int, m: int, s: int} what is left at $now (zeros once it has passed) */
    public static function left(DateTimeImmutable $until, DateTimeImmutable $now): array
    {
        $rest = max(0, $until->getTimestamp() - $now->getTimestamp());

        return [
            'd' => intdiv($rest, 86_400),
            'h' => intdiv($rest % 86_400, 3600),
            'm' => intdiv($rest % 3600, 60),
            's' => $rest % 60,
        ];
    }
}
