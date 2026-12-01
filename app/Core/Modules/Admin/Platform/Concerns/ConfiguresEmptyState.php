<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Concerns;

use Flute\Admin\Platform\Action;

/**
 * Empty-state placeholder (icon, text, sub, action) for the Table layout.
 */
trait ConfiguresEmptyState
{
    protected ?string $emptyIcon = null;

    protected ?string $emptyText = null;

    protected ?string $emptySub = null;

    protected ?Action $emptyAction = null;

    public function empty(string $icon, string $text, string $sub = ''): self
    {
        $this->emptyIcon = $icon;
        $this->emptyText = $text;
        $this->emptySub = $sub;

        return $this;
    }

    public function emptyButton(Action $action): self
    {
        $this->emptyAction = $action;

        return $this;
    }

    protected function iconNotFound(): string
    {
        return $this->emptyIcon ?? 'sl.linear.confounded-circle';
    }

    protected function textNotFound(): string
    {
        return $this->emptyText ?? __('def.no_results_found');
    }

    protected function subNotFound(): string
    {
        return $this->emptySub ?? __('def.import_or_create');
    }

    protected function buttonNotFound(): ?Action
    {
        return $this->emptyAction;
    }
}
