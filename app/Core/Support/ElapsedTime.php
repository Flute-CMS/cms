<?php

declare(strict_types = 1);

namespace Flute\Core\Support;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

final class ElapsedTime
{
    public static function shift(DateTimeInterface $at, int $seconds): DateTimeImmutable
    {
        return DateTimeImmutable::createFromInterface($at)
            ->setTimezone(new DateTimeZone('UTC'))
            ->modify(sprintf('%+d seconds', $seconds))
            ->setTimezone($at->getTimezone());
    }
}
