<?php

declare(strict_types = 1);

namespace Flute\Core\Players\Values;

final class Badge
{
    public const TONE_NEUTRAL = 'neutral';
    public const TONE_SUCCESS = 'success';
    public const TONE_WARNING = 'warning';
    public const TONE_DANGER = 'danger';

    /** Everyone who opens the public profile. */
    public const VISIBILITY_PUBLIC = 'public';
    /** The profile owner and staff. */
    public const VISIBILITY_OWNER = 'owner';
    /** Staff only (`admin.users.view`). */
    public const VISIBILITY_STAFF = 'staff';

    /**
     * @param list<string|array{title: string, meta?: string, until?: string}> $details rows shown when the
     *        badge is opened on the public profile, one per server/source: `title` (e.g. server name),
     *        `meta` (reason, group, flags), `until` (expiry, already formatted). A plain string is a title-only row.
     */
    public function __construct(
        public readonly string $id,
        public readonly string $label,
        public readonly string $tone = self::TONE_NEUTRAL,
        public readonly string $icon = '',
        public readonly int $severity = 0,
        public readonly string $visibility = self::VISIBILITY_PUBLIC,
        public readonly array $details = [],
    ) {
    }

    public function visibleTo(bool $owner, bool $staff): bool
    {
        return match ($this->visibility) {
            self::VISIBILITY_OWNER => $owner || $staff,
            self::VISIBILITY_STAFF => $staff,
            default => true,
        };
    }

    /** Danger/warning = a restriction: the public profile shows it as a strip, not a chip. */
    public function isAlert(): bool
    {
        return $this->tone === self::TONE_DANGER || $this->tone === self::TONE_WARNING;
    }
}
