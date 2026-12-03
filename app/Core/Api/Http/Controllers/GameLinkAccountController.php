<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Http\Controllers;

use Flute\Core\Api\Exceptions\ApiException;
use Flute\Core\Api\GameLink\LinkAccounts;
use Flute\Core\Api\GameLink\LinkClaims;
use Flute\Core\Api\GameLink\LinkIdentity;
use Flute\Core\Api\GameLink\LinkWallet;
use Flute\Core\Database\Entities\Server;
use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\ConsentRequiredException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Modules\Auth\Wire\LoginFlow;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Router\Middlewares\IdempotencyMiddleware;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Services\TwoFactorService;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\JsonResponse;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

/** GameLink account endpoints and the one-time sign-in page. */
final class GameLinkAccountController extends LinkApiController
{
    public const SESSION_FROM_GAME = 'gamelink.signed_in_from_game';

    private const SESSION_LOGIN = 'gamelink.login';

    #[Route(
        uri: '/api/v1/link/accounts/link',
        methods: ['POST'],
        name: 'api.v1.link.accounts.link',
        middleware: ['link.sign', 'throttle:bearer,60,60'],
    )]
    public function link(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): array {
            $server = $this->linkServer($request);
            $payload = $this->payload($request);
            $claim = app(LinkClaims::class)->claim(
                app(LinkIdentity::class)->parseFor($server, $payload['identity'] ?? null),
                (string) ( $payload['name'] ?? '' ),
                (string) ( $payload['code'] ?? '' ),
                $server,
            );
            $user = User::findByPK($claim->user_id) ?? throw ApiException::linkCodeInvalid();
            $linked = $claim->usedAt !== null;

            // `pending`: the owner confirms on the site; `linked` stays for plugins that predate it.
            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'linked' => $linked,
                'pending' => !$linked,
                'message' => __(
                    $linked ? 'gamelink.game.already_yours' : 'gamelink.game.confirm_on_site',
                    [],
                    $user->locale,
                ),
                'expires_at' => $linked ? null : $claim->expiresAt->format(DATE_ATOM),
                'profile_url' => (string) url(route('profile.show', ['id' => $user->getUrl()])),
            ];
        });
    }

    #[Route(
        uri: '/api/v1/link/accounts/login-url',
        methods: ['POST'],
        name: 'api.v1.link.accounts.login_url',
        middleware: ['link.sign', 'throttle:bearer,60,60'],
    )]
    public function loginUrl(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): array {
            $server = $this->linkServer($request);

            return app(LinkAccounts::class)->loginUrl(
                $this->trustedIdentity($server, $this->payload($request)['identity'] ?? null),
                $server,
            );
        });
    }

    #[Route(uri: '/api/v1/link/balance/charge', methods: ['POST'], name: 'api.v1.link.balance.charge', middleware: [
        'link.sign',
        'throttle:bearer,60,60',
        'link',
        'idempotency',
    ])]
    public function charge(FluteRequest $request): JsonResponse
    {
        return $this->respond(function () use ($request): array {
            $server = $this->linkServer($request);
            if (!$server->getSetting(self::SETTING_ALLOW_CHARGE)) {
                throw ApiException::chargeDisabled();
            }

            if (trim((string) $request->headers->get(IdempotencyMiddleware::HEADER, '')) === '') {
                throw ApiException::badRequest('Idempotency-Key header is required.');
            }

            $payload = $this->payload($request);
            $amount = LinkWallet::parseAmount($payload['amount'] ?? null);
            $user = app(LinkAccounts::class)->userFor($this->trustedIdentity($server, $payload['identity'] ?? null));

            return app(LinkWallet::class)->charge(
                $user ?? throw ApiException::notLinked(),
                $amount,
                (string) ( $payload['reason'] ?? '' ),
                (string) ( $payload['reference'] ?? '' ),
                $server,
            );
        });
    }

    #[Route(uri: '/link/login/{token}', methods: ['GET'], name: 'gamelink.login', where: ['token' => '[0-9a-f]{48}'])]
    public function confirmSignIn(#[\SensitiveParameter] string $token): Response
    {
        $entry = app(LinkAccounts::class)->pendingLogin($token);
        $user = $entry !== null ? User::findByPK($entry['user']) : null;
        if (!$user instanceof User) {
            return $this->expired();
        }

        session()->set(self::SESSION_LOGIN, hash('sha256', $token));
        template()->addNamespace('gamelink', path('app/Core/Api/GameLink/Resources/views'));

        return new Response((string) view('gamelink::login-confirm', ['user' => $user, 'token' => $token]), 200, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
            'X-Robots-Tag' => 'noindex',
        ]);
    }

    #[Route(
        uri: '/link/login/{token}',
        methods: ['POST'],
        name: 'gamelink.login.confirm',
        middleware: ['csrf', 'throttle:ip,20,60'],
        where: ['token' => '[0-9a-f]{48}'],
    )]
    public function signIn(#[\SensitiveParameter] string $token): Response
    {
        $mark = session()->get(self::SESSION_LOGIN);
        session()->remove(self::SESSION_LOGIN);
        $entry = is_string($mark) && hash_equals($mark, hash('sha256', $token))
            ? app(LinkAccounts::class)->consumeLogin($token)
            : null;
        $user = $entry !== null ? User::findByPK($entry['user']) : null;
        $server = $entry !== null ? Server::findByPK($entry['server']) : null;
        if (
            !$user instanceof User
            || LinkAccounts::isStaff($user)
            || !$server?->getSetting(LinkAccounts::SETTING_ALLOW_LOGIN)
        ) {
            return $this->expired();
        }

        try {
            auth()->authenticateById($user->id);
            session()->set(self::SESSION_FROM_GAME, true);
            app(AuditLogService::class)->record(
                'gamelink.login',
                'user',
                $user->id,
                [
                    'server_id' => $entry['server'],
                ],
                $user,
            );
            flash()->add('success', __('auth.login_success'));
        } catch (TwoFactorRequiredException $e) {
            app(TwoFactorService::class)->armPendingChallenge($e->getUser()->id);

            return redirect(route('login'));
        } catch (ConsentRequiredException $e) {
            app(LoginFlow::class)->armConsentChallenge($e->getUser()->id);

            return redirect(route('login'));
        } catch (Throwable $e) {
            logs()->warning('gamelink.login.failed', ['user' => $user->id, 'error' => $e->getMessage()]);
            flash()->add('error', __('gamelink.login.expired'));
        }

        return redirect('/');
    }

    private function expired(): Response
    {
        flash()->add('error', __('gamelink.login.expired'));

        return redirect('/');
    }
}
