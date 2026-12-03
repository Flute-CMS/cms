<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Services;

use DateTimeImmutable;
use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PromoCode;
use Flute\Core\Database\Entities\PromoCodeUsage;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Enums\PromoType;
use Flute\Core\Modules\Payments\Exceptions\PaymentPromoException;

class PaymentPromo
{
    private const NO_AMOUNT_YET = 1.0e12;

    /** A guest names any account: what the code says about that account's roles and past use is not theirs to read. */
    public static function aboutAccount(PaymentPromoException $e): bool
    {
        return in_array(
            $e->getMessage(),
            [__('lk.promo_role_not_allowed'), __('lk.promo_user_limit'), __('lk.promo_used')],
            true,
        );
    }

    /**
     * @param ?string $code Promo code to validate.
     * @param int $userId User ID for whom the promo code is being validated.
     * @param float $amount Amount the player pays, in the payment currency
     * @param string $currency That payment currency's code: the minimum is kept in the site currency
     *
     * @throws PaymentPromoException
     */
    public function validate(
        ?string $code,
        int $userId = 0,
        float $amount = 0,
        bool $lock = false,
        string $currency = '',
    ): array {
        if ($code === null || trim($code) === '') {
            throw new PaymentPromoException(__('lk.promo_is_empty'));
        }

        $code = trim($code);

        $promoCode = $lock ? PromoCode::query()->forUpdate()->where(['code' => $code])->fetchOne() : $this->get($code);

        if ($promoCode === null) {
            throw new PaymentPromoException(__('lk.promo_not_found'));
        }

        if ($promoCode->expires_at !== null && $promoCode->expires_at <= $this->now()) {
            throw new PaymentPromoException(__('lk.promo_expired'));
        }

        // The threshold is in the site currency: one number means the same top-up whatever the player pays in.
        // An amount that is not typed yet arrives as "more than any minimum" and is not money to convert.
        if ($promoCode->minimum_amount !== null && $amount < self::NO_AMOUNT_YET) {
            $rate = $this->rate($currency);
            $minimum = Minor::of($promoCode->minimum_amount);
            if (Minor::convert(Minor::of($amount), $rate) < $minimum) {
                throw new PaymentPromoException(__('lk.promo_minimum_amount', [
                    ':amount' => Minor::major((int) ceil($minimum / $rate)),
                    ':currency' => $currency !== '' ? $currency : (string) config('lk.currency_view'),
                ]));
            }
        }

        if ($promoCode->type === 'percentage') {
            if ($promoCode->value <= 0 || $promoCode->value > 100) {
                throw new PaymentPromoException(__('lk.promo_invalid_percentage'));
            }
        }

        $currentUserId = (int) ( $userId === 0 ? user()->getCurrentUser()->id : $userId );

        // Count total usages (forUpdate when inside a transaction to prevent race conditions)
        $usageQuery = PromoCodeUsage::query()->where('promoCode_id', $promoCode->id);
        if ($lock) {
            $usageQuery = $usageQuery->forUpdate();
        }
        $totalUsages = (int) $usageQuery->count();

        $userUsageQuery = PromoCodeUsage::query()
            ->where('promoCode_id', $promoCode->id)
            ->where('user_id', $currentUserId);
        if ($lock) {
            $userUsageQuery = $userUsageQuery->forUpdate();
        }
        $userUsageCount = (int) $userUsageQuery->count();

        if ($promoCode->max_usages !== null && $totalUsages >= $promoCode->max_usages) {
            throw new PaymentPromoException(__('lk.promo_limit'));
        }

        if (!empty($promoCode->roles)) {
            $currentUser = $userId === 0 ? user()->getCurrentUser() : User::findByPK($userId);
            if ($currentUser) {
                $userRoleIds = array_map(static fn($role) => $role->id, $currentUser->roles);
                $promoRoleIds = array_map(static fn($role) => $role->id, $promoCode->roles);
                $hasAllowedRole = !empty(array_intersect($userRoleIds, $promoRoleIds));

                if (!$hasAllowedRole) {
                    throw new PaymentPromoException(__('lk.promo_role_not_allowed'));
                }
            }
        }

        if ($promoCode->max_uses_per_user !== null) {
            if ($userUsageCount >= $promoCode->max_uses_per_user) {
                throw new PaymentPromoException(__('lk.promo_user_limit'));
            }
        } elseif ($userUsageCount > 0) {
            throw new PaymentPromoException(__('lk.promo_used'));
        }

        return [
            'message' => $this->getPromoMessage($promoCode),
            'type' => $promoCode->type,
            'value' => $promoCode->value,
        ];
    }

    protected function now(): DateTimeImmutable
    {
        return new DateTimeImmutable();
    }

    protected function rate(string $currency): float
    {
        $paidIn = $currency !== '' ? Currency::findOne(['code' => $currency]) : null;

        return $paidIn instanceof Currency && $paidIn->exchange_rate > 0 ? $paidIn->exchange_rate : 1.0;
    }

    /**
     * @param string $code Promo code to retrieve.
     * @return PromoCode|null Returns the PromoCode entity or null if not found.
     */
    public function get(string $code): ?PromoCode
    {
        return PromoCode::findOne(['code' => $code]);
    }

    public function exists(string $code): bool
    {
        return !empty(PromoCode::findOne(['code' => $code]));
    }

    /**
     * @param string $code Promo code to create.
     * @param string $type Type of the promo (amount, percentage).
     * @param float $value Value of the promo.
     * @param DateTimeImmutable  $expires_at Expiration date of the promo code.
     * @return PromoCode Returns the newly created PromoCode entity.
     */
    public function create(string $code, string $type, float $value, DateTimeImmutable $expires_at): PromoCode
    {
        $promoCode = new PromoCode();
        $promoCode->code = $code;
        $promoCode->type = $type;
        $promoCode->value = $value;
        $promoCode->expires_at = $expires_at;

        transaction($promoCode)->run();

        return $promoCode;
    }

    /**
     * @param string $code Promo code to delete.
     */
    public function delete(string $code): void
    {
        $promoCode = $this->get($code);

        if ($promoCode !== null) {
            transaction($promoCode, 'delete')->run();
        }
    }

    /**
     * @throws PaymentPromoException
     */
    protected function getPromoMessage(PromoCode $promoCode): string
    {
        $promoType = PromoType::tryFromValue($promoCode->type);

        return match ($promoType) {
            PromoType::Amount => __('lk.promo_amount', [
                ':value' => $promoCode->value,
                ':currency' => config('lk.currency_view'),
            ]),
            PromoType::Percentage => __('lk.promo_percentage', [':percentage' => $promoCode->value]),
            default => throw new PaymentPromoException(__('lk.promo_invalid_type')),
        };
    }
}
