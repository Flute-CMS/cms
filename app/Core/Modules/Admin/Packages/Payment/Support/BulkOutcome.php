<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Admin\UI\Action\ActionResult;

/** The toast of a bulk action: what was done, and how many selected rows it skipped. */
final class BulkOutcome
{
    public static function toast(ActionResult $result, string $message, int $done, int $skipped): ActionResult
    {
        $skippedText = __('admin.bulk.skipped', [':count' => $skipped]);

        return match (true) {
            $done === 0 => $result->toast($skippedText, 'info'),
            $skipped > 0 => $result->toast($message . ' ' . $skippedText, 'warning'),
            default => $result->toast($message, 'success'),
        };
    }
}
