<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Generators;

use Closure;
use Flute\Core\Ai\Tools\ToolRegistry;
use InvalidArgumentException;
use Throwable;

/**
 * Flute AI menus per screen; register from a provider's boot(), naming the screen on the page header prop `ai`.
 */
final class AiGenerators
{
    /** @var list<Closure(self): void> */
    private array $deferred = [];

    /** @var array<string, AiGenerator> */
    private array $generators = [];

    /** @throws InvalidArgumentException on a taken id */
    public function register(AiGenerator $generator): void
    {
        if (isset($this->generators[$generator->id])) {
            throw new InvalidArgumentException("AI generator '{$generator->id}' is already registered.");
        }

        $this->generators[$generator->id] = $generator;
    }

    /**
     * Runs `$register` when a menu is first read, so a screen without one loads none of them.
     *
     * @param Closure(self): void $register
     */
    public function later(Closure $register): void
    {
        if (defined('FLUTE_WORKER') && FLUTE_WORKER) {
            $register($this);

            return;
        }

        $this->deferred[] = $register;
    }

    private function settle(): void
    {
        while ($this->deferred !== []) {
            try {
                array_shift($this->deferred)($this);
            } catch (Throwable $e) {
                logs()->error('AI generators were not registered: ' . $e->getMessage());
            }
        }
    }

    public function get(string $id): ?AiGenerator
    {
        $this->settle();

        return $this->generators[$id] ?? null;
    }

    /**
     * @param callable(string): bool $can
     * @return list<AiGenerator>
     */
    public function forScreen(string $screen, callable $can): array
    {
        $this->settle();

        return array_values(array_filter(
            $this->generators,
            fn(AiGenerator $g): bool => $g->screen === $screen && $this->allowed($g, $can),
        ));
    }

    /** @param callable(string): bool $can */
    public function allowed(AiGenerator $generator, callable $can): bool
    {
        return (
            $can('admin.ai')
            && ( $generator->permission === null || ToolRegistry::permits($generator->permission, $can) )
        );
    }
}
