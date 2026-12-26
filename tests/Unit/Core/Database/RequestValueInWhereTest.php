<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Database;

use Cycle\Database\Driver\MySQL\Injection\CompileJson;
use Cycle\Database\Exception\BuilderException;
use Cycle\Database\Query\SelectQuery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RequestValueInWhereTest extends TestCase
{
    /** @return iterable<string, array{array<string, mixed>}> */
    public static function hostile(): iterable
    {
        yield 'sql in an operator key' => [['login' => ['= 0 OR 1=1 --' => 'x']]];
        yield 'empty array for a column' => [['login' => []]];
        yield 'empty group' => [['@or' => []]];
        yield 'empty member of a group' => [['@or' => [['login' => 'a'], []]]];
    }

    /** @param array<string, mixed> $where */
    #[DataProvider('hostile')]
    public function test_a_condition_that_would_widen_the_query_is_refused(array $where): void
    {
        $this->expectException(BuilderException::class);

        ( new SelectQuery() )->where($where);
    }

    public function test_ordinary_operators_still_build(): void
    {
        $query = ( new SelectQuery() )->where([
            'id' => ['>=' => 1, '<' => 9],
            'login' => ['not like' => 'a%'],
            'rank' => ['between' => [1, 3]],
            'role' => ['in' => [1, 2]],
        ]);

        self::assertNotEmpty($query->getTokens()['where']);
    }

    public function test_a_backslash_in_a_json_path_does_not_reach_the_literal(): void
    {
        $expression = ( new CompileJson('meta->a\\') )->getTokens()['expression'];

        self::assertStringContainsString("X'", $expression);
        self::assertStringNotContainsString('\\', $expression);
    }
}
