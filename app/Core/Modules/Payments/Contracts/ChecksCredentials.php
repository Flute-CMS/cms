<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Contracts;

use Flute\Core\Modules\Payments\Gateway\GatewayContext;

/** Optional: a live check of the saved keys. Must not create a payment. */
interface ChecksCredentials
{
    /** @return ?string null when the gateway accepted the keys, otherwise an i18n key with the reason */
    public function check(GatewayContext $ctx): ?string;
}
