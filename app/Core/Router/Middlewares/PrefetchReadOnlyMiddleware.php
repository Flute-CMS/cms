<?php

declare(strict_types = 1);

namespace Flute\Core\Router\Middlewares;

use Closure;
use Cycle\Database\DatabaseInterface;
use Flute\Core\Support\BaseMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * A page read ahead on hover (`X-Flute-Prefetch`, `Sec-Purpose: prefetch`) must leave no trace: whatever
 * the page writes while it renders (a view counter, a "read" mark, a last-seen time) is rolled back. The
 * page is not requested again once shown: a write that means "viewed" belongs to an action the page
 * fires on load (`hx-trigger="load"`), which runs when the visitor really sees it.
 */
class PrefetchReadOnlyMiddleware extends BaseMiddleware
{
    public function __construct(
        private readonly ?DatabaseInterface $database = null,
    ) {
    }

    public function handle(FluteRequest $request, Closure $next, mixed ...$args): Response
    {
        if (!$request->isPrefetch() || !$request->isMethodSafe()) {
            return $next($request);
        }

        try {
            $database = $this->database ?? db();
            $database->begin();
        } catch (Throwable) {
            // No database yet (the installer): nothing to protect.
            return $next($request);
        }

        // ponytail: a row the page updates (a view counter) stays locked until the rollback, for the
        // length of one render; bounded by the client's two prefetches at a time.
        try {
            return $next($request);
        } finally {
            try {
                $database->rollback();
            } catch (Throwable) {
                // @mago-expect lint:no-empty-catch-clause — the render closed the transaction itself: nothing is left to undo.
            }
        }
    }
}
