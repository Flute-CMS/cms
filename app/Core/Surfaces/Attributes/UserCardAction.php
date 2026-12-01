<?php

declare(strict_types = 1);

namespace Flute\Core\Surfaces\Attributes;

use Attribute;
use Flute\Core\Surfaces\SurfaceKeys;

#[Attribute(Attribute::TARGET_CLASS)]
final class UserCardAction extends Surface
{
    /**
     * @param ?string $audience to whom the action is ever offered (`Audience::PUBLIC`, `OWNER`, `STAFF`): the
     *  user card tells from it and `permission` alone, asking no provider, that a viewer would get no action
     *  at all; null — not said, any signed-in viewer may get one
     */
    public function __construct(
        int $order = 0,
        ?string $permission = null,
        public readonly ?string $audience = null,
    ) {
        parent::__construct($order, $permission);
    }

    public function key(): string
    {
        return SurfaceKeys::USER_CARD_ACTION;
    }
}
