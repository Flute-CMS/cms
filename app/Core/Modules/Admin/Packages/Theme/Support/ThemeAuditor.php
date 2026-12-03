<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Theme\Support;

use Flute\Admin\Support\AdminAuditRecorder;

final class ThemeAuditor
{
    /**
     * @param array<string,mixed> $extra
     */
    public function record(string $action, string $themeKey, array $extra = []): void
    {
        ( new AdminAuditRecorder() )->record($action, 'theme', $themeKey, ['theme' => $themeKey] + $extra);
    }
}
