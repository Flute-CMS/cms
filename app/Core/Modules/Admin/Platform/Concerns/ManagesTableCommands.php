<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Concerns;

use Flute\Admin\Platform\Action;
use Flute\Admin\Platform\Repository;
use Illuminate\Support\Arr;

/**
 * Command bar and bulk actions for the Table layout; buildCommandBar() (Commander) consumes commandBar().
 */
trait ManagesTableCommands
{
    /**
     * @var array
     */
    protected $commandBar = [];

    /**
     * @var array
     */
    protected $bulkActions = [];

    public function commands(mixed $commands): self
    {
        $this->commandBar = Arr::wrap($commands);

        return $this;
    }

    public function bulkActions(mixed $actions): self
    {
        $this->bulkActions = Arr::wrap($actions);

        return $this;
    }

    protected function commandBar(): array
    {
        return $this->commandBar;
    }

    protected function buildBulkBar(Repository $repository, string $tableId): array
    {
        if (empty($this->bulkActions)) {
            return [];
        }

        return collect($this->bulkActions)->map(function ($action) use ($tableId) {
            if ($action instanceof Action) {
                $selector =
                    '#bulk-actions-'
                    . $tableId
                    . ', table#'
                    . $tableId
                    . ' .row-selector input, table#'
                    . $tableId
                    . ' .row-selector';
                $action->set('hx-include', $selector);
            }

            return $action->build($this->query);
        })->filter()->all();
    }
}
