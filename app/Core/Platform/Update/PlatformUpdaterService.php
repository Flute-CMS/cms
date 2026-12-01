<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Update;

use Flute\Admin\Packages\Modules\Services\ModuleArchiveInstaller;
use Flute\Core\App;
use Flute\Core\ModulesManager\Exceptions\IonCubeUnavailableException;
use Flute\Core\ModulesManager\Exceptions\ModuleDependencyException;
use Flute\Core\ModulesManager\Exceptions\ModuleNeedsAdaptationException;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Exceptions\PackagePreparingException;
use Flute\Core\Platform\Exceptions\PackageVerificationException;
use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Platform\Exceptions\PlatformRateLimitException;
use Flute\Core\Platform\Security\PlatformManifestVerifier;
use Flute\Core\Platform\Services\PlatformSyncService;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\SystemHealth\Checks\DomainCheck;
use Flute\Core\Update\Exceptions\InvalidReleaseManifestException;
use Flute\Core\Update\Package\PackageManifest;
use Flute\Core\Update\Package\PackageRuntime;
use Flute\Core\Update\Package\ReleaseManifest;
use GuzzleHttp\Exception\GuzzleException;

final class PlatformUpdaterService
{
    private PlatformClient $client;
    private PlatformInstallationStore $store;
    private ModuleArchiveInstaller $archive;

    /** @var array<string, true> packages being installed now, so modules that require each other do not loop */
    private array $inProgress = [];

    public function __construct()
    {
        $this->client = app(PlatformClient::class);
        $this->store = app(PlatformInstallationStore::class);
        $this->archive = app(ModuleArchiveInstaller::class);
    }

    public function catalog(array $query = []): array
    {
        return $this->client->catalog($query);
    }

    public function check(): array
    {
        return $this->client->check($this->token(), $this->baseBody());
    }

    public function resolve(array $targets): array
    {
        $body = array_merge($this->baseBody(), ['target' => array_values($targets)]);

        return $this->client->resolve($this->token(), $body);
    }

    /** @return array{ok: bool, message: string, retry_after?: int, help_url?: string} */
    public function install(string $slug, string $type, ?string $version = null, ?PackageRuntime $runtime = null): array
    {
        return $this->run($slug, $type, $version, 'install', $runtime ?? PackageRuntime::current());
    }

    /** @return array{ok: bool, message: string, retry_after?: int, help_url?: string} */
    public function update(string $slug, string $type, ?string $version = null, ?PackageRuntime $runtime = null): array
    {
        return $this->run($slug, $type, $version, 'update', $runtime ?? PackageRuntime::current());
    }

    /** @return array{ok: bool, message: string, retry_after?: int, help_url?: string} */
    private function run(string $slug, string $type, ?string $version, string $action, PackageRuntime $runtime): array
    {
        if (!$this->store->isActivated()) {
            return ['ok' => false, 'message' => __('admin-marketplace.messages.platform_disconnected')];
        }

        $tmpZip = '';
        $extractPath = '';

        try {
            $version = $this->resolveVersion($slug, $version, $action);
            if ($version === null) {
                return ['ok' => false, 'message' => __('admin-marketplace.errors.resolve_no_compatible_version')];
            }

            $manifest = $this->client->manifest($this->token(), $slug, $version, $runtime);

            $this->checkEncryption($manifest, $runtime);
            $ticket = $this->client->downloadTicket($this->token(), $slug, $version, $runtime);
            if (is_array($ticket['signed_manifest'] ?? null)) {
                $manifest = $ticket['signed_manifest'];
                $this->checkEncryption($manifest, $runtime);
            }
            $compat = $this->checkRequires($manifest);
            if ($compat !== null) {
                return ['ok' => false, 'message' => $compat];
            }

            $tmpZip = $this->tempZipPath($slug, $version);
            $this->client->download((string) ( $ticket['url'] ?? '' ), $tmpZip);

            try {
                app(PlatformManifestVerifier::class)->verify($tmpZip, $manifest, $ticket);
            } catch (PackageVerificationException $e) {
                return $this->unverified($slug, $e->getMessage());
            }

            // A genuine signature over another package or an older release must not install in its place.
            if (
                strcasecmp((string) ( $manifest['slug'] ?? '' ), $slug) !== 0
                || ltrim((string) ( $manifest['version'] ?? '' ), 'vV') !== ltrim($version, 'vV')
            ) {
                return $this->unverified($slug, 'manifest is for another package or version');
            }

            if (!$this->archive->isValidZipArchive($tmpZip)) {
                return ['ok' => false, 'message' => __('admin-marketplace.messages.invalid_zip')];
            }

            $extractPath = $this->tempExtractPath($slug);
            if (!$this->archive->extractArchive($tmpZip, $extractPath)) {
                return ['ok' => false, 'message' => __('admin-marketplace.messages.invalid_zip')];
            }

            $packageDir = $this->findPackageDirectory($extractPath, $type);
            if ($packageDir === null) {
                return ['ok' => false, 'message' => __('admin-marketplace.errors.bad_package')];
            }

            if ($type === 'module') {
                $this->recordPackageRuntime(
                    $extractPath,
                    $packageDir,
                    $manifest,
                    $runtime,
                    InstallationGrantCache::guard($ticket['installation_grant'] ?? null),
                );
                if (
                    is_file($packageDir . '/' . PackageRuntime::IONCUBE_MARKER)
                    && isset($ticket['installation_grant'])
                    && !InstallationGrantCache::store(
                        storage_path(InstallationGrantCache::DIRECTORY),
                        $this->token(),
                        $ticket['installation_grant'],
                        DomainCheck::siteHost(),
                    )
                ) {
                    throw new PackageVerificationException('Could not cache the installation licence grant');
                }
            }

            $blocked = $type === 'module' ? $this->ensureDependencies($slug, $packageDir, $action, $runtime) : null;
            if ($blocked !== null) {
                return $blocked;
            }

            $result = app(PlatformUpdateApplier::class)->apply(
                $type,
                $this->localName($type, $slug, $packageDir),
                $packageDir,
                $action,
            );

            if (!empty($result['ok'])) {
                $this->syncAfterSuccess();
            }

            return $result;
        } catch (PackagePreparingException $e) {
            return [
                'ok' => false,
                'message' => __('admin-marketplace.state.preparing'),
                'retry_after' => $e->retryAfter,
            ];
        } catch (PlatformRateLimitException) {
            return ['ok' => false, 'message' => __('admin-marketplace.state.preparing'), 'retry_after' => 60];
        } catch (IonCubeUnavailableException $e) {
            return [
                'ok' => false,
                'message' => __($e->messageKey()),
                'help_url' => IonCubeUnavailableException::DOCS_URL,
            ];
        } catch (InvalidReleaseManifestException|PackageVerificationException $e) {
            return $this->unverified($slug, $e->getMessage());
        } catch (PlatformException $e) {
            logs('platform')->error('Platform updater error', [
                'slug' => $slug,
                'code' => $e->envelopeCode(),
                'status' => $e->httpStatus(),
                'message' => $e->getMessage(),
                'request_id' => $e->requestId(),
            ]);

            return ['ok' => false, 'message' => $e->reason()];
        } catch (GuzzleException $e) {
            logs('platform')->error('Platform updater unreachable', ['slug' => $slug, 'error' => $e->getMessage()]);

            return ['ok' => false, 'message' => __('admin-marketplace.errors.unreachable')];
        } finally {
            $this->cleanup($tmpZip, $extractPath);
        }
    }

    /**
     * Read from the files of a verified package, never from the unsigned answer that announced it.
     *
     * @return array{ok: bool, message: string, retry_after?: int, help_url?: string}|null
     */
    private function ensureDependencies(
        string $slug,
        string $packageDir,
        string $action,
        PackageRuntime $runtime,
    ): ?array {
        $json = json_decode((string) @file_get_contents($packageDir . '/module.json'), true);
        $modules = is_array($json) ? $json['dependencies']['modules'] ?? [] : [];
        $this->inProgress[strtolower($slug)] = true;

        try {
            return app(PackageDependencies::class)->ensure(
                array_filter(
                    array_change_key_case(is_array($modules) ? $modules : []),
                    fn(string $needed): bool => !isset($this->inProgress[$needed]),
                    ARRAY_FILTER_USE_KEY,
                ),
                fn(string $needed, string $step): array => $this->run($needed, 'module', null, $step, $runtime),
                $action === 'install',
            );
        } catch (ModuleDependencyException|ModuleNeedsAdaptationException $e) {
            return ['ok' => false, 'message' => $e->getMessage()];
        } finally {
            unset($this->inProgress[strtolower($slug)]);
        }
    }

    /** @return array{ok: false, message: string} */
    private function unverified(string $slug, string $detail): array
    {
        logs('platform')->error('Package verification failed', ['slug' => $slug, 'error' => $detail]);

        return ['ok' => false, 'message' => __('admin-marketplace.messages.signature_invalid')];
    }

    private function checkEncryption(array $sidecar, PackageRuntime $runtime): void
    {
        if (( $sidecar['manifest']['encryption']['encoder'] ?? null ) === 'ioncube') {
            $runtime->assertIonCube();
            PackageRuntime::current()->assertIonCube();
        }
    }

    private function recordPackageRuntime(
        string $extractPath,
        string $packageDir,
        array $sidecar,
        PackageRuntime $runtime,
        int $guard,
    ): void {
        $raw = @file_get_contents($extractPath . '/' . ReleaseManifest::FILE, false, null, 0, 1048577);
        if ($raw === false || strlen($raw) > 1048576) {
            if (( $sidecar['manifest']['encryption']['encoder'] ?? null ) === 'ioncube') {
                throw new PackageVerificationException('Package manifest is missing or too large');
            }

            return;
        }
        $manifest = PackageManifest::fromJson($raw);
        if (!hash_equals((string) ( $sidecar['manifest_sha256'] ?? '' ), $manifest->sha256())) {
            throw new PackageVerificationException('Package manifest digest does not match the signature');
        }
        if ($manifest->ionCube) {
            $runtime->assertIonCube();
            PackageRuntime::current()->assertIonCube();
            $target = PackageTarget::marker(
                (string) $this->store->installationId(),
                (string) $this->store->canonicalDomain(),
                $runtime,
                $guard,
            );
            if (
                file_put_contents($packageDir . '/' . PackageRuntime::IONCUBE_MARKER, json_encode(
                    $target,
                    JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES,
                )) === false
            ) {
                throw new PackageVerificationException('Could not store the package runtime requirement');
            }
        }
    }

    private function resolveVersion(string $slug, ?string $version, string $action): ?string
    {
        $target = ['slug' => $slug, 'action' => $action];
        if ($version !== null && $version !== '') {
            $target['version'] = $version;
        }

        $plan = $this->resolve([$target]);
        $steps = $plan['steps'] ?? [];

        foreach ($steps as $step) {
            if (( $step['slug'] ?? null ) === $slug && !empty($step['version'])) {
                return (string) $step['version'];
            }
        }

        return $version !== '' ? $version : null;
    }

    private function checkRequires(array $manifest): ?string
    {
        $requires = $manifest['manifest']['requires'] ?? [];

        $flute = $this->minVersion((string) ( $requires['flute'] ?? '' ));
        if ($flute !== '' && version_compare(App::VERSION, $flute, '<')) {
            return __('admin-marketplace.errors.needs_flute', ['version' => $flute, 'current' => App::VERSION]);
        }

        $contractRequired = $this->minVersion((string) ( $requires['contract'] ?? '' ));
        $contractCurrent = (string) config('platform.contract_version', '');
        if (
            $contractRequired !== ''
            && $contractCurrent !== ''
            && version_compare($contractCurrent, $contractRequired, '<')
        ) {
            return __('admin-marketplace.errors.needs_engine_update');
        }

        return null;
    }

    private function minVersion(string $constraint): string
    {
        $constraint = trim($constraint);
        if ($constraint === '' || $constraint === '*') {
            return '';
        }

        return ltrim($constraint, '>=^~ ');
    }

    private function findPackageDirectory(string $extractPath, string $type): ?string
    {
        if ($type !== 'theme') {
            return $this->archive->findModuleDirectory($extractPath);
        }

        if (is_file($extractPath . '/theme.json')) {
            return $extractPath;
        }

        foreach (glob($extractPath . '/*', GLOB_ONLYDIR) ?: [] as $dir) {
            if (is_file($dir . '/theme.json')) {
                return $dir;
            }
        }

        return null;
    }

    private function syncAfterSuccess(): void
    {
        try {
            app(PlatformSyncService::class)->sync(true);
        } catch (\Throwable $e) {
            logs('platform')->warning('Post-apply sync failed', ['error' => $e->getMessage()]);
        }
    }

    /** A platform slug is lower case; the module folder and key keep the case of the package's own name. */
    private function localName(string $type, string $slug, string $packageDir): string
    {
        if ($type !== 'module') {
            return $slug;
        }

        $json = json_decode((string) @file_get_contents($packageDir . '/module.json'), true);
        $name = is_array($json) && is_string($json['name'] ?? null) ? $json['name'] : '';

        return strcasecmp($name, $slug) === 0 ? $name : $slug;
    }

    private function baseBody(): array
    {
        return [
            'installed_modules' => $this->installedSnapshot(),
            'cms_version' => App::VERSION,
            'php_version' => PHP_VERSION,
            'channel' => (string) config('platform.channel', 'stable'),
        ];
    }

    private function installedSnapshot(): array
    {
        try {
            return app(PlatformSyncService::class)->installedModulesSnapshot();
        } catch (\Throwable) {
            return [];
        }
    }

    private function token(): string
    {
        return (string) $this->store->installationToken();
    }

    private function tempZipPath(string $slug, string $version): string
    {
        $dir = $this->archive->prepareTemporaryDirectory('temp/platform');
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $slug . '-' . $version);

        return $dir . DIRECTORY_SEPARATOR . $safe . '.zip';
    }

    private function tempExtractPath(string $slug): string
    {
        $dir = $this->archive->prepareTemporaryDirectory('temp/platform');
        $safe = preg_replace('/[^A-Za-z0-9._-]/', '_', $slug);

        return $dir . DIRECTORY_SEPARATOR . 'extract-' . $safe . '-' . uniqid();
    }

    private function cleanup(string $tmpZip, string $extractPath): void
    {
        if ($extractPath !== '' && is_dir($extractPath)) {
            $this->archive->recursiveDelete($extractPath);
        }

        if ($tmpZip !== '' && is_file($tmpZip)) {
            @unlink($tmpZip);
        }
    }
}
