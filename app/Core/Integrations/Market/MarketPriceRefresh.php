<?php

declare(strict_types = 1);

namespace Flute\Core\Integrations\Market;

use DateTimeImmutable;
use Flute\Core\Integrations\ExternalApi;
use Flute\Core\Integrations\ExternalApiRegistry;
use Flute\Core\Integrations\ExternalResult;
use Flute\Core\Integrations\Market\Events\MarketPricesUpdated;
use Flute\Core\Resilience\OutboundHttp;
use Flute\Core\Support\JsonListStream;
use GuzzleHttp\Exception\GuzzleException;
use RuntimeException;
use Throwable;
use UnexpectedValueException;

/**
 * Skinport answers a game's whole market in one file (no key, 8 requests per 5 minutes, Brotli only): it is
 * downloaded to disk and read in pieces. Steam answers one name per request under a hard limit: each run asks
 * for a few demanded names, never priced or stalest first.
 */
final class MarketPriceRefresh
{
    public const STEAM = 'steam_market';
    public const SKINPORT = 'skinport';

    private const STATE = 'market.prices.state.';

    /** @param array<string, mixed> $http extra Guzzle options for the bulk download (a mock handler in tests) */
    public function __construct(
        private readonly MarketPrices $prices,
        private readonly ExternalApi $api,
        private readonly array $http = [],
    ) {
    }

    public static function register(ExternalApiRegistry $registry): void
    {
        $registry->register(self::STEAM, 'https://steamcommunity.com', null, [
            'rate' => ['limit' => 20, 'per' => 60],
            'concurrency' => 1,
            'negative_ttl' => 86400,
            'stale_ttl' => 0,
            'max_bytes' => 16384,
            // A name the market does not list answers 200 with only `success`.
            'empty' => static fn(array $d): bool => (
                empty($d['success'])
                || !isset($d['lowest_price']) && !isset($d['median_price'])
            ),
        ]);
    }

    public function scheduled(): void
    {
        if (!$this->prices->enabled()) {
            return;
        }
        $every = max(5, (int) config('market.refresh_minutes', 30)) * 60;
        foreach ($this->prices->apps() as $appId) {
            if ($this->prices->source() === 'skinport' && ( time() - self::state($appId)['at'] ) < $every) {
                continue;
            }
            $this->run($appId);
        }
    }

    /** @return int prices stored by this run */
    public function run(int $appId): int
    {
        try {
            $stored = $this->prices->source() === 'steam' ? $this->fromSteam($appId) : $this->fromSkinport($appId);
            cache()->set(self::STATE . $appId, ['at' => time(), 'stored' => $stored, 'error' => null], 86400 * 30);
        } catch (RuntimeException $e) {
            logs()->warning('market.prices.failed', ['app' => $appId, 'error' => $e->getMessage()]);
            cache()->set(self::STATE . $appId, ['at' => 0, 'stored' => 0, 'error' => $e->getMessage()], 86400);

            return 0;
        }
        if ($stored > 0) {
            events()->dispatch(new MarketPricesUpdated($appId), MarketPricesUpdated::NAME);
        }

        return $stored;
    }

    /** @return array{at: int, stored: int, error: ?string} the last run for a game */
    public static function state(int $appId): array
    {
        $state = (array) cache()->get(self::STATE . $appId, []);

        return [
            'at' => (int) ( $state['at'] ?? 0 ),
            'stored' => (int) ( $state['stored'] ?? 0 ),
            'error' => isset($state['error']) ? (string) $state['error'] : null,
        ];
    }

    /** Steam's answer is text in the asked currency: "$1,234.56", "215,--€", a decimal comma before a local currency word. */
    public static function parseSteamPrice(mixed $text): ?int
    {
        if (!is_string($text) || !preg_match('/\d/', $text)) {
            return null;
        }
        $clean = trim((string) preg_replace('/[^\d.,]/', '', str_replace(['.--', ',--'], ['.00', ',00'], $text)), '.,');
        if (preg_match('/^(.*\d)[.,](\d{1,2})$/', $clean, $m)) {
            return ( (int) preg_replace('/\D/', '', $m[1]) * 100 ) + (int) str_pad($m[2], 2, '0');
        }

        return (int) preg_replace('/\D/', '', $clean) * 100;
    }

    /** @throws RuntimeException */
    private function fromSkinport(int $appId): int
    {
        $path = tempnam(sys_get_temp_dir(), 'flute-market-');
        if ($path === false) {
            throw new RuntimeException('no temporary file');
        }
        try {
            try {
                $response = OutboundHttp::client(self::SKINPORT, $this->http + ['http_errors' => false])->request(
                    'GET',
                    'https://api.skinport.com/v1/items',
                    [
                        'query' => ['app_id' => $appId, 'currency' => $this->prices->currency(), 'tradable' => 0],
                        'headers' => ['Accept-Encoding' => 'br'],
                        'sink' => $path,
                        // Several megabytes: a request option, so the short outbound default does not cut it.
                        'timeout' => 120,
                    ],
                );
            } catch (GuzzleException $e) {
                throw new RuntimeException('skinport unreachable: ' . $e::class);
            }
            if ($response->getStatusCode() !== 200) {
                throw new RuntimeException('skinport answered ' . $response->getStatusCode());
            }
            clearstatcache(true, $path);
            if ((int) filesize($path) === 0) {
                file_put_contents($path, (string) $response->getBody());
            }

            return $this->replace($appId, $path);
        } finally {
            @unlink($path);
        }
    }

    /** @throws RuntimeException */
    private function replace(int $appId, string $path): int
    {
        $currency = $this->prices->currency();
        $now = new DateTimeImmutable();
        // A name can repeat (Doppler phases are listed apart under one name): the cheapest counts.
        // The unique key ignores case ("Volt" and "volt" are one row), so the rows are keyed the same way.
        $rows = [];
        try {
            foreach (JsonListStream::chunks($path) as $chunk) {
                foreach ($chunk as $row) {
                    $name = mb_substr((string) ( $row['market_hash_name'] ?? '' ), 0, 190);
                    if ($name === '') {
                        continue;
                    }
                    $amount = $row['min_price'] ?? $row['suggested_price'] ?? null;
                    $price = is_numeric($amount) ? (int) round((float) $amount * 100) : null;
                    $key = mb_strtolower($name);
                    $known = $rows[$key] ?? null;
                    if ($known === null || $price !== null && ( $known[0] === null || $price < $known[0] )) {
                        $rows[$key] = [$price, (int) ( $row['quantity'] ?? 0 ), $name];
                    }
                }
            }
        } catch (UnexpectedValueException $e) {
            throw new RuntimeException('skinport answer broken: ' . $e->getMessage());
        }
        try {
            db()->transaction(static function () use ($appId, $rows, $currency, $now): void {
                db()
                    ->delete('market_prices')
                    ->where('app_id', $appId)
                    ->where('source', 'skinport')
                    ->where('currency', $currency)
                    ->run();
                foreach (array_chunk($rows, 500, true) as $chunk) {
                    $insert = db()
                        ->insert('market_prices')
                        ->columns(['app_id', 'source', 'currency', 'name', 'price', 'volume', 'updated_at']);
                    foreach ($chunk as [$price, $volume, $name]) {
                        $insert->values([$appId, 'skinport', $currency, (string) $name, $price, $volume, $now]);
                    }
                    $insert->run();
                }
            });
        } catch (Throwable $e) {
            throw new RuntimeException('skinport prices not stored: ' . $e->getMessage(), 0, $e);
        }

        return count($rows);
    }

    private function fromSteam(int $appId): int
    {
        $currency = $this->prices->currency();
        $have = [];
        // Stored in the driver's zone (UTC by default), not the site's.
        $zone = db()->getDriver()->getTimezone();
        foreach (db()
            ->select(['name', 'updated_at'])
            ->from('market_prices')
            ->where('app_id', $appId)
            ->where('source', 'steam')
            ->where('currency', $currency)
            ->fetchAll() as $row) {
            $have[(string) $row['name']] = ( new DateTimeImmutable(
                (string) $row['updated_at'],
                $zone,
            ) )->getTimestamp();
        }
        $stale = time() - ( max(5, (int) config('market.refresh_minutes', 30)) * 60 );
        $wanted = array_values(array_filter(
            $this->prices->wanted($appId),
            static fn(string $n): bool => ( $have[mb_substr($n, 0, 190)] ?? 0 ) < $stale,
        ));
        usort(
            $wanted,
            static fn(string $a, string $b): int => (
                ( $have[mb_substr($a, 0, 190)] ?? 0 ) <=> ( $have[mb_substr($b, 0, 190)] ?? 0 )
            ),
        );
        $stored = 0;
        foreach (array_slice($wanted, 0, max(1, min(50, (int) config('market.steam_per_run', 10)))) as $name) {
            $result = $this->api->get(
                self::STEAM,
                'market/priceoverview/',
                [
                    'appid' => $appId,
                    'currency' => MarketPrices::CURRENCIES[$currency],
                    'market_hash_name' => $name,
                ],
                ttl: 300,
            );
            if ($result->status === ExternalResult::UNAVAILABLE) {
                break;
            }
            // An unlisted name is kept without a price, so it waits its turn instead of being asked every run.
            $data = (array) $result->data;
            $this->store(
                $appId,
                $currency,
                $name,
                self::parseSteamPrice($data['lowest_price'] ?? $data['median_price'] ?? null),
                (int) preg_replace('/\D/', '', (string) ( $data['volume'] ?? '0' )),
            );
            $stored++;
        }

        return $stored;
    }

    private function store(int $appId, string $currency, string $name, ?int $price, int $volume): void
    {
        $name = mb_substr($name, 0, 190);
        $values = ['price' => $price, 'volume' => $volume, 'updated_at' => new DateTimeImmutable()];
        $updated = db()
            ->update('market_prices', $values)
            ->where('app_id', $appId)
            ->where('source', 'steam')
            ->where('currency', $currency)
            ->where('name', $name)
            ->run();
        if ($updated === 0) {
            db()
                ->insert('market_prices')
                ->values([
                    'app_id' => $appId,
                    'source' => 'steam',
                    'currency' => $currency,
                    'name' => $name,
                ] + $values)
                ->run();
        }
    }
}
