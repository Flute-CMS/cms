<?php

declare(strict_types = 1);

/*!
 * Hybridauth
 * https://hybridauth.github.io | https://github.com/hybridauth/hybridauth
 *  (c) 2017 Hybridauth authors | https://hybridauth.github.io/license.html
 */

namespace Hybridauth\Provider;

use Hybridauth\Adapter\OAuth2;
use Hybridauth\Exception\UnexpectedApiResponseException;
use Hybridauth\User;

/**
 * Minecraft Java Edition ownership: Microsoft (consumers tenant) → Xbox Live → XSTS → Minecraft services.
 *
 * Config:
 *   'keys' => ['id' => 'azure-client-id', 'secret' => 'azure-client-secret']
 */
class Minecraft extends OAuth2
{
    private const XSTS_ERRORS = [
        2148916227 => 'the account is banned from Xbox',
        2148916233 => 'the Microsoft account has no Xbox profile yet (sign in once at minecraft.net)',
        2148916235 => 'Xbox Live is not available in the account\'s country',
        2148916236 => 'the account needs adult verification on the Xbox site',
        2148916237 => 'the account needs adult verification on the Xbox site',
        2148916238 => 'a child account must be added to a Microsoft family by an adult',
    ];

    protected $scope = 'XboxLive.signin offline_access';

    protected $apiBaseUrl = 'https://api.minecraftservices.com/';

    // Xbox Live accepts only personal accounts: an organisation or "common" tenant fails at the XSTS hop.
    protected $authorizeUrl = 'https://login.microsoftonline.com/consumers/oauth2/v2.0/authorize';

    protected $accessTokenUrl = 'https://login.microsoftonline.com/consumers/oauth2/v2.0/token';

    protected $apiDocumentation = 'https://minecraft.wiki/w/Microsoft_authentication';

    public function getUserProfile()
    {
        $msAccessToken = $this->getStoredData('access_token');

        if (!$msAccessToken) {
            throw new UnexpectedApiResponseException('Missing Microsoft access token.');
        }

        [, $xblResponse] = $this->postJson('https://user.auth.xboxlive.com/user/authenticate', [
            'Properties' => [
                'AuthMethod' => 'RPS',
                'SiteName' => 'user.auth.xboxlive.com',
                'RpsTicket' => 'd=' . $msAccessToken,
            ],
            'RelyingParty' => 'http://auth.xboxlive.com',
            'TokenType' => 'JWT',
        ]);

        $xblToken = $xblResponse['Token'] ?? null;
        $userHash = $xblResponse['DisplayClaims']['xui'][0]['uhs'] ?? null;

        if (!is_string($xblToken) || !is_string($userHash)) {
            throw new UnexpectedApiResponseException('Xbox Live authentication failed.');
        }

        [, $xstsResponse] = $this->postJson('https://xsts.auth.xboxlive.com/xsts/authorize', [
            'Properties' => [
                'SandboxId' => 'RETAIL',
                'UserTokens' => [$xblToken],
            ],
            'RelyingParty' => 'rp://api.minecraftservices.com/',
            'TokenType' => 'JWT',
        ]);

        if (!isset($xstsResponse['Token'])) {
            $xErr = (int) ( $xstsResponse['XErr'] ?? 0 );
            $reason = self::XSTS_ERRORS[$xErr] ?? 'unknown reason';

            throw new UnexpectedApiResponseException("XSTS authorization failed (XErr {$xErr}): {$reason}.");
        }

        [$status, $mcLoginResponse] =
            $this->postJson('https://api.minecraftservices.com/authentication/login_with_xbox', [
                'identityToken' => "XBL3.0 x={$userHash};{$xstsResponse['Token']}",
            ]);

        if ($status === 403) {
            throw new UnexpectedApiResponseException(
                'Minecraft services refused this Azure app (HTTP 403): a new app must be approved for the'
                . ' Minecraft API first, request it at https://aka.ms/mce-reviewappid.',
            );
        }

        if (!isset($mcLoginResponse['access_token'])) {
            throw new UnexpectedApiResponseException("Minecraft authentication failed (HTTP {$status}).");
        }

        $mcProfile = $this->decode($this->httpClient->request(
            'https://api.minecraftservices.com/minecraft/profile',
            'GET',
            [],
            ['Authorization' => 'Bearer ' . $mcLoginResponse['access_token'], 'Accept' => 'application/json'],
        ));

        if (!isset($mcProfile['id'], $mcProfile['name'])) {
            throw new UnexpectedApiResponseException(
                'Minecraft profile not found. The user may not own Minecraft Java Edition.',
            );
        }

        $uuid = (string) $mcProfile['id'];
        $username = (string) $mcProfile['name'];

        $userProfile = new User\Profile();
        $userProfile->identifier = $this->formatUuid($uuid);
        $userProfile->displayName = $username;
        $userProfile->profileURL = 'https://namemc.com/profile/' . $uuid;
        // Crafatar has been answering 521 for every UUID; mc-heads serves the same
        // overlaid head for a licensed account and stays up.
        $userProfile->photoURL = 'https://mc-heads.net/avatar/' . $uuid . '/128';

        $data = ['uuid_raw' => $uuid, 'username' => $username];

        foreach ($mcProfile['skins'] ?? [] as $skin) {
            if (( $skin['state'] ?? null ) === 'ACTIVE') {
                $data['skin_url'] = $skin['url'] ?? null;
                $data['skin_variant'] = $skin['variant'] ?? 'CLASSIC';

                break;
            }
        }

        $userProfile->data = $data;

        return $userProfile;
    }

    protected function initialize(): void
    {
        parent::initialize();

        if ($this->isRefreshTokenAvailable()) {
            $this->tokenRefreshParameters += [
                'client_id' => $this->clientId,
                'client_secret' => $this->clientSecret,
            ];
        }
    }

    /**
     * @param array<string, mixed> $body
     * @return array{0: int, 1: array<mixed>}
     */
    private function postJson(string $url, array $body): array
    {
        $response = $this->httpClient->request($url, 'POST', $body, [
            'Content-Type' => 'application/json',
            'Accept' => 'application/json',
        ]);

        return [(int) $this->httpClient->getResponseHttpCode(), $this->decode($response)];
    }

    /** @return array<mixed> */
    private function decode(mixed $response): array
    {
        $decoded = is_string($response) ? json_decode($response, true) : null;

        // XSTS answers a refusal with 401 and a JSON body; an empty 403 still has to reach the status check.
        return is_array($decoded) ? $decoded : [];
    }

    private function formatUuid(string $uuid): string
    {
        $uuid = str_replace('-', '', $uuid);

        if (strlen($uuid) !== 32) {
            return $uuid;
        }

        return sprintf(
            '%s-%s-%s-%s-%s',
            substr($uuid, 0, 8),
            substr($uuid, 8, 4),
            substr($uuid, 12, 4),
            substr($uuid, 16, 4),
            substr($uuid, 20, 12),
        );
    }
}
