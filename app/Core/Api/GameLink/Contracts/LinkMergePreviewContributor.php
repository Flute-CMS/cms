<?php

declare(strict_types = 1);

namespace Flute\Core\Api\GameLink\Contracts;

use Flute\Core\Database\Entities\Player;
use Flute\Core\Players\Values\IdentityRef;

/**
 * Adds lines to the merge card a player confirms on the site after `/link CODE`.
 * Register under SurfaceKeys::LINK_MERGE_PREVIEW; called once, at claim time, and stored with the claim.
 */
interface LinkMergePreviewContributor
{
    /**
     * @param Player|null $player the game-only player that will merge, null when the identity is new
     * @return list<array{label: string, value: string}> already translated, short
     */
    public function preview(IdentityRef $identity, ?Player $player): array;
}
