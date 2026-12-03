<?php

declare(strict_types = 1);

namespace Flute\Core\Navbar;

use Flute\Core\Database\Entities\NavbarItem;
use Flute\Core\Support\UrlSupport;

class NavbarItemFormat
{
    /**
     * @param array|null $childrenOverride pre-built children (skips the ORM relation); null iterates $navbarItem->children
     */
    public function format(NavbarItem $navbarItem, ?array $childrenOverride = null): array
    {
        $result = [
            'id' => $navbarItem->id,
            'title' => $navbarItem->title,
            'description' => $navbarItem->description,
            'url' => $this->formatUrl($navbarItem->url),
            'icon' => $navbarItem->icon ?? '',
            'new_tab' => (bool) $navbarItem->new_tab,
            'target' => $navbarItem->new_tab ? '_blank' : '_self',
            'children' => [],
            'roles' => [],
        ];

        if ($childrenOverride !== null) {
            $result['children'] = $childrenOverride;
        } else {
            foreach ($navbarItem->children as $child) {
                $result['children'][] = $this->format($child);
            }
        }

        foreach ($navbarItem->roles as $role) {
            $result['roles'][] = $role->name;
        }

        return $result;
    }

    protected function formatUrl(?string $url): string
    {
        if ($url === null || trim($url) === '') {
            return '#';
        }

        return UrlSupport::external($url) ?? (string) url($url);
    }
}
