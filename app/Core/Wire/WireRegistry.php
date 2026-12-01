<?php

declare(strict_types = 1);

namespace Flute\Core\Wire;

use Flute\Core\Wire\Contracts\WireSurface;

/**
 * Process-wide registry of public {@see WireSurface}s.
 *
 * An unknown `?_surface` id yields null, so a request string can never reach an unregistered surface.
 */
final class WireRegistry
{
    /** @var array<string, WireSurface> */
    private array $surfaces = [];

    /** @var array<string, class-string<WireSurface>|\Closure(): WireSurface> */
    private array $lazy = [];

    public function register(WireSurface $surface): self
    {
        $this->surfaces[$surface->id()] = $surface;
        unset($this->lazy[$surface->id()]);

        return $this;
    }

    /**
     * A class or closure is built only when a request first names it; a ready instance would be built for nothing.
     *
     * @param class-string<WireSurface>|\Closure(): WireSurface $surface a class for the container, or what builds it
     */
    public function lazy(string $id, string|\Closure $surface): self
    {
        if (!isset($this->surfaces[$id])) {
            $this->lazy[$id] = $surface;
        }

        return $this;
    }

    public function has(string $id): bool
    {
        return isset($this->surfaces[$id]) || isset($this->lazy[$id]);
    }

    public function get(string $id): ?WireSurface
    {
        if (!isset($this->lazy[$id])) {
            return $this->surfaces[$id] ?? null;
        }

        $make = $this->lazy[$id];
        $surface = $make instanceof \Closure ? $make() : app($make);

        if (!$surface instanceof WireSurface || $surface->id() !== $id) {
            unset($this->lazy[$id]);

            if (function_exists('logs')) {
                logs()->warning('A lazy wire surface does not answer to the id it was registered under.', [
                    'id' => $id,
                ]);
            }

            return null;
        }

        // A worker serves the next visitor from this registry: the surface is built again for them.
        if (defined('FLUTE_WORKER') && FLUTE_WORKER) {
            return $surface;
        }

        unset($this->lazy[$id]);

        return $this->surfaces[$id] = $surface;
    }

    /** @return array<string, WireSurface> */
    public function all(): array
    {
        $all = $this->surfaces;

        foreach (array_keys($this->lazy) as $id) {
            $surface = $this->get($id);

            if ($surface !== null) {
                $all[$id] = $surface;
            }
        }

        return $all;
    }
}
