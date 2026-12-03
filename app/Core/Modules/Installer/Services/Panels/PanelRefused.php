<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Installer\Services\Panels;

use RuntimeException;

/**
 * The panel said no; `reason` is a key under `install.connect.err`, the panel's words go to the log only.
 */
final class PanelRefused extends RuntimeException
{
    public function __construct(
        public readonly string $reason,
        string $detail = '',
    ) {
        parent::__construct($detail !== '' ? $detail : $reason);
    }
}
