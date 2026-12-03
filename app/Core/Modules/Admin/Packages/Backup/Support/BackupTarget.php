<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Backup\Support;

/**
 * Record value object for the shared record gate: backups have no ORM entity, so this is a typed object to gate on.
 *
 * With no BackupPolicy registered the gate falls back to the page permission ('admin.boss'); a future policy plugs in here.
 */
final class BackupTarget
{
    public function __construct(
        public readonly string $operation = '',
        public readonly ?string $filename = null,
    ) {
    }
}
