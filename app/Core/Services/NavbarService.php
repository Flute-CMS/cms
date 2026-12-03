<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\ModulesManager\ModuleMenu;
use Flute\Core\Navbar\NavbarItemFormat;
use Flute\Core\Support\Device;

class NavbarService
{
    public const CACHE_KEY = 'flute.navbar.items';

    public const CACHE_TAG = 'navbar';

    protected const CACHE_TIME = 24 * 60 * 60;

    protected ?array $cachedNavbarItems = null;

    protected bool $performance;

    private NavbarItemFormat $format;

    private Device $agent;

    private ?bool $isMobileCached = null;

    public function __construct(NavbarItemFormat $format, Device $agent)
    {
        $this->format = $format;
        $this->agent = $agent;

        if (is_installed()) {
            $this->performance = is_performance();
        } else {
            $this->performance = false;
        }
    }

    private function isMobileDevice(): bool
    {
        return $this->isMobileCached ??= $this->agent->isMobile();
    }

    /**
     * Lazily loads navbar items from cache/DB on first access.
     */
    protected function loadItems(): array
    {
        if ($this->cachedNavbarItems !== null) {
            return $this->cachedNavbarItems;
        }

        if (!is_installed()) {
            $this->cachedNavbarItems = [];

            return $this->cachedNavbarItems;
        }

        $cacheKey =
            self::CACHE_KEY
            . '.'
            . ( user()->isLoggedIn() ? self::audience() : 'guest' )
            . '.'
            . ( $this->isMobileDevice() ? 'mobile' : 'desktop' )
            . '.'
            . app()->getLang();

        $cacheTime = is_development() ? 30 : self::CACHE_TIME;
        try {
            $this->cachedNavbarItems = ModuleMenu::shape(cache()->callback(
                $cacheKey,
                fn() => $this->getDefaultNavbarItems(),
                $cacheTime,
                [self::CACHE_TAG],
            ));
        } catch (\Throwable $e) {
            logs('database')->warning('Navbar items lookup failed: ' . $e->getMessage());
            $this->cachedNavbarItems = [];
        }

        return $this->cachedNavbarItems;
    }

    /** The menu follows the roles alone: a role given or taken picks another copy, and accounts alike share one. */
    private static function audience(): string
    {
        $roles = array_map(
            static fn($role): string => (string) $role->name,
            user()->getCurrentUser()?->getSortedRoles() ?? [],
        );

        return 'r' . md5(implode(',', $roles));
    }

    /**
     * Add navbar item to cached items if user has access to it
     *
     * @param NavbarItem $item Navbar item to add
     */
    public function add(NavbarItem $item): self
    {
        $this->loadItems();

        if ($this->hasAccess($item)) {
            $this->cachedNavbarItems[] = $this->format->format($item);
        }

        return $this;
    }

    public function all(bool $ignoreAuth = false): array
    {
        if (!$ignoreAuth) {
            return $this->loadItems();
        }

        try {
            return $this->getDefaultNavbarItems(true);
        } catch (\Throwable $e) {
            logs('database')->warning('Navbar items lookup failed: ' . $e->getMessage());

            return [];
        }
    }

    public function count(bool $ignoreAuth = false): int
    {
        return count($this->all($ignoreAuth));
    }

    public function topLevel(int $limit = 4, bool $ignoreAuth = false): array
    {
        return array_slice($this->all($ignoreAuth), 0, max(0, $limit));
    }

    public function overflow(int $limit = 4, bool $ignoreAuth = false): array
    {
        return array_slice($this->all($ignoreAuth), max(0, $limit));
    }

    public function mobileNavMode(int $limit = 4, bool $ignoreAuth = false): string
    {
        $count = $this->count($ignoreAuth);

        if ($count === 0) {
            return 'empty';
        }

        return $count <= $limit ? 'tabbar' : 'hybrid';
    }

    /**
     * Checks if user has access to navbar item
     *
     * @param NavbarItem $item Navbar item to check
     * @param bool $ignoreAuth Ignore auth rules
     */
    public function hasAccess(NavbarItem $item, bool $ignoreAuth = false): bool
    {
        $isLoggedIn = user()->isLoggedIn();
        $isMobile = $this->isMobileDevice();

        if (!$ignoreAuth) {
            if ($item->visibleOnlyForGuests && $isLoggedIn) {
                return false;
            }

            if ($item->visibleOnlyForLoggedIn && !$isLoggedIn) {
                return false;
            }
        }

        switch ($item->visibility) {
            case 'desktop':
                if ($isMobile) {
                    return false;
                }

                break;
            case 'mobile':
                if (!$isMobile) {
                    return false;
                }

                break;
            case 'all':
            default:
                break;
        }

        if (count($item->roles) === 0) {
            return true;
        }

        $highestPriority = user()->getHighestPriority();

        foreach ($item->roles as $role) {
            if (user()->hasRole($role->name) || $highestPriority > $role->priority) {
                return true;
            }
        }

        return false;
    }

    protected function getDefaultNavbarItems(bool $ignoreAuth = false): array
    {
        $allItems = NavbarItem::query()->load(['roles', 'parent'])->orderBy('position', 'ASC')->fetchAll();

        return $this->buildTree($allItems, $ignoreAuth);
    }

    protected function buildTree(array $items, bool $ignoreAuth = false): array
    {
        $byParent = [];

        foreach ($items as $item) {
            if (!$ignoreAuth && !$this->hasAccess($item)) {
                continue;
            }

            $parentId = $item->parent ? $item->parent->id : 0;
            $byParent[$parentId][] = $item;
        }

        return $this->buildSubtree($byParent, 0, $ignoreAuth);
    }

    protected function buildSubtree(array &$byParent, int $parentId, bool $ignoreAuth): array
    {
        if (!isset($byParent[$parentId])) {
            return [];
        }

        $tree = [];
        if (!is_array($byParent[$parentId])) {
            return [];
        }

        $items = array_values($byParent[$parentId]);

        usort($items, static fn($a, $b) => (int) ( $a->position ?? 0 ) <=> (int) ( $b->position ?? 0 ));

        foreach ($items as $item) {
            $children = $this->buildSubtree($byParent, $item->id, $ignoreAuth);
            $tree[] = $this->format->format($item, $children);
        }

        return $tree;
    }
}
