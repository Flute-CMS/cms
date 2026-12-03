<?php

declare(strict_types = 1);

namespace Flute\Core\Platform;

use Closure;
use Flute\Core\Platform\Client\PlatformClient;
use Flute\Core\Platform\Exceptions\PlatformAuthException;
use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use GuzzleHttp\Exception\GuzzleException;
use InvalidArgumentException;

/**
 * Calls the platform on behalf of this installation. A module never holds the
 * installation token and never builds a platform request of its own.
 */
final class PlatformApi
{
    private const METHODS = ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'];

    /** @var Closure(): ?string */
    private Closure $token;

    /**
     * @param (Closure(): ?string)|null $token the installation token, null while the site is not activated
     */
    public function __construct(
        private readonly PlatformClient $client,
        ?Closure $token = null,
    ) {
        $this->token = $token ?? static function (): ?string {
            $store = app(PlatformInstallationStore::class);

            return $store->isActivated() ? $store->installationToken() : null;
        };
    }

    public function available(): bool
    {
        return ( $this->token )() !== null;
    }

    /**
     * @param string $path inside `/v2/` (`demos/jobs`); the installation's own
     *                     endpoints (`installations/*`) are the core's, never a module's
     * @param array<array-key, mixed> $json JSON body, or the query of a GET
     *
     * @throws InvalidArgumentException a method or a path this seam does not carry
     * @throws PlatformAuthException the site is not activated, or the platform refused the token
     * @throws PlatformException any other refusal; `platform.unreachable` when there was no answer
     */
    public function call(string $method, string $path, array $json = [], bool $idempotent = false): array
    {
        $method = strtoupper($method);
        $path = preg_replace('#^/?(v2/)?#', '', $path) ?? '';

        if (
            !in_array($method, self::METHODS, true)
            || preg_match('#^[A-Za-z0-9._~-]+(/[A-Za-z0-9._~-]+)*$#', $path) !== 1
            || str_contains($path, '..')
            || str_starts_with(strtolower($path), 'installations')
        ) {
            throw new InvalidArgumentException('Not a platform call a module may make.');
        }

        $token = ( $this->token )();
        if ($token === null) {
            throw new PlatformAuthException('The site is not activated on the platform.', 'installation.inactive');
        }

        try {
            return $this->client->authorized($token, $method, '/v2/' . $path, $json, $idempotent);
        } catch (GuzzleException $e) {
            throw new PlatformException(str_replace($token, '***', $e->getMessage()), 'platform.unreachable');
        }
    }
}
