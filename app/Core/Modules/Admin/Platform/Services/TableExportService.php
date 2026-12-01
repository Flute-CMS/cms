<?php

declare(strict_types = 1);

namespace Flute\Admin\Platform\Services;

use DateTimeInterface;
use Flute\Admin\Platform\Fields\TD;
use Flute\Admin\Platform\Repository;
use Illuminate\Support\Collection;
use RuntimeException;
use Stringable;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class TableExportService
{
    /**
     * @param Collection $rows Data rows to export
     * @param Collection $columns Column definitions
     * @param string $filename Output filename
     */
    public function exportCsv(Collection $rows, Collection $columns, string $filename = 'export.csv'): Response
    {
        $exportColumns = $this->filterExportableColumns($columns);

        $output = fopen('php://temp', 'w+');
        if ($output === false) {
            throw new RuntimeException('Cannot open the export buffer');
        }

        fwrite($output, "\xEF\xBB\xBF");

        $headers = $exportColumns->map(fn(TD $column) => $this->cleanText($column->getTitle()))->toArray();
        fputcsv($output, $headers, ';');

        foreach ($rows as $row) {
            fputcsv($output, $this->extractRowData($row, $exportColumns), ';');
        }

        rewind($output);
        $content = (string) stream_get_contents($output);
        fclose($output);

        return $this->download($content, 'text/csv; charset=utf-8', $filename);
    }

    /**
     * Excel opens a plain HTML table, so the .xlsx is HTML markup.
     *
     * @param Collection $rows Data rows to export
     * @param Collection $columns Column definitions
     * @param string $filename Output filename
     */
    public function exportExcel(Collection $rows, Collection $columns, string $filename = 'export.xlsx'): Response
    {
        $exportColumns = $this->filterExportableColumns($columns);

        $html =
            '<html xmlns:o="urn:schemas-microsoft-com:office:office" xmlns:x="urn:schemas-microsoft-com:office:excel">'
            . '<head><meta charset="UTF-8"></head><body><table border="1"><tr>';
        foreach ($exportColumns as $column) {
            $html .=
                '<th style="background-color:#f0f0f0;font-weight:bold;">'
                . htmlspecialchars($this->cleanText($column->getTitle()))
                . '</th>';
        }
        $html .= '</tr>';

        foreach ($rows as $row) {
            $html .= '<tr>';
            foreach ($this->extractRowData($row, $exportColumns) as $value) {
                $html .= '<td>' . htmlspecialchars($value) . '</td>';
            }
            $html .= '</tr>';
        }

        $html .= '</table></body></html>';

        return $this->download($html, 'application/vnd.ms-excel; charset=utf-8', $filename);
    }

    protected function download(string $content, string $contentType, string $filename): Response
    {
        return new Response($content, Response::HTTP_OK, [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $this->sanitizeFilename($filename) . '"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    protected function filterExportableColumns(Collection $columns): Collection
    {
        return $columns->filter(static function (TD $column) {
            $name = strtolower($column->getName());

            if ($column->isSelectionColumn()) {
                return false;
            }

            return !( $name === 'actions' || str_contains($name, 'action') );
        });
    }

    protected function extractRowData(mixed $row, Collection $columns): array
    {
        $data = [];

        foreach ($columns as $column) {
            $value = $this->getColumnValue($row, $column);
            $data[] = $this->cleanText($value);
        }

        return $data;
    }

    protected function getColumnValue(mixed $row, TD $column): string
    {
        if ($column->hasRender()) {
            try {
                $rendered = $column->renderValue($row);

                return $this->formatValue($rendered);
            } catch (Throwable $e) {
                logs()->warning($e);
            }
        }

        $name = $column->getName();

        if ($row instanceof Repository) {
            return $this->formatValue($row->getContent($name));
        }

        try {
            return $this->formatValue(data_get($row, $name));
        } catch (Throwable) {
            return '';
        }
    }

    protected function formatValue(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? __('def.yes') : __('def.no');
        }

        if ($value instanceof DateTimeInterface) {
            return $value->format('d.m.Y H:i:s');
        }

        if (is_array($value)) {
            return (string) json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        if (is_object($value)) {
            if ($value instanceof \Illuminate\Contracts\View\View) {
                return strip_tags((string) $value->render());
            }

            if ($value instanceof \Illuminate\Contracts\Support\Renderable) {
                return strip_tags((string) $value->render());
            }

            if ($value instanceof Stringable || method_exists($value, '__toString')) {
                return (string) $value;
            }

            return (string) json_encode($value, JSON_UNESCAPED_UNICODE);
        }

        return (string) $value;
    }

    protected function sanitizeFilename(string $filename): string
    {
        $filename = basename($filename);
        $filename = preg_replace('/[^a-zA-Z0-9._\-]/', '_', $filename);
        $filename = substr($filename, 0, 255);

        return $filename ?: 'export';
    }

    /**
     * Strips HTML; also prevents CSV formula injection.
     */
    protected function cleanText(mixed $text): string
    {
        if ($text === null) {
            return '';
        }

        $text = (string) $text;

        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = str_replace("\xC2\xA0", ' ', $text);

        $text = strip_tags($text);

        $text = preg_replace('/\s+/', ' ', $text);
        $text = trim($text);

        if (isset($text[0]) && in_array($text[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            $text = "'" . $text;
        }

        return $text;
    }
}
