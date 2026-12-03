<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Debug\Exception;

use Flute\Core\Debug\Exception\FluteExceptionReport;
use PHPUnit\Framework\TestCase;

final class FluteExceptionReportTest extends TestCase
{
    public function test_ai_report_names_the_views_and_query_of_the_thrown_error(): void
    {
        $report = ( new FluteExceptionReport($this->ctx([
            ['views' => ['views/layout.blade.php', 'views/tab-bar.blade.php'], 'query' => 'SELECT 1'],
            ['views' => ['views/other.blade.php'], 'query' => 'SELECT 2'],
        ])) )->forAi();

        self::assertStringStartsWith("# 500 RuntimeException\n\nBoom\n\n", $report);
        self::assertStringContainsString(
            "- While rendering: `views/layout.blade.php` → `views/tab-bar.blade.php`\n- Failed query:\n\n```sql\nSELECT 1\n```\n",
            $report,
        );
        self::assertStringNotContainsString('other.blade.php', $report);
        self::assertStringNotContainsString('SELECT 2', $report);
    }

    public function test_ai_report_without_views_or_query_omits_both_lines(): void
    {
        $report = ( new FluteExceptionReport($this->ctx([['views' => [], 'query' => null]])) )->forAi();

        self::assertStringNotContainsString('While rendering', $report);
        self::assertStringNotContainsString('Failed query', $report);
    }

    /**
     * @param list<array<string, mixed>> $links
     * @return array<string, mixed>
     */
    private function ctx(array $links): array
    {
        return [
            'status_code' => 500,
            'class' => 'RuntimeException',
            'message' => 'Boom',
            'file' => 'app/Example.php',
            'line' => 3,
            'chain' => array_map(
                static fn(array $link): array => $link
                + [
                    'class' => 'RuntimeException',
                    'message' => 'Boom',
                    'file' => 'app/Example.php',
                    'line' => 3,
                    'trace' => [],
                ],
                $links,
            ),
        ];
    }
}
