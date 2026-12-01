<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;
use Flute\Core\Modules\Payments\Services\PaymentPromo;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class PromoGuestReasonIntegrationTest extends IntegrationTestCase
{
    public function test_guest_learns_nothing_about_the_named_account(): void
    {
        $this->bootApp();

        foreach (['lk.promo_role_not_allowed', 'lk.promo_user_limit', 'lk.promo_used'] as $key) {
            self::assertTrue(PaymentPromo::aboutAccount(new PaymentPromoException(__($key))), $key);
        }

        self::assertFalse(PaymentPromo::aboutAccount(new PaymentPromoException(__('lk.promo_expired'))));
        self::assertFalse(PaymentPromo::aboutAccount(new PaymentPromoException(__('lk.promo_not_found'))));
    }
}
