<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations\Market;

use Closure;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;

/** A page reads the copy the scheduled refresh keeps, never a market; a module declares what it needs with `demand()` from `boot()`. */
final class MarketPrices
{
    public const SOURCES = ['skinport', 'steam'];

    /** Currencies both sources quote, with Steam's numeric currency code. */
    public const CURRENCIES = [
        'USD' => 1,
        'GBP' => 2,
        'EUR' => 3,
        'CHF' => 4,
        'RUB' => 5,
        'PLN' => 6,
        'BRL' => 7,
        'NOK' => 9,
        'TRY' => 17,
        'CAD' => 20,
        'AUD' => 21,
        'CNY' => 23,
    ];

    /** symbol, written before the number */
    private const SYMBOLS = [
        'USD' => ['$', true],
        'GBP' => ['£', true],
        'EUR' => ['€', false],
        'CHF' => ['CHF', false],
        'RUB' => ['₽', false],
        'PLN' => ['zł', false],
        'BRL' => ['R$', true],
        'NOK' => ['kr', false],
        'TRY' => ['₺', false],
        'CAD' => ['C$', true],
        'AUD' => ['A$', true],
        'CNY' => ['¥', true],
    ];

    /** @var array<int, list<Closure(): list<string>>> */
    private array $demand = [];

    /** @param callable(): list<string> $names market names a per-name source should keep fresh; bulk sources take the whole game */
    public function demand(int $appId, callable $names): void
    {
        $this->demand[$appId][] = Closure::fromCallable($names);
    }

    /** @return list<int> */
    public function apps(): array
    {
        return array_keys($this->demand);
    }

    /** @return list<string> the names every module asked for, deduplicated */
    public function wanted(int $appId): array
    {
        $out = [];
        foreach ($this->demand[$appId] ?? [] as $names) {
            foreach ($names() as $name) {
                $out[$name] = true;
            }
        }

        return array_keys($out);
    }

    public function enabled(): bool
    {
        return (bool) config('market.enabled', true);
    }

    public function source(): string
    {
        $source = (string) config('market.source', 'skinport');

        return in_array($source, self::SOURCES, true) ? $source : 'skinport';
    }

    public function currency(): string
    {
        $currency = strtoupper((string) config('market.currency', 'USD'));

        return isset(self::CURRENCIES[$currency]) ? $currency : 'USD';
    }

    /**
     * Unknown and unsold names are absent.
     *
     * @param list<string> $names
     * @return array<string, int> name => minor units
     */
    public function prices(int $appId, array $names): array
    {
        $names = array_values(array_unique(array_filter($names)));
        if ($names === [] || !$this->enabled()) {
            return [];
        }
        $out = [];
        foreach (array_chunk($names, 500) as $chunk) {
            foreach ($this
                ->query($appId)
                ->where('name', 'IN', new Parameter($chunk))
                ->where('price', '!=', null)
                ->columns([
                    'name',
                    'price',
                ])
                ->fetchAll() as $row) {
                $out[(string) $row['name']] = (int) $row['price'];
            }
        }

        return $out;
    }

    /** @return array<string, int> every priced name of a game: for a module that derives its own figures in bulk */
    public function all(int $appId): array
    {
        if (!$this->enabled()) {
            return [];
        }
        $out = [];
        foreach ($this->query($appId)->where('price', '!=', null)->columns(['name', 'price'])->fetchAll() as $row) {
            $out[(string) $row['name']] = (int) $row['price'];
        }

        return $out;
    }

    public function updatedAt(int $appId): ?DateTimeImmutable
    {
        if (!$this->enabled()) {
            return null;
        }
        $at = $this->query($appId)->max('updated_at');

        // Stored in the driver's zone (UTC by default), not the site's.
        return is_string($at) && $at !== '' ? new DateTimeImmutable($at, db()->getDriver()->getTimezone()) : null;
    }

    public function format(int $minor): string
    {
        [$symbol, $before] = self::SYMBOLS[$this->currency()];
        $ru = str_starts_with((string) app()->getLang(), 'ru');
        $number = number_format($minor / 100, $minor >= 10000 ? 0 : 2, $ru ? ',' : '.', $ru ? ' ' : ',');

        return $before ? $symbol . $number : $number . ' ' . $symbol;
    }

    private function query(int $appId): \Cycle\Database\Query\SelectQuery
    {
        return db()
            ->select()
            ->from('market_prices')
            ->where('app_id', $appId)
            ->where('source', $this->source())
            ->where('currency', $this->currency());
    }
}
