<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Admin;

use DateTimeImmutable;
use Flute\Admin\Platform\Fields\TD;
use Flute\Admin\Services\TableExportService;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Support\Collection;
use Stringable;

final class TableExportServiceTest extends FluteTestCase
{
    public function test_export_text_is_safe_for_csv_and_spreadsheets(): void
    {
        $service = new TestableTableExportService();

        self::assertSame("'=cmd|calc", $service->clean('=cmd|calc'));
        self::assertSame("'+SUM(A1:A2)", $service->clean('+SUM(A1:A2)'));
        self::assertSame("'-10", $service->clean('-10'));
        self::assertSame("'@payload", $service->clean('@payload'));
        self::assertSame("'=cmd", $service->clean("\t=cmd"));
        self::assertSame('Hello world', $service->clean('<b>Hello</b>&nbsp; world'));
    }

    public function test_export_filename_is_header_safe(): void
    {
        $service = new TestableTableExportService();

        self::assertSame('passwd.csv', $service->filename('../../passwd.csv'));
        self::assertSame('report__2026_.csv', $service->filename('report "2026".csv'));
        self::assertSame('export', $service->filename(''));
    }

    public function test_export_rows_resolve_nested_arrays_objects_and_render_callbacks(): void
    {
        $service = new TestableTableExportService();
        $row = [
            'user' => (object) [
                'name' => '<b>Alice</b>',
            ],
            'meta' => [
                'created_at' => new DateTimeImmutable('2026-05-21 10:20:30'),
            ],
            'payload' => ['role' => 'admin'],
            'unsafe' => '=1+1',
        ];

        $data = $service->rowData($row, [
            TD::make('user.name', 'User'),
            TD::make('meta.created_at', 'Created'),
            TD::make('payload', 'Payload'),
            TD::make('unsafe', 'Unsafe'),
            TD::make('rendered', 'Rendered')->render(static fn() => '<span>Rendered</span>'),
        ]);

        self::assertSame(
            [
                'Alice',
                '21.05.2026 10:20:30',
                '{"role":"admin"}',
                "'=1+1",
                'Rendered',
            ],
            $data,
        );
    }

    public function test_csv_export_is_returned_as_a_download_response(): void
    {
        $response = ( new TableExportService() )->exportCsv(
            new Collection([['email' => 'a@example.test'], ['email' => '=cmd']]),
            new Collection([TD::make('email', 'Email')]),
            'users "1".csv',
        );

        self::assertSame(200, $response->getStatusCode());
        self::assertSame('attachment; filename="users__1_.csv"', $response->headers->get('Content-Disposition'));
        self::assertSame("\xEF\xBB\xBFEmail\na@example.test\n'=cmd\n", $response->getContent());
    }

    public function test_export_columns_skip_selection_and_action_columns(): void
    {
        $service = new TestableTableExportService();

        self::assertSame(
            ['email', 'created_at'],
            $service->exportableColumnNames([
                TD::selection('id'),
                TD::make('email', 'Email'),
                TD::make('actions', 'Actions'),
                TD::make('user_action', 'User Action'),
                TD::make('created_at', 'Created'),
            ]),
        );
    }

    public function test_export_formats_stringable_objects_without_html_leaks(): void
    {
        $service = new TestableTableExportService();

        $value = new class implements Stringable {
            public function __toString(): string
            {
                return '<strong>Ready</strong>';
            }
        };

        self::assertSame('Ready', $service->clean($service->format($value)));
    }
}

final class TestableTableExportService extends TableExportService
{
    public function clean(mixed $text): string
    {
        return $this->cleanText($text);
    }

    public function filename(string $filename): string
    {
        return $this->sanitizeFilename($filename);
    }

    /**
     * @param array<int, TD> $columns
     * @return array<int, string>
     */
    public function rowData(mixed $row, array $columns): array
    {
        return $this->extractRowData($row, new Collection($columns));
    }

    /**
     * @param array<int, TD> $columns
     * @return array<int, string>
     */
    public function exportableColumnNames(array $columns): array
    {
        return $this
            ->filterExportableColumns(new Collection($columns))
            ->values()
            ->map(static fn(TD $column) => $column->getName())
            ->all();
    }

    public function format(mixed $value): string
    {
        return $this->formatValue($value);
    }
}
