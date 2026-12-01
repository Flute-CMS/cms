<?php

declare(strict_types = 1);

namespace Flute\Core\Platform\Connect;

use Flute\Core\Platform\Exceptions\PlatformException;
use Flute\Core\Platform\Services\PlatformSyncService;
use Flute\Core\Platform\Storage\PlatformInstallationStore;
use Flute\Core\Services\SessionService;

/**
 * Browser connect: state + PKCE (S256) kept in the admin's session, single use, then the code exchange.
 */
final class PlatformConnect
{
    public const SESSION = 'platform.connect';

    public const TTL = 600;

    /** The platform fetches this before it approves, so only the server answering on the site's domain can link it. */
    public const PROOF_PATH = '/.well-known/flute-connect/';

    private const PROOF_CACHE = 'platform.connect.proof.';

    public function __construct(
        private readonly SessionService $session,
    ) {
    }

    public static function challenge(string $verifier): string
    {
        return self::base64Url(hash('sha256', $verifier, true));
    }

    public static function redirectUri(): string
    {
        return rtrim((string) config('app.url'), '/') . '/admin/platform/connect/callback';
    }

    /** @return string the cabinet address the admin's browser goes to */
    public function start(string $domain): string
    {
        $state = self::base64Url(random_bytes(32));
        $verifier = self::base64Url(random_bytes(32));
        $this->session->set(self::SESSION, ['state' => $state, 'verifier' => $verifier, 'at' => time()]);
        $challenge = self::challenge($verifier);
        self::answerFor($challenge);

        return (
            rtrim((string) config('platform.cabinet_url'), '/')
            . '/connect?'
            . http_build_query(
                [
                    'install_uuid' => app(PlatformInstallationStore::class)->installUuid(),
                    'domain' => $domain,
                    'redirect_uri' => self::redirectUri(),
                    'state' => $state,
                    'code_challenge' => $challenge,
                    'code_challenge_method' => 'S256',
                ],
                '',
                '&',
                PHP_QUERY_RFC3986,
            )
        );
    }

    /**
     * The pending state is consumed whatever the outcome, so a callback URL works once.
     *
     * @throws PlatformException `connect.state` for a missing, stale or foreign state; the platform's own refusals
     */
    public function finish(#[\SensitiveParameter] string $code, string $state): array
    {
        $verifier = $this->consume($state);
        if ($verifier === null || $code === '' || strlen($code) > 512) {
            throw new PlatformException('Connect state does not match.', 'connect.state');
        }

        return app(PlatformSyncService::class)->connect($code, $verifier, self::redirectUri());
    }

    /** A challenge of a key activation: the site answers for it, which proves the domain to the platform. */
    public static function openProof(): string
    {
        $challenge = self::base64Url(random_bytes(32));
        self::answerFor($challenge);

        return $challenge;
    }

    private static function answerFor(string $challenge): void
    {
        cache()->set(self::PROOF_CACHE . $challenge, 1, self::TTL);
    }

    /** The challenge is already public in the cabinet link; answering for it shows nothing secret. */
    public static function pendingProof(string $challenge): bool
    {
        return preg_match('/^[A-Za-z0-9_-]{43}$/', $challenge) === 1 && cache()->has(self::PROOF_CACHE . $challenge);
    }

    /** @return ?string the verifier of a matching, fresh state */
    public function consume(string $state): ?string
    {
        $pending = $this->session->get(self::SESSION);
        $this->session->remove(self::SESSION);

        if (
            !is_array($pending)
            || !is_string($pending['state'] ?? null)
            || !is_string($pending['verifier'] ?? null)
            || !is_int($pending['at'] ?? null)
            || ( time() - $pending['at'] ) > self::TTL
            || !hash_equals($pending['state'], $state)
        ) {
            return null;
        }

        return $pending['verifier'];
    }

    private static function base64Url(string $bytes): string
    {
        return rtrim(strtr(base64_encode($bytes), '+/', '-_'), '=');
    }
}
