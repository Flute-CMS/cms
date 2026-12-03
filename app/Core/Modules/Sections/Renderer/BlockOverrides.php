<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Renderer;

use Flute\Core\Modules\Sections\Sections\BlockContract;

/** Extension point: whoever owns block overrides binds this in the container. */
interface BlockOverrides
{
    /** Cheap check before the renderer builds the block's model: is there an override for this type/variant at all? */
    public function covers(string $type, string $variant): bool;

    /** Override markup for this node, or null to render the Blade view. May throw; the renderer falls back. */
    public function render(string $type, string $variant, array $model, array $parts, BlockContract $contract): ?string;

    /** Scoped CSS of every override of $type (emitted once per type per request). */
    public function styles(string $type): string;

    /** True when $variant is a forked variant of $type (draft or published). */
    public function knows(string $type, string $variant): bool;

    /** @return array<string, string> forked variant name => label */
    public function variants(string $type): array;
}
