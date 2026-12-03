<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai;

use Flute\Core\Ai\Generators\AiGenerator;
use Flute\Core\Ai\Generators\AiGenerators;
use InvalidArgumentException;
use PHPUnit\Framework\TestCase;

final class AiGeneratorsTest extends TestCase
{
    private function generator(string $id, string $screen = 'demo', string|array|null $permission = null): AiGenerator
    {
        return new AiGenerator($id, $screen, 'Label', 'Prompt', 'Goal: {request}', ['demo_things'], $permission);
    }

    public function testScreenListsOnlyItsOwnPermittedGenerators(): void
    {
        $registry = new AiGenerators();
        $registry->register($this->generator('demo.open'));
        $registry->register($this->generator('demo.locked', permission: ['demo.write', 'demo.boss']));
        $registry->register($this->generator('other.open', 'other'));

        $can = static fn(string $p): bool => in_array($p, ['admin.ai', 'demo.boss'], true);
        $this->assertSame(
            ['demo.open', 'demo.locked'],
            array_map(static fn(AiGenerator $g): string => $g->id, $registry->forScreen('demo', $can)),
        );

        $noBoss = static fn(string $p): bool => $p === 'admin.ai';
        $this->assertCount(1, $registry->forScreen('demo', $noBoss));
    }

    public function testNothingWithoutTheAssistantPermission(): void
    {
        $registry = new AiGenerators();
        $registry->register($this->generator('demo.open'));

        $this->assertSame([], $registry->forScreen('demo', static fn(string $p): bool => $p !== 'admin.ai'));
    }

    public function testTakenIdThrows(): void
    {
        $registry = new AiGenerators();
        $registry->register($this->generator('demo.open'));

        $this->expectException(InvalidArgumentException::class);
        $registry->register($this->generator('demo.open'));
    }

    public function testDeclarationIsChecked(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AiGenerator('Demo Open', 'demo', 'L', 'P', 'G', ['demo_things']);
    }

    public function testCapabilitiesAreRequired(): void
    {
        $this->expectException(InvalidArgumentException::class);
        new AiGenerator('demo.open', 'demo', 'L', 'P', 'G', []);
    }
}
