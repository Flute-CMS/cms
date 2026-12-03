<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Exception;
use Flute\Core\Integrations\ExternalApi;
use Flute\Core\Integrations\ExternalResult;
use Flute\Core\Integrations\Steam\SteamApi;
use GuzzleHttp\Promise\FulfilledPromise;
use GuzzleHttp\Promise\PromiseInterface;
use GuzzleHttp\Promise\Utils;
use RuntimeException;
use Throwable;
use xPaw\Steam\SteamID;

class SteamService extends SteamApi
{
    protected string $apiKey;

    protected static array $deferreds = [];

    protected static bool $isBatchScheduled = false;

    /**
     * IDs, accumulated during the script execution for the «deferred» request.
     * These IDs are requested in one batch in the shutdown function.
     */
    protected static array $collectedSteamIds = [];

    protected static array $requestCache = [];

    protected static array $invalidSteamIds = [];

    protected static int $maxDeferredRequests = 100;

    protected static int $maxRequestCache = 500;

    protected static int $maxInvalidSteamIds = 500;

    /**
     * @param array{ttl?: array<string, int>, negative_ttl?: array<string, int>, stale_ttl?: int} $config
     */
    public function __construct(string $apiKey, ExternalApi $api, array $config = [])
    {
        parent::__construct($api, $config);

        $this->apiKey = $apiKey;

        register_shutdown_function([$this, 'executeBatchRequest']);
    }

    public static function clearStaticCaches(): void
    {
        self::$deferreds = [];
        self::$collectedSteamIds = [];
        self::$requestCache = [];
        self::$invalidSteamIds = [];
        self::$isBatchScheduled = false;
    }

    public function steamid(string $steamId): SteamID
    {
        return new SteamID($steamId);
    }

    public function resolveSteamId(string $value): ?string
    {
        $value = trim($value);
        if ($value === '') {
            return null;
        }

        try {
            return ( new SteamID($value) )->ConvertToUInt64();
        } catch (Throwable $e) {
            $this->debug('Direct Steam ID parse failed: ' . $e->getMessage());
        }

        try {
            return SteamID::SetFromURL($value, fn(string $url, int $type): ?string => $this->resolveVanityUrl(
                $url,
                $type,
            ))->ConvertToUInt64();
        } catch (Throwable $e) {
            $this->debug('Steam ID resolve failed: ' . $e->getMessage());

            return null;
        }
    }

    public function getUserInfo(string $steamId): PromiseInterface|\React\Promise\PromiseInterface
    {
        $steamID = new SteamID($steamId);
        $steam64 = $steamID->ConvertToUInt64();
        $cached = $this->api->cached(
            'steam',
            'ISteamUser/GetPlayerSummaries/v0002/',
            ['steamids' => $steam64],
            $this->ttl('summary'),
        );

        if ($cached !== null && $cached->status === ExternalResult::FRESH) {
            return new FulfilledPromise(self::info((array) $cached->data));
        }

        if (isset(self::$deferreds[$steam64])) {
            return self::$deferreds[$steam64]->promise();
        }

        $deferred = new \React\Promise\Deferred();

        if (count(self::$deferreds) >= self::$maxDeferredRequests) {
            $oldestKeys = array_slice(array_keys(self::$deferreds), 0, 20);
            foreach ($oldestKeys as $key) {
                if (isset(self::$deferreds[$key])) {
                    self::$deferreds[$key]->reject(new Exception('Request queue full, clearing old requests'));
                    unset(self::$deferreds[$key]);
                }
            }
        }

        self::$deferreds[$steam64] = $deferred;
        self::$collectedSteamIds[] = $steam64;

        if (!self::$isBatchScheduled) {
            self::$isBatchScheduled = true;
            Utils::queue()->add([$this, 'executeBatchRequest']);
        }

        return $deferred->promise();
    }

    public function executeBatchRequest(): void
    {
        // A long-lived worker must be able to schedule the next batch.
        self::$isBatchScheduled = false;

        if (empty(self::$collectedSteamIds)) {
            return;
        }

        $steamIds = array_values(array_map('strval', self::$collectedSteamIds));
        self::$collectedSteamIds = [];

        try {
            $results = $this->rows('summary', $steamIds);
        } catch (Throwable $e) {
            logs()->error('Steam API Batch Request Failed: ' . $e::class);
            $results = [];
        }

        foreach (self::$deferreds as $id64 => $deferred) {
            $result = $results[$id64] ?? null;
            unset(self::$deferreds[$id64]);

            if ($result === null || $result->status === ExternalResult::UNAVAILABLE) {
                $deferred->reject(new RuntimeException('Steam API is unavailable.'));

                continue;
            }

            $deferred->resolve($result->ok() ? self::info((array) $result->data) : []);
        }
    }

    public function getUsersInfo(array $steamIds): array
    {
        if (empty($steamIds) || empty($this->apiKey)) {
            return [];
        }

        $steamIds = array_filter(array_unique($steamIds));

        $result = [];
        $uncachedIds = [];

        foreach ($steamIds as $steamId) {
            if (isset(self::$invalidSteamIds[$steamId])) {
                continue;
            }

            if (isset(self::$requestCache[$steamId])) {
                $result[$steamId] = self::$requestCache[$steamId];

                continue;
            }

            try {
                $uncachedIds[$this->normalizeSteamId((string) $steamId)] = $steamId;
            } catch (Throwable $e) {
                $this->rememberInvalidSteamId((string) $steamId);
            }
        }

        $rows = $uncachedIds === []
            ? []
            : $this->rows('summary', array_values(array_map('strval', array_keys($uncachedIds))));

        foreach ($uncachedIds as $normalizedId => $originalId) {
            $row = $rows[$normalizedId] ?? null;

            if ($row === null || !$row->ok()) {
                $result[$originalId] = [];

                continue;
            }

            if (count(self::$requestCache) >= self::$maxRequestCache) {
                self::$requestCache = array_slice(self::$requestCache, 50, null, true);
            }

            $result[$originalId] = self::$requestCache[$originalId] = self::info((array) $row->data);
        }

        return $result;
    }

    private function debug(string $message): void
    {
        try {
            logs()->debug($message);
        } catch (Throwable) { // @mago-expect lint:no-empty-catch-clause
            // A missing logger must not fail a lookup.
        }
    }

    /**
     * @param array<array-key, mixed> $player a row of GetPlayerSummaries
     *
     * @return array{steamid: string, name: string, avatar: string, profile: string}
     */
    private static function info(array $player): array
    {
        return [
            'steamid' => (string) ( $player['steamid'] ?? '' ),
            'name' => (string) ( $player['personaname'] ?? '' ),
            'avatar' => (string) ( $player['avatarfull'] ?? $player['avatar'] ?? '' ),
            'profile' => (string) ( $player['profileurl'] ?? '' ),
        ];
    }

    private function rememberInvalidSteamId(string $steamId): void
    {
        if (count(self::$invalidSteamIds) >= self::$maxInvalidSteamIds) {
            self::$invalidSteamIds = array_slice(self::$invalidSteamIds, -400, null, true);
        }

        self::$invalidSteamIds[$steamId] = true;
    }

    public function getUserInfoImmediately(string $steamId): ?array
    {
        $result = $this->getUsersInfo([$steamId]);

        return $result[$steamId] ?? null;
    }

    public function getUserName(string $steamId): PromiseInterface|\React\Promise\PromiseInterface
    {
        return $this->getUserInfo($steamId)->then(static fn($userInfo) => $userInfo['name'] ?? null);
    }

    public function getUserAvatar(string $steamId): PromiseInterface|\React\Promise\PromiseInterface
    {
        return $this->getUserInfo($steamId)->then(static fn($userInfo) => $userInfo['avatar'] ?? null);
    }

    public function refreshUserInfo(string $steamId): void
    {
        $normalizedId = $this->normalizeSteamId($steamId);
        unset(self::$requestCache[$steamId], self::$requestCache[$normalizedId]);

        $this->refresh('summary', $normalizedId);
    }

    /**
     * Immediately execute batch request and wait for its completion.
     */
    public function flushBatch(): void
    {
        if (self::$isBatchScheduled) {
            $this->executeBatchRequest();
            Utils::queue()->run();
        }
    }

    protected function normalizeSteamId(string $steamId): string
    {
        $steamID = new SteamID($steamId);

        return $steamID->ConvertToUInt64();
    }

    protected function resolveVanityUrl(string $url, int $type): ?string
    {
        if (empty($this->apiKey)) {
            return null;
        }

        $steamId =
            $this->api->get(
                'steam',
                'ISteamUser/ResolveVanityURL/v1/',
                ['vanityurl' => strtolower($url), 'url_type' => $type],
                $this->ttl('vanity'),
                [],
                $this->negativeTtl('vanity'),
            )->data['response']['steamid'] ?? null;

        return is_string($steamId) && $steamId !== '' ? $steamId : null;
    }
}
