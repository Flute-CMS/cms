<?php

declare(strict_types = 1);

namespace Flute\Core\Router;

/**
 * Route names / paths (glob `*`) whose rate limit must fail closed (503) when the
 * limiter storage is down — auth and money endpoints a module adds, on top of
 * `config('rate_limit.fail_closed.routes')`. Register from `boot()`:
 * `app(FailClosedRoutes::class)->register('mymodule.login', 'mymodule.pay.*')`.
 */
final class FailClosedRoutes
{
    /** @var array<string, true> */
    private array $patterns = [];

    public function register(string ...$patterns): void
    {
        foreach ($patterns as $pattern) {
            $pattern = trim($pattern, '/ ');
            if ($pattern !== '') {
                $this->patterns[$pattern] = true;
            }
        }
    }

    /** @return list<string> */
    public function all(): array
    {
        return array_keys($this->patterns);
    }
}
