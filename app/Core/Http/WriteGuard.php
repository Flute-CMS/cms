<?php

declare(strict_types = 1);

namespace Flute\Core\Http;

use Flute\Admin\UI\PageContext;

/**
 * Lets an extension refuse every named action that is not read-only, site-wide (admin pages, admin surfaces, `/wire`).
 * The refusal text reaches the visitor as an error toast. Other routes are refused from an `OnRouteFoundEvent`
 * listener; a route carrying the {@see ACTION_ROUTE} default answers only through the action executor, so such a
 * listener leaves it to this guard.
 */
final class WriteGuard
{
    public const ACTION_ROUTE = '_named_actions';

    /** @var list<\Closure(string, PageContext): ?string> */
    private array $refusals = [];

    /**
     * @param \Closure(string $action, PageContext $context): ?string $refusal why the action may not run, null to let it
     */
    public function refuseWith(\Closure $refusal): void
    {
        $this->refusals[] = $refusal;
    }

    public function refusal(string $action, PageContext $context): ?string
    {
        foreach ($this->refusals as $refusal) {
            $reason = $refusal($action, $context);

            if ($reason !== null) {
                return $reason;
            }
        }

        return null;
    }
}
