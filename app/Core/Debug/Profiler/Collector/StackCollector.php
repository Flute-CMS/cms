<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Collector;

use Flute\Core\Debug\Profiler\Contracts\AbstractDataCollector;
use Flute\Core\Debug\Profiler\Stack\StackProfiler;
use Flute\Core\Debug\Profiler\Stack\StackSummary;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Call-graph panel: the optional xhprof run drained once the response is ready. Raw edges are
 * stored under storage/logs/profiler/stack/ and linked by id, so the Profile itself keeps only the
 * compact roll-up. Nothing is collected unless FLUTE_STACK_PROFILER=1 asked for it.
 */
final class StackCollector extends AbstractDataCollector
{
    public function collect(Request $request, Response $response): void
    {
        $edges = StackProfiler::drain();

        if ($edges === null) {
            $this->setData(['enabled' => false]);

            return;
        }

        $id = bin2hex(random_bytes(5));
        StackProfiler::write($id, $edges, $request->getRequestUri());

        $this->setData([
            'enabled' => true,
            'file' => $id,
            'totals' => StackSummary::totals($edges),
            'rollup' => StackSummary::rollup($edges),
            'self' => StackSummary::top($edges, 'self', 15),
            'inclusive' => StackSummary::top($edges, 'inclusive', 15),
        ]);
    }

    public function getName(): string
    {
        return 'stack';
    }

    public function getToolbarSegment(): ?string
    {
        if ((bool) $this->get('enabled') !== true) {
            return null;
        }

        $wall = (int) ( $this->getArray('totals')['wall'] ?? 0 );

        return sprintf('%.0f ms', $wall / 1000);
    }

    public function getIcon(): string
    {
        return (
            '<svg xmlns="http://www.w3.org/2000/svg" width="24" height="24" viewBox="0 0 24 24"'
            . ' stroke-width="1.5" stroke="currentColor" fill="none" stroke-linecap="round" stroke-linejoin="round">'
            . '<path stroke="none" d="M0 0h24v24H0z" fill="none"></path>'
            . '<rect x="3" y="15" width="6" height="6" rx="1"></rect><rect x="15" y="15" width="6" height="6" rx="1"></rect>'
            . '<rect x="9" y="7" width="6" height="6" rx="1"></rect><rect x="12" y="1" width="1" height="4"></rect>'
            . '<path d="M12 5v2M12 13v2M9 18h6"></path></svg>'
        );
    }
}
