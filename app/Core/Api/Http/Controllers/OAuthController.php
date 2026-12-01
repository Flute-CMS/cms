<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\Http\Middleware\AuthTokenMiddleware;
use Flute\Core\Api\OAuth\OAuthException;
use Flute\Core\Api\OAuth\OAuthScopes;
use Flute\Core\Api\OAuth\OAuthServer;
use Flute\Core\Database\Entities\PersonalAccessToken;
use Flute\Core\Database\Entities\User;
use Flute\Core\Listeners\HeadersListener;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/**
 * OAuth 2.0 / OpenID Connect endpoints: the HTTP shell (consent UI, redirects, JSON errors) over {@see OAuthServer}.
 */
final class OAuthController
{
    #[Route(
        uri: '/oauth/authorize',
        methods: ['GET'],
        name: 'oauth.authorize',
        middleware: ['auth', 'throttle:ip,30,60'],
    )]
    public function authorize(FluteRequest $request): Response
    {
        if (!$this->enabled()) {
            return new Response('OAuth is disabled.', 404);
        }

        try {
            $req = app(OAuthServer::class)->validateAuthorize($request->query->all());
        } catch (OAuthException $e) {
            return $this->authorizeError($request, $e);
        }

        return new Response($this->renderConsent($req), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Content-Security-Policy' => HeadersListener::policy($req['redirect_uri']),
        ]);
    }

    #[Route(
        uri: '/oauth/authorize',
        methods: ['POST'],
        name: 'oauth.authorize.decide',
        middleware: ['auth', 'csrf', 'throttle:ip,30,60'],
    )]
    public function decide(FluteRequest $request): Response
    {
        if (!$this->enabled()) {
            return new Response('OAuth is disabled.', 404);
        }

        try {
            $req = app(OAuthServer::class)->validateAuthorize($request->request->all());
        } catch (OAuthException $e) {
            return $this->authorizeError($request, $e);
        }

        $redirect = $req['redirect_uri'];
        $state = $req['state'];

        if ($request->input('decision') !== 'approve') {
            return new RedirectResponse($this->appendQuery($redirect, [
                'error' => 'access_denied',
                'error_description' => 'The user denied the request.',
                'state' => $state,
            ]));
        }

        $user = user()->getCurrentUser();
        if (!$user instanceof User) {
            return new Response('Not authenticated.', 401);
        }

        $code = app(OAuthServer::class)->issueCode(
            $req['client'],
            $user,
            $redirect,
            $req['scopes'],
            $req['code_challenge'],
            $req['code_challenge_method'],
        );

        return new RedirectResponse($this->appendQuery($redirect, ['code' => $code, 'state' => $state]));
    }

    #[Route(
        uri: '/oauth/token',
        methods: ['POST'],
        name: 'oauth.token',
        middleware: ['throttle:ip,60,60', 'ban.check:' . BanCheckMiddleware::SIGN_IN],
    )]
    public function token(FluteRequest $request): JsonResponse
    {
        if (!$this->enabled()) {
            return $this->tokenError(OAuthException::invalidRequest('OAuth is disabled.'));
        }

        $params = $request->request->all();
        $grant = (string) ( $params['grant_type'] ?? '' );

        try {
            $response = match ($grant) {
                'authorization_code' => app(OAuthServer::class)->exchangeAuthorizationCode($params),
                'refresh_token' => app(OAuthServer::class)->refreshAccessToken($params),
                'client_credentials' => app(OAuthServer::class)->issueClientCredentials($params),
                default => throw OAuthException::unsupportedGrantType($grant === '' ? '(none)' : $grant),
            };
        } catch (OAuthException $e) {
            return $this->tokenError($e);
        } catch (Throwable $e) {
            logs()->error('oauth.token.unhandled', ['error' => $e->getMessage()]);

            return $this->tokenError(OAuthException::invalidRequest('The request could not be processed.'));
        }

        $json = new JsonResponse($response);
        $json->headers->set('Cache-Control', 'no-store');
        $json->headers->set('Pragma', 'no-cache');

        return $json;
    }

    #[Route(
        uri: '/oauth/userinfo',
        methods: ['GET'],
        name: 'oauth.userinfo',
        middleware: ['api.auth', 'throttle:ip,120,60'],
    )]
    public function userinfo(FluteRequest $request): JsonResponse
    {
        $token = $request->attributes->get(AuthTokenMiddleware::REQUEST_ATTRIBUTE);

        if (!$token instanceof PersonalAccessToken) {
            return new JsonResponse(['error' => 'invalid_token'], 401);
        }

        return new JsonResponse(OAuthScopes::claims($token->user, $token->abilityList()));
    }

    #[Route(
        uri: '/.well-known/openid-configuration',
        methods: ['GET'],
        name: 'oauth.discovery',
        middleware: ['throttle:ip,60,60'],
    )]
    public function discovery(FluteRequest $request): JsonResponse
    {
        $issuer = rtrim(url('/')->get(), '/');

        return new JsonResponse([
            'issuer' => $issuer,
            'authorization_endpoint' => $issuer . '/oauth/authorize',
            'token_endpoint' => $issuer . '/oauth/token',
            'userinfo_endpoint' => $issuer . '/oauth/userinfo',
            'scopes_supported' => OAuthScopes::all(),
            'response_types_supported' => ['code'],
            'grant_types_supported' => ['authorization_code', 'refresh_token', 'client_credentials'],
            'code_challenge_methods_supported' => ['S256'],
            'token_endpoint_auth_methods_supported' => ['client_secret_post', 'none'],
            'subject_types_supported' => ['public'],
        ]);
    }

    private function enabled(): bool
    {
        return (bool) config('api.oauth.enabled', true);
    }

    private function tokenError(OAuthException $e): JsonResponse
    {
        $json = new JsonResponse($e->toArray(), $e->httpStatus);

        if ($e->error === 'invalid_client') {
            $json->headers->set('WWW-Authenticate', 'Basic realm="oauth"');
        }

        return $json;
    }

    private function authorizeError(FluteRequest $request, OAuthException $e): Response
    {
        // If we can trust the redirect_uri (it validated), bounce the error back
        // per spec; otherwise (bad client/redirect) show it inline.
        $client = \Flute\Core\Database\Entities\OAuthClient::findByClientId((string) $request->input('client_id', ''));
        $redirect = (string) $request->input('redirect_uri', '');

        if ($client && $redirect !== '' && $client->allowsRedirect($redirect)) {
            return new RedirectResponse($this->appendQuery($redirect, [
                'error' => $e->error,
                'error_description' => $e->getMessage(),
                'state' => $request->input('state'),
            ]));
        }

        return new Response('OAuth error: ' . htmlspecialchars($e->error . ' — ' . $e->getMessage(), ENT_QUOTES), 400, [
            'Content-Type' => 'text/html; charset=UTF-8',
        ]);
    }

    /**
     * Renders the consent screen via the theme view flute::pages.oauth-consent; this method only prepares its data.
     *
     * @param array{client: \Flute\Core\Database\Entities\OAuthClient, redirect_uri: string, scopes: list<string>, state: ?string, code_challenge: ?string, code_challenge_method: ?string} $req
     */
    private function renderConsent(array $req): string
    {
        $scopeIcons = [
            OAuthScopes::OPENID => 'sl.linear.login-2',
            OAuthScopes::PROFILE => 'sl.linear.user',
            OAuthScopes::EMAIL => 'sl.linear.letter',
        ];

        $scopes = [];
        foreach ($req['scopes'] as $scope) {
            // `openid` is the sign-in marker, not a grantable permission: hide it from the consent list.
            if ($scope === OAuthScopes::OPENID) {
                continue;
            }

            $titleKey = "auth.oauth.consent.scopes.{$scope}.title";
            $descKey = "auth.oauth.consent.scopes.{$scope}.desc";
            $title = __($titleKey);
            $desc = __($descKey);

            $scopes[] = [
                'icon' => $scopeIcons[$scope] ?? 'sl.linear.check-circle',
                'title' => $title === $titleKey ? ucfirst($scope) : $title,
                'desc' => $desc === $descKey ? OAuthScopes::CATALOGUE[$scope] ?? '' : $desc,
            ];
        }

        $hidden = [
            'client_id' => $req['client']->clientId,
            'redirect_uri' => $req['redirect_uri'],
            'response_type' => 'code',
            'scope' => implode(' ', $req['scopes']),
            'state' => (string) ( $req['state'] ?? '' ),
            'code_challenge' => (string) ( $req['code_challenge'] ?? '' ),
            'code_challenge_method' => (string) ( $req['code_challenge_method'] ?? '' ),
        ];

        return (string) view('flute::pages.oauth-consent', [
            'client' => $req['client'],
            'user' => user()->getCurrentUser(),
            'scopes' => $scopes,
            'hidden' => $hidden,
            'redirectHost' => parse_url($req['redirect_uri'], PHP_URL_HOST) ?: $req['redirect_uri'],
            'authorizeUrl' => $this->appendQuery('/oauth/authorize', $hidden),
        ]);
    }

    /** @param array<string, mixed> $params */
    private function appendQuery(string $uri, array $params): string
    {
        $params = array_filter($params, static fn($v): bool => $v !== null && $v !== '');
        $sep = str_contains($uri, '?') ? '&' : '?';

        return $uri . $sep . http_build_query($params);
    }
}
