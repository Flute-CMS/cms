<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations\Market\Events;

use Symfony\Contracts\EventDispatcher\Event;

final class MarketPricesUpdated extends Event
{
    public const NAME = 'flute.market.prices_updated';

    public function __construct(
        public readonly int $appId,
    ) {
    }
}
