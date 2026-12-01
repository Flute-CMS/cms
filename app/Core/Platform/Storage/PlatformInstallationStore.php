<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Storage;

use Cycle\ActiveRecord\Facade;
use Cycle\ORM\ORMInterface;
use DateTimeImmutable;
use Flute\Core\Database\Entities\PlatformInstallation;
use Flute\Core\Support\RequestMemo;

final class PlatformInstallationStore
{
    /** What every request asks (activated? which entitlements?) without reading the row; dropped on each write here. */
    private const SUMMARY = 'platform.installation.summary.v2';

    private ?PlatformInstallation $cached = null;

    /** @var ?array{activated: bool, revoked: bool, entitlements: ?array<array-key, mixed>, next: ?string} */
    private ?array $summary = null;

    private bool $loaded = false;

    private bool $unreadable = false;

    private ?object $unit = null;

    private ?ORMInterface $orm = null;

    public function get(): ?PlatformInstallation
    {
        $this->forgetEarlierUnits();
        // After a schema refresh the new ORM saves nothing of an entity the old one read.
        $orm = self::orm();
        if (!$this->loaded || $orm !== $this->orm) {
            $this->orm = $orm;
            try {
                $this->cached = PlatformInstallation::query()->fetchOne();
            } catch (\Throwable $e) {
                logs('platform')->warning('Platform installation storage unavailable: ' . $e->getMessage());
                $this->cached = null;
                $this->unreadable = true;
            }
            $this->loaded = true;
        }

        return $this->cached;
    }

    public function isActivated(): bool
    {
        return $this->summary()['activated'];
    }

    /** @return array{activated: bool, revoked: bool, entitlements: ?array<array-key, mixed>, next: ?string} */
    private function summary(): array
    {
        $this->forgetEarlierUnits();
        if ($this->loaded || !function_exists('cache')) {
            return self::summarize($this->get());
        }

        try {
            return $this->summary ??= cache()->callback(
                self::SUMMARY,
                function (): array {
                    $summary = self::summarize($this->get());
                    // A row that could not be read is not "not activated": cached, it would cut the platform off for an hour.
                    if ($this->unreadable) {
                        throw new \RuntimeException('Platform installation row unreadable.');
                    }

                    return $summary;
                },
                3600,
            );
        } catch (\Throwable) {
            return self::summarize($this->get());
        }
    }

    /**
     * The store lives as long as the process: a queue worker or a resident web worker must see the link another
     * process made since its last job or request. What was read is kept for one unit of work ({@see RequestMemo}).
     */
    private function forgetEarlierUnits(): void
    {
        $unit = RequestMemo::remember(self::class, 'unit', static fn(): object => new \stdClass());
        if ($unit === $this->unit) {
            return;
        }

        $this->unit = $unit;
        $this->cached = null;
        $this->summary = null;
        $this->loaded = false;
        $this->unreadable = false;
    }

    private static function orm(): ?ORMInterface
    {
        try {
            return Facade::getOrm();
        } catch (\Throwable) {
            return null;
        }
    }

    /** @return array{activated: bool, revoked: bool, entitlements: ?array<array-key, mixed>, next: ?string} */
    private static function summarize(?PlatformInstallation $row): array
    {
        return [
            'activated' => $row !== null && $row->installationTokenPlain() !== '' && $row->status === 'active',
            'revoked' => $row?->status === 'revoked',
            'entitlements' => $row === null || $row->entitlements === [] ? null : $row->entitlements,
            'next' => $row?->nextSyncAfter?->format(DATE_ATOM),
        ];
    }

    private function changed(): void
    {
        $this->summary = null;
        if (function_exists('cache')) {
            try {
                cache()->delete(self::SUMMARY);
            } catch (\Throwable) {
                // @mago-expect lint:no-empty-catch-clause — the summary expires by itself within the hour.
            }
        }
    }

    public function installUuid(): string
    {
        $row = $this->get();

        if ($row === null) {
            $row = new PlatformInstallation();
            $row->installUuid = bin2hex(random_bytes(16));
            $row->status = 'inactive';
            $row->save();
            $this->changed();

            $this->cached = $row;
            $this->loaded = true;
        }

        return $row->installUuid;
    }

    public function installationToken(): ?string
    {
        $row = $this->get();

        if ($row === null) {
            return null;
        }

        $token = $row->installationTokenPlain();

        return $token === '' ? null : $token;
    }

    public function licenseKey(): ?string
    {
        $row = $this->get();

        if ($row === null) {
            return null;
        }

        $key = $row->licenseKeyPlain();

        return $key === '' ? null : $key;
    }

    public function installationId(): ?string
    {
        return $this->get()?->installationId;
    }

    public function canonicalDomain(): ?string
    {
        return $this->get()?->canonicalDomain;
    }

    public function status(): string
    {
        return $this->get()->status ?? 'inactive';
    }

    public function entitlements(): ?array
    {
        return $this->summary()['entitlements'];
    }

    public function serverTime(): ?DateTimeImmutable
    {
        return $this->get()?->serverTime;
    }

    public function nextSyncAfter(): ?DateTimeImmutable
    {
        $next = $this->summary()['next'];

        return $next === null ? null : new DateTimeImmutable($next);
    }

    /**
     * Stores what connect or activate answered. A different installation starts its entitlement
     * sequence over; the learned platform keys are replaced by the ones in this answer.
     */
    public function saveBinding(string $licenseKey, array $response): void
    {
        $row = $this->get() ?? new PlatformInstallation();

        if (!isset($row->installUuid) || $row->installUuid === '') {
            $row->installUuid = bin2hex(random_bytes(16));
        }

        $token = (string) ( $response['installation_token'] ?? '' );
        if ($token !== '') {
            $row->installationToken = encrypt()->encryptString($token);
        }

        $installation = is_array($response['installation'] ?? null) ? $response['installation'] : [];
        $id = isset($installation['id']) ? (string) $installation['id'] : $row->installationId;
        if ($id !== $row->installationId) {
            $row->entitlements = [];
        }

        $row->installationId = $id;
        $row->licenseId = isset($installation['license_id']) ? (string) $installation['license_id'] : $row->licenseId;
        $row->canonicalDomain = isset($installation['canonical_domain'])
            ? (string) $installation['canonical_domain']
            : $row->canonicalDomain;
        $row->status = 'active';
        $row->lastError = null;
        $row->platformKeys = self::parseKeys($response['platform_keys'] ?? null);

        if ($licenseKey !== '') {
            $row->licenseKey = encrypt()->encryptString($licenseKey);
        }

        $this->put($row);
    }

    /** @param array<string, mixed> $payload a payload {@see EntitlementVerifier} accepted */
    public function saveEntitlements(array $payload): void
    {
        $row = $this->get();
        if ($row === null) {
            return;
        }

        $row->entitlements = $payload;
        // The cabinet changes the domain; a signed envelope is the only way the site hears of it.
        if (is_string($payload['canonical_domain'] ?? null) && $payload['canonical_domain'] !== '') {
            $row->canonicalDomain = mb_substr($payload['canonical_domain'], 0, 255);
        }
        $row->platformKeys = ( $row->platformKeys ?? [] ) + self::parseKeys($payload['platform_keys'] ?? null);
        $this->put($row);
    }

    public function recordSync(mixed $serverTime, mixed $nextSyncAfter, ?string $error): void
    {
        $row = $this->get();
        if ($row === null) {
            return;
        }

        $row->lastSyncAt = new DateTimeImmutable();
        $row->serverTime = $this->parseDate($serverTime) ?? $row->lastSyncAt;
        $row->nextSyncAfter = $this->parseDate($nextSyncAfter);
        $row->lastError = $error;
        $this->put($row);
    }

    public function recordError(string $error): void
    {
        $row = $this->get();
        if ($row === null) {
            return;
        }

        $row->lastError = mb_substr($error, 0, 255);
        $this->put($row);
    }

    /** The platform revoked this installation: the token goes, the row and what was bought stay. */
    public function markRevoked(): void
    {
        $row = $this->get();
        if ($row === null) {
            return;
        }

        $row->installationToken = null;
        $row->status = 'revoked';
        $row->lastError = 'installation.revoked';
        $this->put($row);
    }

    public function isRevoked(): bool
    {
        return $this->summary()['revoked'];
    }

    public function entitlementSeq(): int
    {
        $seq = $this->get()?->entitlements['seq'] ?? 0;

        return is_int($seq) ? $seq : 0;
    }

    /** @return array<string, string> kid => base64 public key: pinned in config, then learned */
    public function trustedKeys(): array
    {
        $pinned = array_filter((array) config('platform.entitlement_keys', []), 'is_string');

        return $pinned + ( $this->get()->platformKeys ?? [] );
    }

    public function lastSyncAt(): ?DateTimeImmutable
    {
        return $this->get()?->lastSyncAt;
    }

    public function lastError(): ?string
    {
        return $this->get()?->lastError;
    }

    /** @return array<string, string> */
    private static function parseKeys(mixed $keys): array
    {
        $parsed = [];
        foreach (is_array($keys) ? $keys : [] as $key) {
            $kid = is_array($key) ? $key['kid'] ?? null : null;
            $pub = is_array($key) ? $key['ed25519_pub_b64'] ?? null : null;
            $raw = is_string($pub) ? base64_decode($pub, true) : false;
            if (is_string($kid) && $kid !== '' && strlen($kid) <= 64 && $raw !== false && strlen($raw) === 32) {
                $parsed[$kid] = (string) $pub;
            }
        }

        return $parsed;
    }

    private function put(PlatformInstallation $row): void
    {
        $row->save();
        $this->changed();

        $this->cached = $row;
        $this->loaded = true;
    }

    public function clear(): void
    {
        $row = $this->get();

        if ($row !== null) {
            $row->delete();
        }
        $this->changed();

        $this->cached = null;
        $this->loaded = false;
    }

    private function parseDate(mixed $value): ?DateTimeImmutable
    {
        if (!is_string($value) || $value === '') {
            return null;
        }

        try {
            return new DateTimeImmutable($value);
        } catch (\Throwable) {
            return null;
        }
    }
}
