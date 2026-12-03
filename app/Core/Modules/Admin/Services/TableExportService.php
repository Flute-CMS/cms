<?php

declare(strict_types = 1);

namespace Flute\Admin\Services;

use Flute\Admin\Platform\Services\TableExportService as PlatformTableExportService;

// Compat shim for third-party code still using the old class name.
class_alias(PlatformTableExportService::class, __NAMESPACE__ . '\\TableExportService');
