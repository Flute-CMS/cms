<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai;

use DomainException;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Core\Ai\Capabilities\Support\Act;
use Flute\Core\Exceptions\ElevationRequiredException;
use InvalidArgumentException;
use LogicException;
use PHPUnit\Framework\TestCase;

require_once __DIR__ . '/../../../Support/translator_stub.php';

final class ActTest extends TestCase
{
    public function testAServiceRefusalReachesTheModelInItsWords(): void
    {
        $this->expectException(InvalidArgumentException::class);
        $this->expectExceptionMessage('Not today.');
        Act::run(static fn() => throw new DomainException('Not today.'), [DomainException::class]);
    }

    public function testAnUnlistedFailureIsNotDressedAsARefusal(): void
    {
        $this->expectException(LogicException::class);
        Act::run(static fn() => throw new LogicException('bug'), [DomainException::class]);
    }

    public function testALoginToConfirmIsSaidPlainly(): void
    {
        $this->expectExceptionMessage(Act::CONFIRM);
        Act::run(static fn() => throw new ElevationRequiredException());
    }

    public function testWordsPhraseARefusal(): void
    {
        $this->expectExceptionMessage('field: why');
        Act::run(
            static fn() => throw new DomainException('x'),
            [DomainException::class],
            words: static fn(): string => Act::refusal(['field' => 'why']),
        );
    }

    public function testTheResultPassesThrough(): void
    {
        self::assertSame(5, Act::run(static fn(): int => 5));
        self::assertSame('a: b; c; d', Act::refusal(['a' => 'b', 'c', '_form' => 'd']));
    }

    public function testAScreenHandlerRunsWithTheFormInputAndItsRefusalsComeBack(): void
    {
        $ok = Act::screen(
            static fn(PageContext $c): ActionResult => ActionResult::make()->toast((string) $c->input('name')),
            ['name' => 'saved'],
        );
        self::assertSame('saved', $ok->operations()[0]['payload']['message']);

        $refusal = static function (ActionResult $result): string {
            try {
                Act::screen(static fn(): ActionResult => $result, []);
            } catch (InvalidArgumentException $e) {
                return $e->getMessage();
            }
            self::fail('the refusal went through');
        };
        self::assertSame(
            'name: too long empty',
            $refusal(ActionResult::make()->validationErrors(['name' => ['too long', 'empty']])),
        );
        self::assertSame('Taken.', $refusal(ActionResult::make()->toast('Taken.', 'error')));
    }
}
