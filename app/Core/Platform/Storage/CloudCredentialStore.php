<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Storage;

use DateTimeImmutable;
use Flute\Core\Database\Entities\CloudCredential;
use Flute\Core\Resilience\Locks;
use Flute\Core\Support\ElapsedTime;
use RuntimeException;

final class CloudCredentialStore
{
    public function isConfigured(): bool
    {
        return $this->active() !== null;
    }

    public function keyId(): ?string
    {
        return $this->active()?->keyId;
    }

    public function fullKey(): ?string
    {
        $row = $this->active();

        if ($row === null) {
            return null;
        }

        $value = $row->fullKeyPlain();

        return $value === '' ? null : $value;
    }

    public function hmacSecret(): ?string
    {
        $row = $this->active();

        if ($row === null) {
            return null;
        }

        $value = $row->hmacSecretPlain();

        return $value === '' ? null : $value;
    }

    /** @return array<string,string> */
    public function validationSecrets(): array
    {
        $now = new DateTimeImmutable();
        $secrets = [];

        $active = $this->active();
        if ($active !== null) {
            $secrets[$active->keyId] = $active->hmacSecretPlain();
        }

        try {
            $retiring = CloudCredential::findAll(['retiring' => true]);
        } catch (\Throwable) {
            $retiring = [];
        }

        foreach ($retiring as $row) {
            if ($row->retiringUntil !== null && $row->retiringUntil > $now) {
                $secrets[$row->keyId] = $row->hmacSecretPlain();
            }
        }

        return $secrets;
    }

    public function save(string $keyId, string $fullKey, string $hmacSecret): void
    {
        // Two connects at once must not leave two active rows.
        $lock = Locks::acquire('platform.cloud_credentials', 30);
        if ($lock === null) {
            throw new RuntimeException('Another cloud connection is being saved.');
        }

        try {
            $this->replace($keyId, $fullKey, $hmacSecret);
        } finally {
            $lock->release();
        }
    }

    private function replace(string $keyId, string $fullKey, string $hmacSecret): void
    {
        $now = new DateTimeImmutable();

        $current = CloudCredential::findAll(['active' => true]);
        foreach ($current as $row) {
            $row->active = false;
            $row->retiring = true;
            $row->retiringUntil = ElapsedTime::shift($now, 86400);
            $row->save();
        }

        $this->prune();

        $credential = new CloudCredential();
        $credential->keyId = $keyId;
        $credential->fullKey = encrypt()->encryptString($fullKey);
        $credential->hmacSecret = encrypt()->encryptString($hmacSecret);
        $credential->retiring = false;
        $credential->retiringUntil = null;
        $credential->active = true;
        $credential->save();
    }

    public function clear(): void
    {
        foreach (CloudCredential::findAll() as $row) {
            $row->delete();
        }
    }

    private function active(): ?CloudCredential
    {
        try {
            return CloudCredential::query()->where('active', true)->orderBy('id', 'DESC')->fetchOne();
        } catch (\Throwable $e) {
            logs('platform')->warning('Cloud credential storage unavailable: ' . $e->getMessage());

            return null;
        }
    }

    private function prune(): void
    {
        $now = new DateTimeImmutable();

        $retiring = CloudCredential::findAll(['retiring' => true]);
        foreach ($retiring as $row) {
            if ($row->retiringUntil === null || $row->retiringUntil < $now) {
                $row->delete();
            }
        }
    }
}
