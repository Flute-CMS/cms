<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Support;

use Flute\Admin\UI\PageContext;
use Flute\Core\Database\Entities\CrashGroup;

/**
 * Resolves a crash group from the request fingerprint, sanitised to its alphabet before any query.
 */
final class CrashLocator
{
    public static function fingerprint(PageContext $context): string
    {
        $raw = (string) ( $context->input('id') ?: $context->routeParam('fingerprint', '') );

        return substr(preg_replace('/[^A-Za-z0-9_.:-]/', '', $raw) ?? '', 0, 128);
    }

    public static function group(PageContext $context): ?CrashGroup
    {
        $fingerprint = self::fingerprint($context);

        if ($fingerprint === '') {
            return null;
        }

        $group = CrashGroup::query()->where('fingerprint', $fingerprint)->fetchOne();

        return $group instanceof CrashGroup ? $group : null;
    }
}
