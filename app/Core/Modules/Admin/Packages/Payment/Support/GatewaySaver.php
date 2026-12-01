<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Support;

use Flute\Core\Database\Entities\Currency;
use Flute\Core\Database\Entities\PaymentGateway;
use Flute\Core\Modules\Payments\Gateway\GatewayRegistry;
use Flute\Core\Modules\Payments\Gateway\PaymentMethod;
use Flute\Core\Modules\Payments\Gateway\PaymentMethods;
use Flute\Core\Modules\Payments\Services\CodeRedemption;

/**
 * Validates and persists a gateway from wire form input; returns a field => message map, empty on success.
 */
final class GatewaySaver
{
    /**
     * Update an existing gateway.
     *
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    public function save(PaymentGateway $gateway, array $data): array
    {
        $name = trim((string) ( $data['name'] ?? '' ));
        if ($name === '') {
            return ['name' => __('admin-payment.errors.name_required')];
        }

        if (PaymentGateway::query()->where('name', $name)->where('id', '!=', $gateway->id)->count() > 0) {
            return ['name' => __('admin-payment.errors.name_taken')];
        }

        $errors = $this->amountErrors($data);
        if ($errors !== []) {
            return $errors;
        }

        $currencyIds = $this->normalizeCurrencyIds($data['currencies'] ?? null);
        $refusal = $this->currencyRefusal($gateway->adapter, $currencyIds);
        if ($refusal !== null) {
            return ['currencies' => $refusal];
        }

        // An enabled gateway without a currency is silently missing from the top-up window.
        $enabled = array_key_exists('enabled', $data)
            ? filter_var($data['enabled'], FILTER_VALIDATE_BOOLEAN)
            : $gateway->enabled;
        if ($enabled && $currencyIds === []) {
            return ['currencies' => __('admin-payment.errors.currency_required')];
        }

        $settings = $this->extractSettings($data, $gateway->adapter);
        $errors = DriverFields::rows($gateway->adapter, $settings);
        if ($errors !== []) {
            return $errors;
        }

        // Secrets are never sent to the browser, so an empty secret input means
        // "keep the saved one", not "erase it".
        $saved = $gateway->getSettings();
        foreach ($settings as $key => $value) {
            if (
                ( $value === '' || $value === null )
                && ( $saved[$key] ?? '' ) !== ''
                && DriverFields::keepsSaved($gateway->adapter, (string) $key)
            ) {
                $settings[$key] = $saved[$key];
            }
        }

        if ($settings !== []) {
            $errors = DriverFields::validate(DriverFields::rules($gateway->adapter), $settings);
            if ($errors !== []) {
                return $errors;
            }
            // A gateway driver's row holds only what it declares: a key it no longer
            // declares is dropped on the next save.
            $declared = DriverFields::definition($gateway->adapter) !== null
                ? array_intersect_key($saved, DriverFields::rules($gateway->adapter))
                : $saved;
            $gateway->setSettings($settings + $declared);
        }

        $this->applyCommonFields($gateway, $name, $data);
        $gateway->saveOrFail();

        $this->syncCurrencies($gateway, $currencyIds);

        $this->bustCaches();

        return $this->codeRefusal($gateway);
    }

    /**
     * Create a new gateway from the create-wizard payload.
     *
     * @param array<string, mixed> $data
     * @return array{0: ?PaymentGateway, 1: array<string, string>} [gateway|null, errors]
     */
    public function create(array $data): array
    {
        $name = trim((string) ( $data['name'] ?? '' ));
        if ($name === '') {
            return [null, ['name' => __('admin-payment.errors.name_required')]];
        }

        $adapter = trim((string) ( $data['adapter'] ?? '' ));
        if ($adapter === '') {
            return [null, ['adapter' => __('admin-payment.messages.select_payment_system')]];
        }

        if (!app(GatewayRegistry::class)->has($adapter)) {
            return [null, ['_form' => __('admin-payment.messages.no_payment_drivers')]];
        }

        // Both columns are unique: say which one is taken instead of failing on the insert.
        $taken = PaymentGateway::findOne(['adapter' => $adapter]);
        if ($taken instanceof PaymentGateway) {
            return [null, ['_form' => __('admin-payment.errors.adapter_taken', [':name' => $taken->name])]];
        }
        if (PaymentGateway::query()->where('name', $name)->count() > 0) {
            return [null, ['name' => __('admin-payment.errors.name_taken')]];
        }

        $errors = $this->amountErrors($data);
        if ($errors !== []) {
            return [null, $errors];
        }

        $currencyIds = $this->normalizeCurrencyIds($data['currencies'] ?? null);
        $refusal = $this->currencyRefusal($adapter, $currencyIds);
        if ($refusal !== null) {
            return [null, ['_form' => $refusal]];
        }

        $settings = $this->extractSettings($data, $adapter);
        $errors = DriverFields::rows($adapter, $settings) ?: DriverFields::validate(
            DriverFields::rules($adapter),
            $settings,
        );
        if ($errors !== []) {
            return [null, $errors];
        }

        $gateway = new PaymentGateway();
        $gateway->adapter = $adapter;
        $gateway->setSettings($settings);
        $this->applyCommonFields($gateway, $name, $data);
        $gateway->saveOrFail();

        $this->syncCurrencies($gateway, $currencyIds);

        $this->bustCaches();

        return [$gateway, $this->codeRefusal($gateway)];
    }

    /**
     * A code gateway with a fee or without its code currency is saved switched off, with the reason.
     *
     * @return array<string, string>
     */
    private function codeRefusal(PaymentGateway $gateway): array
    {
        $refusal = $gateway->enabled ? app(CodeRedemption::class)->refusal($gateway) : null;
        if ($refusal === null) {
            return [];
        }

        $gateway->enabled = false;
        $gateway->saveOrFail();
        $this->bustCaches();

        return ['_form' => $refusal];
    }

    /**
     * @param array<string, mixed> $data
     */
    private function applyCommonFields(PaymentGateway $gateway, string $name, array $data): void
    {
        $gateway->name = $name;
        $image = trim((string) ( $data['image'] ?? '' ));
        $gateway->image = $image !== '' ? $image : null;
        $gateway->description = ( $data['description'] ?? '' ) !== '' ? (string) $data['description'] : null;
        // amountErrors() has already refused anything the columns cannot hold.
        $gateway->fee = MoneyInput::percent($data['fee'] ?? null) ?? 0.0;
        $gateway->bonus = MoneyInput::percent($data['bonus'] ?? null) ?? 0.0;
        $gateway->minimumAmount = MoneyInput::amount($data['minimum_amount'] ?? null) ?: null;
        // Payment methods the owner turned on, in the order picked; only what the driver declares is kept.
        if (array_key_exists('methods', $data) || array_key_exists('methods__present', $data)) {
            $ids = PaymentMethods::pick(
                PaymentMethods::declared($gateway->adapter),
                is_array($data['methods'] ?? null) ? array_values($data['methods']) : [],
            );
            $gateway->methods = $ids !== []
                ? array_map(static fn(PaymentMethod $m): string|array => self::methodEntry($m, $data), $ids)
                : null;
        }
        // The edit page switches a gateway on/off from its header, so its form carries no `enabled`.
        if (array_key_exists('enabled', $data) || !isset($gateway->id)) {
            $gateway->enabled = filter_var($data['enabled'] ?? false, FILTER_VALIDATE_BOOLEAN);
        }
    }

    /**
     * A method turned on: its id, or with its own fee / bonus when the owner set one.
     *
     * @param array<string, mixed> $data
     * @return string|array{id: string, fee?: float, bonus?: float}
     */
    private static function methodEntry(PaymentMethod $method, array $data): string|array
    {
        $rates = array_filter(
            [
                'fee' => MoneyInput::percent($data['method_fee__' . $method->id] ?? null),
                'bonus' => MoneyInput::percent($data['method_bonus__' . $method->id] ?? null),
            ],
            static fn(?float $rate): bool => $rate !== null,
        );

        return $rates === [] ? $method->id : ['id' => $method->id] + $rates;
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, string>
     */
    private function amountErrors(array $data): array
    {
        $errors = [];

        $fields = array_filter(
            array_keys($data),
            static fn(int|string $key): bool => (
                in_array($key, ['fee', 'bonus'], true)
                || preg_match('/^method_(fee|bonus)__/', (string) $key) === 1
            ),
        );
        foreach ($fields as $field) {
            $value = $data[$field] ?? null;
            if (!MoneyInput::blank($value) && MoneyInput::percent($value) === null) {
                $errors[$field] = __('admin-payment.errors.percent_range');
            }
        }

        $minimum = $data['minimum_amount'] ?? null;
        if (!MoneyInput::blank($minimum) && MoneyInput::amount($minimum) === null) {
            $errors['minimum_amount'] = __('admin-payment.errors.amount_range');
        }

        return $errors;
    }

    /**
     * Syncs the currency set; the M2M lives on the Currency side.
     *
     * @param list<int> $currencyIds
     */
    private function syncCurrencies(PaymentGateway $gateway, array $currencyIds): void
    {
        $selected = array_fill_keys($currencyIds, true);

        foreach (Currency::findAll() as $currency) {
            $has = $currency->hasPayment($gateway);
            $want = isset($selected[$currency->id]);

            if ($want && !$has) {
                $currency->addPayment($gateway);
                $currency->save();
            } elseif (!$want && $has) {
                $currency->removePayment($gateway);
                $currency->save();
            }
        }
    }

    /**
     * Why one of the selected currencies cannot be offered through this gateway.
     *
     * @param list<int> $currencyIds
     */
    private function currencyRefusal(string $adapter, array $currencyIds): ?string
    {
        $codes = [];
        foreach ($currencyIds as $id) {
            $currency = Currency::findByPK($id);
            if ($currency instanceof Currency) {
                $codes[] = (string) $currency->code;
            }
        }

        return GatewayCurrencies::firstRefusal($adapter, $codes);
    }

    /**
     * @param array<string, mixed> $data
     * @return array<string, mixed>
     */
    private function extractSettings(array $data, string $adapter): array
    {
        $settings = [];
        foreach ($data as $key => $value) {
            if (str_starts_with((string) $key, 'settings__')) {
                $settingKey = substr((string) $key, 10);
                $settings[$settingKey] = $value;
            }
        }

        if (DriverFields::definition($adapter) !== null) {
            // A gateway driver's settings are exactly what it declares; an empty
            // optional one is stored as "not set".
            $settings = array_intersect_key($settings, DriverFields::rules($adapter));
            $settings = array_map(static fn(mixed $value): mixed => $value === '' ? null : $value, $settings);
        }

        foreach (DriverFields::rules($adapter) as $key => $rules) {
            if (DriverFields::isBoolean($key, $rules)) {
                // An unchecked switch posts nothing; the driver still expects false.
                $settings[$key] = filter_var($settings[$key] ?? false, FILTER_VALIDATE_BOOLEAN);
            }
        }

        if (array_key_exists('testMode', $settings)) {
            $settings['testMode'] = filter_var($settings['testMode'], FILTER_VALIDATE_BOOLEAN);
        }

        return $settings;
    }

    /**
     * @return list<int>
     */
    private function normalizeCurrencyIds(mixed $value): array
    {
        $items = is_array($value) ? $value : ( $value === null || $value === '' ? [] : [$value] );
        $ids = [];

        foreach ($items as $item) {
            if (is_int($item) && $item > 0) {
                $ids[$item] = $item;
            } elseif (is_string($item) && ctype_digit($item) && (int) $item > 0) {
                $ids[(int) $item] = (int) $item;
            }
        }

        return array_values($ids);
    }

    private function bustCaches(): void
    {
        cache()->delete('flute.payment_gateways');
        cache()->delete('flute.currencies');
    }
}
