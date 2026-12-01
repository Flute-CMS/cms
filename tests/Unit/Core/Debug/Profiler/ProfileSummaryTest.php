<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Debug\Profiler;

use Flute\Core\Debug\Profiler\Profile;
use Flute\Core\Debug\Profiler\ProfileSummary;
use Flute\Core\Debug\Profiler\SourceFrame;
use PHPUnit\Framework\TestCase;

final class ProfileSummaryTest extends TestCase
{
    public function test_groups_queries_and_collects_issues(): void
    {
        $loop = ['sql' => 'SELECT * FROM role WHERE id = 1', 'shape' => 'select role', 'time_ms' => 2.0];
        $queries = array_fill(0, ProfileSummary::N_PLUS_ONE, $loop + ['caller' => 'app/Roles.php:61|Roles::load']);
        $queries[] = [
            'sql' => 'SELECT slow',
            'shape' => 'select slow',
            'time_ms' => 25.0,
            'caller' => 'app/Slow.php:9',
        ];

        $summary = ProfileSummary::of(new Profile('abc', 'GET', '/x', 404, 0, '', [
            'request' => ['status_text' => 'Not Found', 'route' => 'x.show'],
            'time' => ['total' => 42.0, 'phases' => ['Boot' => 30.0, 'Dispatch' => 12.0]],
            'db' => ['count' => 6, 'time_ms' => 35.0, 'queries' => $queries],
            'exception' => [
                'exceptions' => [
                    ['type' => 'Warning', 'message' => 'Undefined key', 'file' => 'app/A.php', 'line' => 3],
                    ['type' => 'RuntimeException', 'message' => 'Boom', 'file' => 'app/B.php', 'line' => 7],
                ],
            ],
            'logs' => [
                'records' => [
                    ['bucket' => 'info', 'message' => 'ignored'],
                    ['bucket' => 'error', 'message' => 'Gateway down', 'channel' => 'flute', 'time' => '10:00'],
                ],
            ],
        ]));

        self::assertSame('Not Found', $summary['statusText']);
        self::assertSame('/x', $summary['label']);
        self::assertSame('x.show', $summary['routeName']);
        self::assertSame(
            [['label' => 'Boot', 'ms' => 30.0], ['label' => 'Dispatch', 'ms' => 12.0]],
            $summary['phases'],
        );

        self::assertCount(2, $summary['queries']);
        [$slow, $loopGroup] = $summary['queries'];
        self::assertTrue($slow['slow']);
        self::assertSame(ProfileSummary::N_PLUS_ONE, $loopGroup['count']);
        self::assertTrue($loopGroup['nPlusOne']);
        self::assertSame('app/Roles.php:61', $loopGroup['caller']);

        $byKind = array_count_values(array_column($summary['issues'], 'kind'));
        self::assertSame(['php' => 2, 'log' => 1, 'query' => 2, 'status' => 1], $byKind);
        self::assertSame('warn', $summary['issues'][0]['level']);
        self::assertSame('app/A.php:3', $summary['issues'][0]['where']);
        self::assertSame('error', $summary['issues'][1]['level']);
        self::assertSame('Boom', $summary['issues'][1]['title']);
        self::assertSame('RuntimeException', $summary['issues'][1]['type']);
        self::assertNull($summary['issues'][1]['frame']);
        self::assertSame('error', $summary['level']);
    }

    public function test_route_label_and_stack(): void
    {
        $summary = ProfileSummary::of(new Profile('t', 'GET', '/admin/x?y=1', 200, 0, '', [
            'request' => [
                'controller' => 'Flute\\Admin\\Http\\PagesController::edit',
                'route' => 'route_57e30a6882d99025696f83632db07fac',
            ],
        ]));
        self::assertSame('PagesController@edit', $summary['label']);
        self::assertSame('', $summary['routeName']);

        self::assertSame(
            [
                ['where' => 'app/A.php:3', 'fn' => 'A::run()', 'app' => true],
                ['where' => 'app/Core/Router/Route.php:9', 'fn' => 'Route::run()', 'app' => false],
                ['where' => 'vendor/x/Y.php:1', 'fn' => 'Y::call()', 'app' => false],
            ],
            SourceFrame::stack([
                'app/A.php:3  A::run()',
                'app/Core/Router/Route.php:9  Route::run()',
                'vendor/x/Y.php:1  Y::call()',
            ]),
        );
        self::assertNull(SourceFrame::around('vendor/x/Y.php:1'));
        self::assertNull(SourceFrame::around('app/../config/app.php:1'));
    }

    public function test_level(): void
    {
        self::assertSame('ok', ProfileSummary::level(200, 40.0, []));
        self::assertSame('warn', ProfileSummary::level(200, ProfileSummary::SLOW_REQUEST_MS, []));
        self::assertSame('warn', ProfileSummary::level(404, 10.0, []));
        self::assertSame('error', ProfileSummary::level(500, 10.0, []));
    }
}
