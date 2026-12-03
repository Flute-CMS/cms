<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Queries;

use Flute\Admin\Packages\Currency\Forms\CurrencyForm;
use Flute\Admin\Packages\Currency\Services\CurrencyRateService;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\Currency;

/**
 * Free-text search over the ISO code, rate-mode filter, sort whitelist and pagination; rows include linked gateway names.
 */
final class CurrencyListQuery
{
    /** Sort allow-list: public column key => Cycle entity field. */
    private const SORT = [
        'code' => 'code',
        'minimum_value' => 'minimum_value',
        'exchange_rate' => 'exchange_rate',
        'id' => 'id',
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $total = $this->build($state)->count();

        $field = self::SORT[$state->sort() ?? ''] ?? 'id';
        $dir = strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

        $currencies = $this
            ->build($state)
            ->orderBy($field, $dir)
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        // The anchor only matters while some currency follows the market.
        $anchor = Currency::query()->where('auto_rate', true)->count() > 0 ? CurrencyRateService::anchor()?->id : null;

        $rows = [];
        foreach ($currencies as $currency) {
            $rows[] = $this->toRow($currency) + ['anchor' => $currency->id === $anchor];
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** @return \Cycle\ORM\Select<Currency> */
    private function build(TableState $state): \Cycle\ORM\Select
    {
        $select = rep(Currency::class)->select()->load('paymentGateways');

        $q = trim($state->search());
        if ($q !== '') {
            $select->where('code', 'like', '%' . addcslashes($q, '%_\\') . '%');
        }

        $mode = (string) ( $state->filters()['rate_mode'] ?? '' );
        if ($mode === 'auto') {
            $select->where('auto_rate', true);
        } elseif ($mode === 'manual') {
            $select->where('auto_rate', false);
        }

        return $select;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(Currency $currency): array
    {
        $gateways = [];
        foreach ($currency->paymentGateways as $gateway) {
            $gateways[] = $gateway->name;
        }

        return [
            'id' => $currency->id,
            'code' => $currency->code,
            'minimum_value' => CurrencyForm::number((float) $currency->minimum_value) . ' ' . $currency->code,
            'exchange_rate' => $currency->exchange_rate,
            'auto_rate' => $currency->auto_rate,
            'rate_markup' => $currency->rate_markup,
            'gateways' => $gateways,
        ];
    }
}
