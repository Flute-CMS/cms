<?php

declare(strict_types = 1);

namespace Flute\Tests\PHPStan\Fixtures\app\Core;

use Flute\Core\Support\BaseController;
use Flute\Modules\Shop\Services\CartService;

// Prose about Flute\Modules\Shop is fine in comments.
/** @see \Flute\Modules\Shop\Services\CartService docblocks are fine too */
function module_reference_fixture(object $x): mixed
{
    new \Flute\Modules\Shop\Services\OrderService();
    \Flute\Modules\Shop\Shop::boot();

    if ($x instanceof \Flute\Modules\Shop\Entities\Order) {
        return 'Flute\\Modules\\Shop\\Entities\\Order';
    }

    $ok = 'install Flute\\Modules\\Shop via the marketplace';

    return [CartService::class, BaseController::class, $ok];
}
