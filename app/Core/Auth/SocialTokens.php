<?php

declare(strict_types = 1);

namespace Flute\Core\Auth;

use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use DateTimeZone;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Services\FileLockService;
use Hybridauth\Adapter\OAuth2;
use Hybridauth\HttpClient\Curl;
use Hybridauth\HttpClient\HttpClientInterface;
use Hybridauth\Storage\StorageImpl;
use ReflectionClass;
use Throwable;

/** Tokens are kept encrypted next to the link; only linking (never a login) asks for the scopes extensions require. */
final class SocialTokens
{
    private const FIELD = 'oauth';

    private const OPEN = ['access_token', 'refresh_token', 'token_type', 'expires_in', 'expires_at'];

    private const MARGIN = 120;

    /** @var array<string, list<string>> lower-cased provider key => scopes */
    private array $scopes = [];

    public function __construct(
        private readonly ?HttpClientInterface $http = null,
    ) {
    }

    public function require(string $provider, string ...$scopes): void
    {
        $key = strtolower(SocialAccounts::canonical($provider));
        $this->scopes[$key] = array_values(array_unique([...( $this->scopes[$key] ?? [] ), ...$scopes]));
    }

    /** @return list<string> */
    public function scopes(string $provider): array
    {
        return $this->scopes[strtolower(SocialAccounts::canonical($provider))] ?? [];
    }

    /**
     * @param array<string, mixed> $config an entry of `SocialService::getAll(false)`
     * @return array<string, mixed>
     */
    public function widen(array $config, string $adapter): array
    {
        $key = isset($config['entity']->key) ? (string) $config['entity']->key : $adapter;
        $extra = $this->scopes($key);
        if ($extra === []) {
            return $config;
        }
        $own = $config['scope'] ?? null;
        if (!is_string($own) || $own === '') {
            $own = implode(' ', self::defaultScopes($adapter));
        }
        $config['scope'] = implode(' ', array_unique([...( preg_split('/\s+/', trim($own)) ?: [] ), ...$extra]));

        return $config;
    }

    /**
     * @param array<string, mixed> $additional
     * @param array<string, mixed> $tokens `Hybridauth\Adapter\AdapterInterface::getAccessToken()` before the adapter is cleared
     * @return array<string, mixed>
     */
    public function keep(array $additional, string $provider, array $tokens): array
    {
        $scopes = $this->scopes($provider);
        if ($scopes === [] || !is_string($tokens['access_token'] ?? null)) {
            return $additional;
        }

        return [self::FIELD => self::seal($tokens, $scopes)] + $additional;
    }

    /**
     * Seals plaintext tokens left by older links (granted scopes = provider defaults); null = nothing to seal.
     *
     * @param array<string, mixed> $additional
     * @return ?array<string, mixed>
     */
    public static function sealOpen(array $additional, string $provider): ?array
    {
        $open = array_intersect_key($additional, array_flip(self::OPEN));
        if ($open === []) {
            return null;
        }
        $rest = array_diff_key($additional, $open);
        if (isset($rest[self::FIELD]) || !is_string($open['access_token'] ?? null)) {
            return $rest;
        }
        $open['expires_at'] = self::expiry($open['expires_at'] ?? null);

        return [self::FIELD => self::seal($open, self::defaultScopes($provider))] + $rest;
    }

    public function linked(User $user, string $provider): bool
    {
        return $this->covers(
            self::open($this->link($user, $provider)?->getAdditional()[self::FIELD] ?? null),
            $provider,
        );
    }

    /** Null = not linked, linked before the scopes were required, or access revoked: linking again fixes all three. */
    public function accessToken(User $user, string $provider): ?string
    {
        $link = $this->link($user, $provider);
        $kept = self::open($link?->getAdditional()[self::FIELD] ?? null);
        if ($link === null || $kept === null || !$this->covers($kept, $provider)) {
            return null;
        }
        if ((int) ( $kept['tokens']['expires_at'] ?? PHP_INT_MAX ) > ( time() + self::MARGIN )) {
            return (string) $kept['tokens']['access_token'];
        }

        // A refresh token may be replaced on use: two renewals at once would leave the link with a dead one.
        return FileLockService::withLock(
            storage_path('app/locks/social-token-' . $link->id . '.lock'),
            fn(): ?string => $this->renew($link, $provider),
        );
    }

    public function clientId(string $provider): ?string
    {
        $id = $this->config($provider)[1]['keys']['id'] ?? null;

        return is_string($id) && $id !== '' ? $id : null;
    }

    private function renew(UserSocialNetwork $link, string $provider): ?string
    {
        $row = db()->select('additional')->from('user_social_networks')->where('id', $link->id)->fetchAll()[0] ?? null;
        $additional = is_array($row) ? (array) json_decode((string) ( $row['additional'] ?? '' ), true) : [];
        $kept = self::open($additional[self::FIELD] ?? null);
        if ($kept === null) {
            return null;
        }
        if ((int) ( $kept['tokens']['expires_at'] ?? PHP_INT_MAX ) > ( time() + self::MARGIN )) {
            return (string) $kept['tokens']['access_token'];
        }

        [$adapter, $config] = $this->config($provider);
        $class = 'Hybridauth\\Provider\\' . $adapter;
        // A provider switched off for now: the tokens wait for it to come back.
        if ($config === null) {
            return null;
        }
        if (!is_a($class, OAuth2::class, true) || !is_string($kept['tokens']['refresh_token'] ?? null)) {
            return $this->forget($link, $additional);
        }

        $http = $this->http ?? new Curl();
        try {
            $client = new $class(
                ['callback' => url('profile/social/bind/' . $adapter)->get(), 'tokens' => $kept['tokens']] + $config,
                $http,
                new StorageImpl(),
            );
            $client->refreshAccessToken();
            $tokens = $client->getAccessToken();
        } catch (Throwable $e) {
            $status = (int) $http->getResponseHttpCode();
            logs()->warning('social.token_refresh_failed', [
                'provider' => $provider,
                'status' => $status,
                'error' => $e::class,
            ]);

            // Refused by the network: the access is gone. Anything else may pass, the tokens stay.
            return $status >= 400 && $status < 500 ? $this->forget($link, $additional) : null;
        }

        $link->setAdditional([self::FIELD => self::seal($tokens, $kept['scopes'])] + $additional);
        $link->saveOrFail();

        return is_string($tokens['access_token'] ?? null) ? $tokens['access_token'] : null;
    }

    /** @param array<string, mixed> $additional */
    private function forget(UserSocialNetwork $link, array $additional): null
    {
        unset($additional[self::FIELD]);
        $link->setAdditional($additional);
        $link->saveOrFail();

        return null;
    }

    /** @param ?array{tokens: array<string, mixed>, scopes: list<string>} $kept */
    private function covers(?array $kept, string $provider): bool
    {
        return $kept !== null && array_diff($this->scopes($provider), $kept['scopes']) === [];
    }

    private function link(User $user, string $provider): ?UserSocialNetwork
    {
        $link = UserSocialNetwork::query()
            ->where('user.id', $user->id)
            ->where('socialNetwork.key', 'IN', new Parameter(SocialAccounts::storedKeys($provider)))
            ->fetchOne();

        if (!$link instanceof UserSocialNetwork) {
            return null;
        }
        $this->adopt($link, $provider);

        return $link;
    }

    private function adopt(UserSocialNetwork $link, string $provider): void
    {
        $additional = self::sealOpen($link->getAdditional() ?? [], $provider);
        if ($additional !== null) {
            $link->setAdditional($additional);
            $link->saveOrFail();
        }
    }

    /** @return list<string> the scopes the Hybridauth adapter of this name asks for by default */
    private static function defaultScopes(string $adapter): array
    {
        $class = 'Hybridauth\\Provider\\' . $adapter;
        $scope = class_exists($class) ? (string) ( new ReflectionClass($class) )->getDefaultProperties()['scope'] : '';

        return preg_split('/\s+/', trim($scope), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    }

    /** Unknown = expired, so it is renewed before use. */
    private static function expiry(mixed $at): int
    {
        if (is_int($at) || is_string($at) && ctype_digit($at)) {
            return (int) $at;
        }
        try {
            return is_array($at) && is_string($at['date'] ?? null)
                ? ( new DateTimeImmutable(
                    $at['date'],
                    new DateTimeZone((string) ( $at['timezone'] ?? 'UTC' )),
                ) )->getTimestamp()
                : 0;
        } catch (Throwable) {
            return 0;
        }
    }

    /** @return array{0: string, 1: ?array<string, mixed>} the Hybridauth adapter name and its config */
    private function config(string $provider): array
    {
        foreach (social()->getAll(false) as $adapter => $config) {
            $key = isset($config['entity']->key) ? SocialAccounts::canonical((string) $config['entity']->key) : null;
            if ($key !== null && strcasecmp($key, SocialAccounts::canonical($provider)) === 0) {
                unset($config['entity'], $config['enabled']);

                return [(string) $adapter, $config];
            }
        }

        return [$provider, null];
    }

    /**
     * @param array<string, mixed> $tokens
     * @param list<string> $scopes
     */
    private static function seal(array $tokens, array $scopes): string
    {
        return encrypt()->encryptString((string) json_encode([
            'tokens' => array_intersect_key($tokens, array_flip([
                'access_token',
                'refresh_token',
                'token_type',
                'expires_at',
            ])),
            'scopes' => $scopes,
        ]));
    }

    /** @return ?array{tokens: array<string, mixed>, scopes: list<string>} */
    private static function open(mixed $sealed): ?array
    {
        if (!is_string($sealed) || $sealed === '') {
            return null;
        }
        try {
            $kept = json_decode(encrypt()->decryptString($sealed), true);
        } catch (Throwable) {
            // Another site key: the link has to be made again.
            return null;
        }

        return (
            is_array($kept) && is_string($kept['tokens']['access_token'] ?? null) && is_array($kept['scopes'] ?? null)
                ? ['tokens' => $kept['tokens'], 'scopes' => array_values($kept['scopes'])]
                : null
        );
    }
}
