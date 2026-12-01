<?php

declare(strict_types = 1);

namespace Flute\Core\Debug\Profiler\Contracts;

use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Contract every profiler panel implements.
 *
 * Collectors are dev-only and must never throw into the kernel; AbstractDataCollector wraps
 * data access defensively. getData() is what the Profile stores: plain serialisable arrays and scalars, no objects.
 */
interface DataCollectorInterface
{
    /**
     * Called once after the response is built. Implementations MUST be fail-safe and
     * populate {@see getData()} with serialisable data only.
     */
    public function collect(Request $request, Response $response): void;

    /**
     * Machine name: lowercase [a-z0-9_-], unique across collectors.
     */
    public function getName(): string;

    /**
     * Plain serialisable array: stored in the Profile and rehydrated as $data for the panel.
     *
     * @return array<string,mixed>
     */
    public function getData(): array;

    /**
     * Inline 24x24 SVG, stroke and fill currentColor.
     */
    public function getIcon(): string;

    /**
     * Value shown beside the icon, or null to hide it.
     */
    public function getToolbarSegment(): ?string;

    /**
     * Blade partial for the full panel, in the profiler:: namespace.
     */
    public function getTemplate(): string;
}
