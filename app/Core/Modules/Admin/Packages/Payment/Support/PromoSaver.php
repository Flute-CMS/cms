<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Database\Entities\PromoCode;
use Flute\Core\Database\Entities\Role;

/**
 * Validates and persists a promo code from wire form input; returns a field => message map (empty on success).
 */
final class PromoSaver
{
    /**
     * @param array<string, mixed> $data
     * @return array<string, string> field => first error (empty when persisted)
     */
    public function save(PromoCode $code, array $data): array
    {
        $errors = $this->validate($code, $data);
        if ($errors !== []) {
            return $errors;
        }

        $code->code = trim((string) $data['code']);
        $code->type = (string) $data['type'];
        $code->value = (float) MoneyInput::amount($data[self::valueField($data)]);
        $code->max_usages = $this->intOrNull($data['max_usages'] ?? null);
        $code->max_uses_per_user = $this->intOrNull($data['max_uses_per_user'] ?? null);
        $code->minimum_amount = MoneyInput::amount($data['minimum_amount'] ?? null) ?: null;
        $code->expires_at = $this->parseDate($data['expires_at'] ?? null);

        // Persist before syncing M2M roles: save() on an unpersisted entity is a no-op, and a later save would turn into an UPDATE (id=0).
        $code->save();

        $this->syncRoles($code, (array) ( $data['allowed_roles'] ?? [] ));

        return [];
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function validate(PromoCode $code, array $data): array
    {
        $errors = [];

        $codeValue = trim((string) ( $data['code'] ?? '' ));
        // A code saved before the format rule keeps working, so an edit of its other fields still saves.
        if ($codeValue === '') {
            $errors['code'] = __('admin-payment.errors.code_required');
        } elseif (
            ( !isset($code->id) || $code->code !== $codeValue )
            && preg_match('/^[A-Za-z0-9_-]+$/', $codeValue) !== 1
        ) {
            $errors['code'] = __('admin-payment.errors.code_format');
        } else {
            $existing = PromoCode::findOne(['code' => $codeValue]);
            if ($existing !== null && ( !isset($code->id) || $existing->id !== $code->id )) {
                $errors['code'] = __('admin-payment.messages.promo_exists');
            }
        }

        $type = (string) ( $data['type'] ?? '' );
        if ($type !== 'amount' && $type !== 'percentage') {
            $errors['type'] = __('admin-payment.messages.promo_invalid_type');
        }

        // A percentage above 100 could be saved but never applied: the purchase refuses it.
        $field = self::valueField($data);
        $value = MoneyInput::amount($data[$field] ?? null);
        if ($value === null || $value <= 0 || $type === 'percentage' && $value > 100) {
            $errors[$field] = __(
                'admin-payment.messages.promo_invalid_' . ( $type === 'percentage' ? 'percent' : 'value' ),
            );
        }

        $minimum = $data['minimum_amount'] ?? null;
        if (!MoneyInput::blank($minimum) && MoneyInput::amount($minimum) === null) {
            $errors['minimum_amount'] = __('admin-payment.errors.amount_range');
        }

        return $errors;
    }

    /**
     * The form posts one input per kind (`value_percent` / `value_amount`); a plain `value` still wins.
     *
     * @param array<string, mixed> $data
     */
    private static function valueField(array $data): string
    {
        if (isset($data['value']) && $data['value'] !== '') {
            return 'value';
        }

        return ( $data['type'] ?? '' ) === 'percentage' ? 'value_percent' : 'value_amount';
    }

    /**
     * @param array<mixed> $roleIds
     */
    private function syncRoles(PromoCode $code, array $roleIds): void
    {
        $code->clearRoles();

        $wanted = array_map('intval', array_filter($roleIds, static fn($v) => $v !== '' && $v !== null));
        if ($wanted === []) {
            $code->save();

            return;
        }

        foreach (Role::findAll() as $role) {
            if (in_array($role->id, $wanted, true)) {
                $code->addRole($role);
            }
        }

        $code->save();
    }

    private function intOrNull(mixed $value): ?int
    {
        if ($value === null || $value === '' || (int) $value <= 0) {
            return null;
        }

        return (int) $value;
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        $str = trim((string) ( $value ?? '' ));
        if ($str === '') {
            return null;
        }

        $tz = new DateTimeZone((string) ( config('app.timezone') ?: date_default_timezone_get() ));

        try {
            return new DateTimeImmutable($str, $tz);
        } catch (\Throwable) {
            return null;
        }
    }
}
