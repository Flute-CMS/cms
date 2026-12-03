<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Services;

use Flute\Core\Router\Contracts\RouterInterface;

/**
 * Slug collisions are blocked BEFORE publish: "system route wins"
 * is true for the router, but a page named `login` would otherwise never open
 * and the owner would not know why.
 */
final class ReservedSlugRegistry
{
    public const HOME = 'home';

    private const CORE = [
        'admin',
        'studio',
        'api',
        'wire',
        'login',
        'logout',
        'register',
        'profile',
        'search',
        'offline',
        'install',
    ];

    /** @var array<string, true> */
    private array $extra = [];

    public function __construct(
        private readonly RouterInterface $router,
    ) {
    }

    /** Modules add their reserves via this method. */
    public function register(string ...$slugs): void
    {
        foreach ($slugs as $slug) {
            $this->extra[strtolower($slug)] = true;
        }
    }

    /** @deprecated use register() instead */
    public function reserve(string ...$slugs): void
    {
        $this->register(...$slugs);
    }

    /** Same as isListed(): listed reserve, WITHOUT router check. */
    public function has(string $slug): bool
    {
        return $this->isListed($slug);
    }

    /** Normalized slug when listed, null otherwise. */
    public function get(string $slug): ?string
    {
        return $this->isListed($slug) ? strtolower($slug) : null;
    }

    /**
     * Explicit reserves (CORE + module); the leading-underscore rule is not enumerable.
     *
     * @return list<string>
     */
    public function all(): array
    {
        return array_values(array_unique([...self::CORE, ...array_keys($this->extra)]));
    }

    /** Listed reserve (CORE + module + leading underscore), WITHOUT router check. */
    public function isListed(string $slug): bool
    {
        $slug = strtolower($slug);

        return (
            $slug === ''
            || str_starts_with($slug, '_')
            || in_array($slug, self::CORE, true)
            || isset($this->extra[$slug])
        );
    }

    public function isReserved(string $slug): bool
    {
        $slug = strtolower($slug);

        if ($this->isListed($slug)) {
            return true;
        }

        if ($slug === self::HOME) {
            return false;
        }

        // Actual top-level GET route (hasRoute compares paths literally,
        // does not match patterns — our own /{slug} fallback is not hit here).
        return $this->router->hasRoute('/' . $slug, 'GET');
    }
}
