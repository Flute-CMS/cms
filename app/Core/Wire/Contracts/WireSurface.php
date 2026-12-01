<?php

declare(strict_types = 1);

namespace Flute\Core\Wire\Contracts;

use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\PageContext;

/**
 * Public-side wire surface: a set of named server actions plus the HTML fragments it renders.
 *
 * Identity always comes from the route/query (PageContext::routeParam), never
 * from POST state, so computed values can never be spoofed by the client.
 */
interface WireSurface
{
    /**
     * Stable id used in the `?_surface=<id>` query param to address this surface.
     */
    public function id(): string;

    public function authorize(PageContext $context): bool;

    public function actions(PageContext $context): ActionRegistry;

    public function renderFragment(string $fragmentId, PageContext $context): ?string;
}
