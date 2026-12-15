<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Controllers;

use Cycle\Database\Exception\StatementException\ConstrainException;
use Flute\Core\Authorization\ElevationService;
use Flute\Core\Exceptions\ConsentRequiredException;
use Flute\Core\Exceptions\NeedRegistrationException;
use Flute\Core\Exceptions\SocialBindException;
use Flute\Core\Exceptions\SocialNotFoundException;
use Flute\Core\Exceptions\TwoFactorRequiredException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Http\CspNonce;
use Flute\Core\Modules\Auth\Events\SocialLoggedInEvent;
use Flute\Core\Modules\Auth\Services\SocialService;
use Flute\Core\Modules\Auth\Wire\LoginFlow;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Router\Middlewares\BanCheckMiddleware;
use Flute\Core\Services\AuditLogService;
use Flute\Core\Services\TwoFactorService;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Hybridauth\Exception\AuthorizationDeniedException;
use Hybridauth\Exception\ExceptionInterface as HybridauthException;
use Symfony\Component\HttpFoundation\RedirectResponse;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Throwable;

class SocialAuthController extends BaseController
{
    // GET route initiates the OAuth redirect flow for both login and account
    // binding. CSRF protection is provided by the OAuth state parameter
    // validated during the callback.
    #[Get('/social/{provider}', name: 'auth.social', middleware: 'ban.check:' . BanCheckMiddleware::SIGN_IN)]
    public function redirectToProvider(FluteRequest $request, string $provider): Response
    {
        try {
            if (user()->isLoggedIn() && $this->confirmsLogin($provider)) {
                return $this->confirmLogin($provider);
            }

            if (user()->isLoggedIn()) {
                social()->bindSocialNetwork(user()->getCurrentUser(), ucfirst($provider));

                flash()->add('success', __('auth.errors.social_binded'));

                return $this->popupSuccess(redirect('/profile/settings?tab=social')->getTargetUrl());
            }

            $user = social()->authenticateWithRegister(ucfirst($provider));

            auth()->authenticateById($user->id, config('auth.remember_me'), true);

            events()->dispatch(new SocialLoggedInEvent($user), SocialLoggedInEvent::NAME);

            // Native-app handoff: when this login was started via the API deep-link
            // entry (/api/v1/auth/social/{provider}/start), hand the app a one-time
            // code at its own return URL instead of the browser popup close.
            $bridge = app(\Flute\Core\Api\Auth\SocialLoginBridge::class);
            if (( $apiReturn = $bridge->consumeReturn() ) !== null) {
                $sep = str_contains($apiReturn, '?') ? '&' : '?';

                return new \Symfony\Component\HttpFoundation\RedirectResponse(
                    $apiReturn . $sep . 'code=' . urlencode($bridge->issueCode($user)),
                );
            }

            flash()->add('success', __('auth.login_success'));

            return $this->popupSuccess(redirect('/')->getTargetUrl());
        } catch (TwoFactorRequiredException $e) {
            // Identity is proven by the provider, the second factor is not. Park the
            // user on the login page's 2FA step instead of establishing a session.
            app(TwoFactorService::class)->armPendingChallenge($e->getUser()->id, true);

            return $this->popupGoTo((string) url(route('login')));
        } catch (ConsentRequiredException $e) {
            app(LoginFlow::class)->armConsentChallenge($e->getUser()->id, (bool) config('auth.remember_me'), true);

            return $this->popupGoTo((string) url(route('login')));
        } catch (NeedRegistrationException $e) {
            $profile = $e->getProfile();
            $socialNetwork = $e->getSocialNetwork();

            $payload = json_encode([
                'identifier' => $profile->identifier,
                'displayName' => $profile->displayName,
                // The supplement step trusts this address as confirmed, so only one the provider vouched for goes in.
                'email' => $profile->emailVerified ?: null,
                'photoURL' => $profile->photoURL,
                'profileURL' => $profile->profileURL,
                'social_id' => $socialNetwork->id,
                'provider_key' => $socialNetwork->key,
                'issued_at' => time(),
            ]);

            session()->set('social_supplement', encrypt()->encrypt($payload));

            return $this->popupGoTo(url('/social/supplement')->get());
        } catch (AccessDeniedHttpException $e) {
            return $this->errors()->forbidden($e->getMessage());
        } catch (UserNotFoundException $e) {
            return $this->socialError(__('auth.errors.user_not_found'), $request);
        } catch (SocialNotFoundException $e) {
            return $this->socialError(__('auth.errors.social_not_found'), $request);
        } catch (SocialBindException $e) {
            return $this->socialError($e->getMessage(), $request);
        } catch (AuthorizationDeniedException) {
            // The user cancelled on the provider's page: nothing failed, so no error and no log.
            $back = user()->isLoggedIn() ? '/profile/settings?tab=social' : route('login');

            return $this->popupGoTo((string) url($back));
        } catch (HybridauthException $e) {
            // Past a cancel, whatever the provider layer throws is the site's setup: missing app keys, a refused
            // request, a provider the server cannot reach.
            logs()->warning($e->getMessage());

            return $this->socialError(SocialService::refusalMessage($e), $request);
        } catch (ConstrainException $e) {
            // The account could not be saved: the site's data is at fault, not the visitor.
            logs()->error($e);

            return $this->socialError(SocialService::refusalMessage($e), $request);
        } catch (Throwable $e) {
            logs()->error($e);

            if (is_debug()) {
                throw $e;
            }

            return $this->socialError(__('auth.errors.unknown'), $request);
        }
    }

    /** Whether this visit continues a login confirmation started at `/reauth/social/{provider}`. */
    private function confirmsLogin(string $provider): bool
    {
        $pending = session()->get(ElevationService::SOCIAL_REAUTH_KEY);

        return (
            is_array($pending)
            && strcasecmp((string) ( $pending['provider'] ?? '' ), $provider) === 0
            && ( time() - (int) ( $pending['at'] ?? 0 ) ) < ElevationService::SOCIAL_REAUTH_TTL
        );
    }

    /**
     * The signed-in user proved the identity the account was made with: the confirmation window opens and the
     * visit returns to where it was asked. Any other identity opens nothing.
     */
    private function confirmLogin(string $provider): Response
    {
        $pending = (array) session()->get(ElevationService::SOCIAL_REAUTH_KEY);
        $user = user()->getCurrentUser();

        try {
            $link = social()->signedInLink(ucfirst($provider));
        } catch (Throwable $e) {
            session()->remove(ElevationService::SOCIAL_REAUTH_KEY);

            throw $e;
        }

        session()->remove(ElevationService::SOCIAL_REAUTH_KEY);

        if ($link === null || $link->user->id !== $user->id) {
            return $this->socialError(__('auth.reauth.social_mismatch'));
        }

        $elevation = app(ElevationService::class);
        $elevation->rememberSocialSignIn($user->id, !$link->linkedSignedIn());
        $elevation->grantAfterSocialSignIn();

        if ($elevation->isElevated()) {
            app(AuditLogService::class)->record(
                'auth.step_up',
                'user',
                $user->id,
                [
                    'until' => $elevation->elevatedUntil(),
                    'via' => 'social:' . $link->socialNetwork->key,
                ],
                $user,
            );
        }

        return $this->popupGoTo((string) url((string) ( $pending['next'] ?? '/' )));
    }

    /**
     * A provider in form_post mode (Apple) answers with a cross-site POST. It carries no SameSite=Lax
     * session cookie, so no OAuth state: turn it into a top-level GET, which does. Nothing here may
     * touch the session, or this response would set a fresh cookie over the real one.
     */
    #[Post('/social/{provider}', name: 'auth.social.form_post', withoutMiddleware: ['csrf'])]
    #[Post('/profile/social/bind/{provider}', name: 'profile.social.bind.form_post', withoutMiddleware: ['csrf'])]
    public function relayFormPost(FluteRequest $request): Response
    {
        $fields = array_filter(
            array_intersect_key($request->request->all(), array_flip(['code', 'state', 'error', 'user'])),
            is_string(...),
        );

        // Like the other popup answers: a stricter policy on any hop would cut the popup off from its opener.
        return new RedirectResponse(strtok($request->getRequestUri(), '?') . '?' . http_build_query($fields), 303, [
            'Cross-Origin-Opener-Policy' => 'unsafe-none',
        ]);
    }

    private function popupSuccess(string $fallbackUrl): Response
    {
        return response()->make(
            '<script'
            . CspNonce::attribute()
            . ">if (window.opener) { window.opener.postMessage('authorization_success', "
            . json_encode($this->getSiteOrigin())
            . '); window.close(); } else { window.location = '
            . json_encode($fallbackUrl)
            . '; }</script>',
            200,
            ['Cross-Origin-Opener-Policy' => 'unsafe-none'],
        );
    }

    private function popupGoTo(string $url): Response
    {
        $urlJs = json_encode($url);

        return response()->make(
            '<script'
            . CspNonce::attribute()
            . '>if (window.opener) { window.opener.location = '
            . $urlJs
            . '; window.close(); } else { window.location = '
            . $urlJs
            . '; }</script>',
            200,
            ['Cross-Origin-Opener-Policy' => 'unsafe-none'],
        );
    }

    protected function socialError(string $error, ?FluteRequest $request = null): Response
    {
        $redirectUrl = redirect('/')->getTargetUrl();
        $origin = json_encode($this->getSiteOrigin());

        $errorJs = json_encode($error);
        $redirectUrlJs = json_encode($redirectUrl);

        return response()->make(
            '<script'
            . CspNonce::attribute()
            . ">if (window.opener) { window.opener.postMessage('authorization_error:' + "
            . $errorJs
            . ', '
            . $origin
            . '); window.close(); } else { alert('
            . $errorJs
            . '); window.location = '
            . $redirectUrlJs
            . '; }</script>',
            200,
            ['Cross-Origin-Opener-Policy' => 'unsafe-none'],
        );
    }

    private function getSiteOrigin(): string
    {
        $url = config('app.url');
        if (is_string($url) && $url !== '') {
            $parsed = parse_url($url);
            if (!is_array($parsed)) {
                return request()->getSchemeAndHttpHost();
            }

            $scheme = strtolower($parsed['scheme'] ?? '');
            $host = $parsed['host'] ?? '';

            if ($host !== '' && in_array($scheme, ['http', 'https'], true)) {
                // An origin keeps its port: postMessage to `http://host` never reaches `http://host:8080`.
                return $scheme . '://' . $host . ( isset($parsed['port']) ? ':' . $parsed['port'] : '' );
            }
        }

        $origin = request()->getSchemeAndHttpHost();
        if ($origin !== '') {
            return $origin;
        }

        $host = $_SERVER['HTTP_HOST'] ?? $_SERVER['SERVER_NAME'] ?? 'localhost';
        $host = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', $host) ?: 'localhost';

        $https = $_SERVER['HTTPS'] ?? '';
        $serverPort = $_SERVER['SERVER_PORT'] ?? null;
        $scheme = $https !== '' && $https !== 'off' || $serverPort === '443' ? 'https' : 'http';

        return $scheme . '://' . $host;
    }
}
