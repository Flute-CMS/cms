<?php

declare(strict_types = 1);

namespace Flute\Core\Legal;

use Flute\Tests\Unit\Core\Legal\LegalDocumentsConfigStub;

if (!function_exists(__NAMESPACE__ . '\\config')) {
    function config(?string $key = null, mixed $default = null): mixed
    {
        return LegalDocumentsConfigStub::$values[$key] ?? $default;
    }
}
