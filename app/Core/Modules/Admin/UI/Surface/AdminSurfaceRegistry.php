<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Surface;

use Flute\Admin\UI\Surface\Contracts\AdminSurface;

/**
 * Process-wide registry of admin {@see AdminSurface}s, a separate singleton from the public WireRegistry. An unknown id yields null (404), so a request string never reaches an unregistered surface.
 */
final class AdminSurfaceRegistry
{
    /** @var array<string, AdminSurface> */
    private array $surfaces = [];

    public function register(AdminSurface $surface): self
    {
        $this->surfaces[$surface->id()] = $surface;

        return $this;
    }

    public function has(string $id): bool
    {
        return isset($this->surfaces[$id]);
    }

    public function get(string $id): ?AdminSurface
    {
        return $this->surfaces[$id] ?? null;
    }

    /**
     * @return array<string, AdminSurface>
     */
    public function all(): array
    {
        return $this->surfaces;
    }
}
