<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Services;

use Flute\Core\ModulesManager\ModuleManager;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Connect\PlatformConnect;
use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Platform\Jobs\RefreshEncryptedModulesJob;
use Flute\Core\Platform\Security\EntitlementVerifier;
use Flute\Core\Platform\Storage\CloudCredentialStore;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Throwable;

final class PlatformSyncService
{
    public const REVOKED = 'installation.revoked';

    private PlatformInstallationStore $store;
    private PlatformClient $client;
    private ModuleManager $moduleManager;

    public function __construct()
    {
        $this->store = app(PlatformInstallationStore::class);
        $this->client = app(PlatformClient::class);
        $this->moduleManager = app(ModuleManager::class);
    }

    /** License-key fallback; ends in the same stored state as {@see connect()}. */
    public function activate(string $licenseKey, string $domain): array
    {
        $response = $this->client->activate(
            $licenseKey,
            $this->store->installUuid(),
            $domain,
            $this->cmsVersion(),
            $this->phpVersion(),
            PlatformConnect::openProof(),
        );

        return $this->bind($licenseKey, $response);
    }

    /** Exchanges the code the cabinet returned to the connect callback. */
    public function connect(
        #[\SensitiveParameter]
        string $code,
        #[\SensitiveParameter]
        string $verifier,
        string $redirectUri,
    ): array {
        $response = $this->client->connect(
            $code,
            $verifier,
            $this->store->installUuid(),
            $redirectUri,
            $this->cmsVersion(),
            $this->phpVersion(),
        );

        return $this->bind('', $response);
    }

    /**
     * @throws PlatformException the platform refused or did not answer; `installation.revoked` has
     *                           already dropped the credentials when it is thrown
     */
    public function sync(bool $force = false): ?array
    {
        $token = $this->store->isActivated() ? $this->store->installationToken() : null;
        if ($token === null) {
            return null;
        }

        if (!$force) {
            $nextSync = $this->store->nextSyncAfter();
            if ($nextSync !== null && new \DateTimeImmutable() < $nextSync) {
                return null;
            }
        }

        try {
            $response = $this->client->sync($token, [
                'cms_version' => $this->cmsVersion(),
                'php_version' => $this->phpVersion(),
                'installed_modules' => $this->installedModulesSnapshot(),
                'last_error' => $this->store->lastError(),
                'entitlements_seq' => $this->store->entitlementSeq(),
                'cloud_key_id' => app(CloudCredentialStore::class)->keyId(),
                'metadata' => ['environment' => SiteEnvironment::report()],
            ]);
        } catch (PlatformException $e) {
            $this->failed($e);

            throw $e;
        } catch (Throwable $e) {
            $this->store->recordError('platform.unreachable');

            throw $e;
        }

        $error = $this->applyEntitlements($response['entitlements'] ?? null);
        $this->storeCloudPair($response['cloud_rotation'] ?? null);
        $this->store->recordSync($response['server_time'] ?? null, $response['next_sync_after'] ?? null, $error);

        return $response;
    }

    /** A sync the admin asked for by hand: the platform being down is no reason to fail what it came with. */
    public function syncAsked(): void
    {
        try {
            $this->sync(true);
        } catch (Throwable $e) {
            logs('platform')->warning('Platform sync failed: ' . $e->getMessage());
        }
    }

    public function syncIfDue(): void
    {
        try {
            $this->sync(false);
        } catch (Throwable $e) {
            logs('platform')->warning('Platform sync failed: ' . $e->getMessage(), ['exception' => $e]);
        }

        // After the sync: a module it newly licenses has the grant fetched early.
        app(InstallationGrantService::class)->refreshIfDue();
        RefreshEncryptedModulesJob::queueIfStale();
    }

    public function deactivate(): void
    {
        try {
            $token = $this->store->installationToken();
            if ($token !== null) {
                $this->client->deactivate($token);
            }
        } catch (Throwable $e) {
            logs('platform')->warning('Platform deactivate failed: ' . $e->getMessage(), ['exception' => $e]);
        }

        $this->store->clear();
        $this->clearCloudPair();
    }

    public function installedModulesSnapshot(): array
    {
        $snapshot = [];

        // A module left off for want of a licence is still installed: the platform must keep seeing it.
        foreach ([...$this->moduleManager->getActive(), ...$this->moduleManager->getWithheld()] as $module) {
            $slug = $module->key ?? null;
            if (!is_string($slug) || $slug === '') {
                continue;
            }

            $version = $module->installedVersion ?? null;
            if (!is_string($version) || $version === '') {
                $version = is_string($module->version ?? null) ? $module->version : '';
            }

            // The platform's slugs are lower case; a folder name such as `Example` would match nothing.
            $snapshot[] = ['slug' => strtolower($slug), 'version' => $version];
        }

        return $snapshot;
    }

    private function bind(string $licenseKey, array $response): array
    {
        if (!is_string($response['installation_token'] ?? null) || $response['installation_token'] === '') {
            throw new PlatformException('The platform answered without a token.', 'platform.bad_response');
        }

        $this->store->saveBinding($licenseKey, $response);
        $this->storeCloudPair($response['cloud'] ?? null);
        $error = $this->applyEntitlements($response['entitlements'] ?? null);
        $this->store->recordSync($response['server_time'] ?? null, $response['next_sync_after'] ?? null, $error);

        return $this->store->entitlements() ?? [];
    }

    /** @return ?string the reason a bad envelope was refused; the stored state then stays as it was */
    private function applyEntitlements(mixed $envelope): ?string
    {
        try {
            $this->store->saveEntitlements(EntitlementVerifier::verify(
                $envelope,
                $this->store->trustedKeys(),
                $this->store->installationId(),
                $this->store->entitlementSeq(),
            ));

            return null;
        } catch (PlatformException $e) {
            logs('platform')->warning($e->getMessage());

            return $e->envelopeCode();
        }
    }

    /** Only the exact revocation code drops credentials; anything else is a passing failure. */
    private function failed(PlatformException $e): void
    {
        if ($e->envelopeCode() !== self::REVOKED) {
            $this->store->recordError($e->envelopeCode() !== '' ? $e->envelopeCode() : 'http.' . $e->httpStatus());

            return;
        }

        logs('platform')->warning('The platform revoked this installation.');
        $this->store->markRevoked();
        $this->clearCloudPair();
    }

    /** A new pair becomes active; the previous secret keeps validating callbacks for a day. */
    private function storeCloudPair(mixed $pair): void
    {
        $keyId = is_array($pair) ? $pair['key_id'] ?? null : null;
        $fullKey = is_array($pair) ? $pair['full_key'] ?? null : null;
        $secret = is_array($pair) ? $pair['hmac_secret'] ?? null : null;

        if (
            !is_string($keyId)
            || $keyId === ''
            || strlen($keyId) > 64
            || !is_string($fullKey)
            || $fullKey === ''
            || strlen($fullKey) > 512
            || !is_string($secret)
            || preg_match('/^(?:[0-9a-f]{2}){32,}$/i', $secret) !== 1
        ) {
            if ($pair !== null) {
                logs('platform')->warning('Platform sent an unusable cloud key.');
            }

            return;
        }

        $credentials = app(CloudCredentialStore::class);
        $secret = strtolower($secret);
        if ($credentials->keyId() === $keyId && hash_equals((string) $credentials->hmacSecret(), $secret)) {
            return;
        }

        try {
            $credentials->save($keyId, $fullKey, $secret);
        } catch (Throwable $e) {
            // A parallel sync is saving the same pair; the next sync compares again.
            logs('platform')->warning('Cloud key not saved: ' . $e->getMessage());
        }
    }

    private function clearCloudPair(): void
    {
        try {
            app(CloudCredentialStore::class)->clear();
        } catch (Throwable $e) {
            logs('platform')->warning('Cloud key not cleared: ' . $e->getMessage());
        }
    }

    private function cmsVersion(): string
    {
        $version = config('app.version');

        return is_string($version) && $version !== '' ? $version : (string) app()->getVersion();
    }

    private function phpVersion(): string
    {
        return PHP_VERSION;
    }
}
