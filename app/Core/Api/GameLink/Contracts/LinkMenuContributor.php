<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink\Contracts;

use Flute\Core\Api\GameLink\Menu\MenuContext;

/**
 * Adds entries to the in-game menu; register under `SurfaceKeys::LINK_MENU_CONTRIBUTOR`.
 *
 * Items nest under a page via `parent`; button actions stay server-side (the plugin posts back only the id).
 * Generic action types run in core; custom ones and toggles call handle() of the declaring contributor.
 */
interface LinkMenuContributor
{
    /** @return list<array<string, mixed>> */
    public function items(MenuContext $context): array;

    /**
     * @param array<string, mixed> $payload
     * @return array<string, mixed> result fields: result, message, notify, refresh, open_url
     */
    public function handle(string $itemId, MenuContext $context, array $payload): array;
}
