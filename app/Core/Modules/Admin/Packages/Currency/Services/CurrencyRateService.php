<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Currency\Services;

use Flute\Core\Database\Entities\Currency;
use Flute\Core\Resilience\OutboundHttp;
use Throwable;

class CurrencyRateService
{
    protected const API_URL = 'https://open.er-api.com/v6/latest/';

    /** @return int|null auto rates counted again; null when the quotes could not be fetched */
    public function updateAutoRates(): ?int
    {
        $autoCurrencies = Currency::query()->where('auto_rate', true)->fetchAll();

        if (empty($autoCurrencies)) {
            return 0;
        }

        $baseCurrency = self::anchor();

        $baseCode = $baseCurrency ? $baseCurrency->code : 'USD';
        $baseRate = $baseCurrency ? (float) $baseCurrency->exchange_rate : 1.0;

        $rates = $this->fetchRates($baseCode);
        if ($rates === null) {
            logs('cron')->error('Currency rate fetch failed for base: ' . $baseCode);

            return null;
        }

        $updated = 0;
        foreach ($autoCurrencies as $currency) {
            $code = strtoupper($currency->code);
            if (!isset($rates[$code])) {
                continue;
            }

            $rate = self::balancePerUnit($baseRate, (float) $rates[$code], (float) $currency->rate_markup);
            if ($rate <= 0) {
                continue;
            }

            $currency->exchange_rate = $rate;
            $currency->save();
            $updated++;
        }

        if ($updated > 0) {
            cache()->delete('flute.currencies');
        }

        return $updated;
    }

    /** The market rate of one currency from today's quotes, before it is saved; null when the API gives none. */
    public function rateFor(string $code, float $markup, ?int $except = null): ?float
    {
        // A currency turning to the market rate is not its own anchor.
        $query = Currency::query()->where('auto_rate', false)->orderBy('exchange_rate', 'ASC');
        $anchor = ( $except !== null ? $query->where('id', '!=', $except) : $query )->fetchOne();
        $rates = $this->fetchRates($anchor->code ?? 'USD');
        $quote = $rates[strtoupper($code)] ?? null;
        $rate = is_numeric($quote)
            ? self::balancePerUnit($anchor !== null ? (float) $anchor->exchange_rate : 1.0, (float) $quote, $markup)
            : 0.0;

        return $rate > 0 ? $rate : null;
    }

    /**
     * After a change that may move the anchor (taken by {@see anchorState()} before it): auto rates are counted again
     * at once. `anchor` is the new anchor's code when it is another currency and auto currencies follow it; `stale`
     * means the quotes could not be fetched and auto rates still follow the old anchor.
     *
     * @param array{0: ?int, 1: float} $before
     * @return array{anchor: ?string, stale: bool}
     */
    public function followAnchor(array $before): array
    {
        $after = self::anchorState();
        $auto = Currency::query()->where('auto_rate', true)->count();
        if ($after === $before || $auto === 0) {
            return ['anchor' => null, 'stale' => false];
        }

        return [
            'stale' => $this->updateAutoRates() === null,
            'anchor' => $after[0] !== $before[0] ? self::anchor()->code ?? 'USD' : null,
        ];
    }

    /** @return array{0: ?int, 1: float} the anchor's id and rate */
    public static function anchorState(): array
    {
        $anchor = self::anchor();

        return [$anchor?->id, (float) ( $anchor->exchange_rate ?? 1.0 )];
    }

    /** The manual-rate currency auto rates are computed from (the cheapest one). */
    public static function anchor(): ?Currency
    {
        return Currency::query()->where('auto_rate', false)->orderBy('exchange_rate', 'ASC')->fetchOne();
    }

    /**
     * `exchange_rate` is balance units credited per 1 unit of a currency
     * (1 USD × 100 = 100 on the balance). The API quotes `$quote` units of the
     * currency per 1 unit of the base, so one unit is worth `$baseRate / $quote`.
     * A markup makes the currency dearer: the player gets `markup`% less balance.
     */
    public static function balancePerUnit(float $baseRate, float $quote, float $markup = 0): float
    {
        if ($baseRate <= 0 || $quote <= 0) {
            return 0.0;
        }

        return round(( $baseRate / $quote ) / ( 1 + ( max(0.0, $markup) / 100 ) ), 8);
    }

    public function fetchRates(string $baseCurrency): ?array
    {
        $url = self::API_URL . urlencode($baseCurrency);

        try {
            $response = OutboundHttp::client('currency', ['timeout' => 10])->get($url, [
                'headers' => ['Accept' => 'application/json'],
            ]);
        } catch (Throwable) {
            return null;
        }

        $data = json_decode((string) $response->getBody(), true);
        if (!is_array($data) || ( $data['result'] ?? '' ) !== 'success' || !is_array($data['rates'] ?? null)) {
            return null;
        }

        return $data['rates'];
    }
}
