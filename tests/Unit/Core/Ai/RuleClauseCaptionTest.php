<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai;

use Flute\Core\Ai\Review\Values\RuleClause;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class RuleClauseCaptionTest extends TestCase
{
    /** @return iterable<array{string, string}> */
    public static function captions(): iterable
    {
        yield ['п. 2.3: оскорбления', '2.3 Оскорбления'];
        yield ['п. 2.3 «Оскорбления»', '2.3 Оскорбления'];
        yield ['cl. 4 "Cheating"', '4 Cheating'];
        yield ['2.3. Оскорбления', '2.3 Оскорбления'];
        yield ['2.3 Оскорбления', '2.3 Оскорбления'];
        yield ['2.3', '2.3'];
        yield ['Без номера', 'Без номера'];
    }

    #[DataProvider('captions')]
    public function testOneForm(string $stored, string $shown): void
    {
        self::assertSame($shown, RuleClause::caption($stored));
    }

    public function testCiteUsesIt(): void
    {
        self::assertSame('2.3 Оскорбления', ( new RuleClause('x', '2.3', 'оскорбления', '', '') )->cite());
        self::assertSame('Флуд', ( new RuleClause('x', null, 'Флуд', '', '') )->cite());
    }
}
