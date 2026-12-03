<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Concerns;

use Flute\Admin\Platform\Layouts\Table;
use Flute\Admin\Platform\Repository;
use Flute\Admin\Platform\Services\TableExportService;
use Symfony\Component\HttpFoundation\Response;

/**
 * Table-export plumbing for the Screen base class: builds the exportable Table layout as a CSV or Excel download.
 */
trait HandlesScreenExport
{
    protected function handleExport(Repository $repository, string $format): ?Response
    {
        $tableId = request()->input('table', 'default');
        $table = $this->findExportableTable($tableId);

        if (!$table || !$table->isExportable()) {
            return null;
        }

        $exportData = $table->getExportData($repository);
        $filename = $table->getExportFilename() . '_' . date('Y-m-d_H-i-s');

        $exportService = new TableExportService();

        return $format === 'csv'
            ? $exportService->exportCsv($exportData['rows'], $exportData['columns'], $filename . '.csv')
            : $exportService->exportExcel($exportData['rows'], $exportData['columns'], $filename . '.xlsx');
    }

    protected function findExportableTable(string $tableId): ?Table
    {
        $layouts = $this->layout();

        return $this->searchTableInLayouts($layouts, $tableId);
    }

    protected function searchTableInLayouts(mixed $layouts, string $tableId): ?Table
    {
        if (!is_array($layouts)) {
            $layouts = [$layouts];
        }

        foreach ($layouts as $layout) {
            if ($layout instanceof Table) {
                $target = $this->getTableTarget($layout);
                if ($target === $tableId || $tableId === 'default') {
                    return $layout;
                }
            }

            if (is_object($layout) && method_exists($layout, 'getLayouts')) {
                $result = $this->searchTableInLayouts($layout->getLayouts(), $tableId);
                if ($result !== null) {
                    return $result;
                }
            }

            if (is_array($layout)) {
                $result = $this->searchTableInLayouts($layout, $tableId);
                if ($result !== null) {
                    return $result;
                }
            }
        }

        return null;
    }

    protected function getTableTarget(Table $table): string
    {
        return $table->getTarget();
    }
}
