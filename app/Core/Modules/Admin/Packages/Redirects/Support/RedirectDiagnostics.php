<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Redirects\Support;

use Flute\Core\Database\Entities\Redirect;
use Flute\Core\Listeners\RedirectsListener;
use Flute\Core\Support\RedirectChain;
use Throwable;

/**
 * Checks mirror RedirectsListener: rules key on the decoded request URI, and the first matching rule wins.
 */
final class RedirectDiagnostics
{
    public const RELATIVE = 'relative';
    public const SELF = 'self';
    public const DUPLICATE = 'duplicate';
    public const LOOP = 'loop';
    public const SHADOW = 'shadow';

    /** @var array<int, list<string>> */
    private array $issues = [];

    /**
     * @param list<array{id: int, from: string, to: string, conditional?: bool}> $rules
     * @param bool $withRoutes also report rules that sit on top of a real route
     */
    public function __construct(
        array $rules,
        private bool $withRoutes = false,
    ) {
        $this->analyze($rules);
    }

    /**
     * Analyse the stored rule set. Callers that already hold the rules should
     * build the object directly instead of paying for this read.
     */
    public static function overAll(bool $withRoutes = false): self
    {
        $rules = [];

        /** @var list<Redirect> $redirects */
        $redirects = rep(Redirect::class)
            ->select()
            ->load('conditionGroups')
            ->load('conditionGroups.conditions')
            ->fetchAll();

        foreach ($redirects as $redirect) {
            $conditional = false;
            foreach ($redirect->conditionGroups as $group) {
                if (( $group->conditions ?? [] ) !== []) {
                    $conditional = true;
                    break;
                }
            }

            $rules[] = [
                'id' => $redirect->id,
                'from' => $redirect->fromUrl,
                'to' => $redirect->toUrl,
                'conditional' => $conditional,
            ];
        }

        return new self($rules, $withRoutes);
    }

    /**
     * @return list<string>
     */
    public function issuesFor(int $id): array
    {
        return $this->issues[$id] ?? [];
    }

    /**
     * @param list<array{id: int, from: string, to: string, conditional?: bool}> $rules
     */
    private function analyze(array $rules): void
    {
        $routes = $this->withRoutes ? $this->routePaths() : [];

        $blockingAt = [];
        $targets = [];
        foreach ($rules as $index => $rule) {
            $from = RedirectsListener::decoded($rule['from']);

            if (!array_key_exists($from, $targets)) {
                $targets[$from] = RedirectsListener::decoded($rule['to']);
            }

            // Only an unconditional rule swallows the path: a conditional one falls through.
            if (!array_key_exists($from, $blockingAt) && ( $rule['conditional'] ?? false ) === false) {
                $blockingAt[$from] = $index;
            }
        }

        foreach ($rules as $index => $rule) {
            $issues = [];
            $from = RedirectsListener::decoded($rule['from']);
            $to = RedirectsListener::decoded($rule['to']);

            if (!str_starts_with($from, '/')) {
                $issues[] = self::RELATIVE;
            }

            if ($from === $to) {
                $issues[] = self::SELF;
            } elseif (RedirectChain::loops($from, $to, $targets)) {
                $issues[] = self::LOOP;
            }

            if (( $blockingAt[$from] ?? $index ) < $index) {
                $issues[] = self::DUPLICATE;
            }

            if (isset($routes[$this->routeKey($from)])) {
                $issues[] = self::SHADOW;
            }

            $this->issues[$rule['id']] = $issues;
        }
    }

    /**
     * Static routes only: matching parameterised ones needs the real matcher, and a false alarm is worse than a miss.
     *
     * @return array<string, true>
     */
    private function routePaths(): array
    {
        $paths = [];

        try {
            foreach (router()->getRoutes() as $route) {
                $path = $route->getPath();

                if (!str_contains($path, '{')) {
                    $paths[$this->routeKey($path)] = true;
                }
            }
        } catch (Throwable) {
            return [];
        }

        return $paths;
    }

    private function routeKey(string $path): string
    {
        $path = explode('?', $path, 2)[0];
        $path = rtrim($path, '/');

        return $path === '' ? '/' : $path;
    }
}
