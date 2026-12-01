<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Diagnostics\Support;

use Flute\Admin\Packages\Diagnostics\DiagnosticsPackage;
use Flute\Admin\UI\Action\ActionResult;

/**
 * Triage response: the table and stat strip refresh together. The tab strip stays out, since re-rendering it under ?_fragment bakes that parameter into its links.
 */
final class CrashTriage
{
    public const TABLE = 'diagnostics-errors';
    public const STATS = 'diagnostics-stats';
    public const TABS = 'diagnostics-status-tabs';

    public static function refresh(string $message, string $type = 'success'): ActionResult
    {
        DiagnosticsPackage::forgetUnresolvedCount();

        return ActionResult::make()->toast($message, $type)->reload(self::TABLE)->reload(self::STATS);
    }
}
