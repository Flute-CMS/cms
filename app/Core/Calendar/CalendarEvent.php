<?php

declare(strict_types = 1);

namespace Flute\Core\Calendar;

use DateTimeImmutable;

final class CalendarEvent
{
    /**
     * @param string $id unique within its source
     * @param string $kind what it is, the source's own word (`wipe`, `tournament`)
     * @param ?string $url http(s) or site-relative; anything else is dropped
     * @param string $source the source's key, set by {@see Calendar}
     */
    public function __construct(
        public readonly string $id,
        public readonly string $title,
        public readonly DateTimeImmutable $startsAt,
        public readonly ?DateTimeImmutable $endsAt = null,
        public readonly string $kind = '',
        public readonly ?int $serverId = null,
        public readonly ?string $url = null,
        public readonly ?string $image = null,
        public readonly string $source = '',
    ) {
    }

    public function from(string $source): self
    {
        $safe = static fn(?string $url): ?string => $url !== null
            && preg_match('#^(https?://|/(?![/\\\\]))#i', $url) === 1
                ? $url
                : null;

        return new self(
            $this->id,
            $this->title,
            $this->startsAt,
            $this->endsAt,
            $this->kind,
            $this->serverId,
            $safe($this->url),
            $safe($this->image),
            $source,
        );
    }
}
