<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Resources\Entity;

use Cycle\ActiveRecord\ActiveRecord;
use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use Flute\Admin\Packages\Payment\Support\MoneyInput;
use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\Resource\AbstractEntityResource;
use Flute\Core\Api\Schema\FieldSpec;
use Flute\Core\Database\Entities\Currency;

/**
 * Currencies over the REST API, gated by `admin.currency`; `preset_amounts` is set by the domain setter only.
 * A write is checked as the admin form checks it: a three-letter code of its own, numbers in range, and a market
 * rate taken from today's quotes, never from the payload.
 */
final class CurrencyResource extends AbstractEntityResource
{
    public function entity(): string
    {
        return Currency::class;
    }

    public function name(): string
    {
        return 'currencies';
    }

    public function title(): string
    {
        return 'Currencies';
    }

    public function ability(): ?string
    {
        return 'admin.currency';
    }

    public function filters(): array
    {
        return ['code', 'auto_rate'];
    }

    public function sorts(): array
    {
        return ['id', 'code', 'exchange_rate'];
    }

    public function defaultSort(): string
    {
        return 'id';
    }

    public function fields(): array
    {
        return [
            FieldSpec::int('id')->describe('Currency id'),
            FieldSpec::string('code')->writable()->rules('required|string'),
            FieldSpec::float('minimum_value')->writable()->rules('nullable|numeric'),
            FieldSpec::float('exchange_rate')->writable()->rules('nullable|numeric'),
            FieldSpec::array('preset_amounts')->describe('Read-only: curated via the domain setter'),
            FieldSpec::bool('auto_rate')->writable(),
            FieldSpec::float('rate_markup')->writable()->rules('nullable|numeric'),
            FieldSpec::string('createdAt')->describe('Read-only timestamp'),
            FieldSpec::string('updatedAt')->describe('Read-only timestamp'),
        ];
    }

    public function hydrate(ActiveRecord $entity, array $data): array
    {
        if (!$entity instanceof Currency) {
            return parent::hydrate($entity, $data);
        }
        $was = isset($entity->id) ? [strtoupper($entity->code), $entity->auto_rate, $entity->rate_markup] : null;
        $applied = parent::hydrate($entity, $data);
        $code = strtoupper(trim($entity->code ?? ''));
        $entity->code = $code;
        $errors = [];
        if (preg_match('/^[A-Z]{3}$/', $code) !== 1) {
            $errors['code'] = ['Must be a three-letter currency code.'];
        } elseif (Currency::query()->where('code', $code)->where('id', '!=', $entity->id ?? 0)->count() > 0) {
            $errors['code'] = ['This currency already exists.'];
        } elseif ($was !== null && $code !== $was[0] && $entity->invoiced()) {
            $errors['code'] = ['Invoices already use this currency, so its code cannot change.'];
        }
        $entity->minimum_value ??= 0.0;
        if (MoneyInput::amount($entity->minimum_value) === null) {
            $errors['minimum_value'] = ['Must be from 0 to 99999999.99.'];
        }
        if (MoneyInput::percent($entity->rate_markup) === null) {
            $errors['rate_markup'] = ['Must be from 0 to 999.99.'];
        }
        if (!$entity->auto_rate) {
            $entity->exchange_rate ??= 1.0;
            if (MoneyInput::rate($entity->exchange_rate) === null) {
                $errors['exchange_rate'] = ['Must be from 0.00000001 to 9999999999.'];
            }
        } elseif ($errors === [] && ( $was === null || [$code, true, $entity->rate_markup] !== $was )) {
            $rate = app(CurrencyRateService::class)->rateFor($code, $entity->rate_markup, $entity->id ?? null);
            if ($rate === null) {
                $errors['auto_rate'] = ['No market rate for this code today.'];
            } else {
                $entity->exchange_rate = $rate;
            }
        } elseif ($was !== null && in_array('exchange_rate', $applied, true)) {
            $errors['exchange_rate'] = ['A market-rate currency takes its rate from the quotes.'];
        }
        if ($errors !== []) {
            throw ApiException::validationFailed($errors);
        }

        return $applied;
    }
}
