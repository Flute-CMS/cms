<?php

declare(strict_types = 1);

namespace Flute\Core\Support\IconPacks;

use RuntimeException;

/** A refused upload or deletion; `$reason` is what the caller words for the user. */
final class IconPackException extends RuntimeException
{
    public const INVALID_ARCHIVE = 'invalid_archive';

    public const NO_FILES = 'no_files';

    public const BAD_NAME = 'bad_name';

    public const NOT_FOUND = 'not_found';

    public const BUILTIN = 'builtin';

    public const IN_USE = 'in_use';

    /** @param int $count records using the pack, for `in_use` */
    public function __construct(
        public readonly string $reason,
        public readonly int $count = 0,
    ) {
        parent::__construct('Icon pack refused: ' . $reason);
    }
}
