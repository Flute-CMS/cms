<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Sections;

use Flute\Core\Modules\Sections\Renderer\BlockOverrides;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;

/** A blocks layer that forks every registered block with its own default template. */
final class TemplateOverrides implements BlockOverrides
{
    private BlockOverrideRenderer $inner;

    public function __construct(SectionRegistry $registry)
    {
        $layer = [];

        foreach ($registry->all() as $key => $class) {
            $template = $class::template();

            if ($template !== null) {
                $layer[(string) $key] = ['template' => $template];
            }
        }

        $this->inner = new BlockOverrideRenderer(static fn(): array => $layer);
    }

    public function covers(string $type, string $variant): bool
    {
        return $this->inner->covers($type, $variant);
    }

    public function render(string $type, string $variant, array $model, array $parts, BlockContract $contract): ?string
    {
        return $this->inner->render($type, $variant, $model, $parts, $contract);
    }

    public function styles(string $type): string
    {
        return $this->inner->styles($type);
    }

    public function knows(string $type, string $variant): bool
    {
        return $this->inner->knows($type, $variant);
    }

    public function variants(string $type): array
    {
        return $this->inner->variants($type);
    }
}
