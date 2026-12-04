<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Controllers;

use Flute\Core\Exceptions\SocialBindException;
use Flute\Core\Exceptions\SocialNotFoundException;
use Flute\Core\Exceptions\UserNotFoundException;
use Flute\Core\Http\CspNonce;
use Flute\Core\Modules\Auth\Services\SocialService;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\LocalReturn;
use Hybridauth\Exception\AuthorizationDeniedException;
use Hybridauth\Exception\HttpRequestFailedException;
use Hybridauth\Exception\InvalidAuthorizationCodeException;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

#[Route('/profile/social/')]
#[Middleware(['auth', 'site_mode:profile'])]
class ProfileSocialBindController extends BaseController
{
    #[Get('bind/{provider}', name: 'profile.social.bind')]
    public function bindSocial(FluteRequest $fluteRequest, string $provider): Response
    {
        // A page that links straight here (to grant a scope again) is returned to, as from the settings.
        LocalReturn::remember($fluteRequest->input('return'));

        try {
            social()->bindSocialNetwork(user()->getCurrentUser(), ucfirst($provider));

            return $this->socialSuccess();
        } catch (UserNotFoundException $e) {
            return $this->socialError(__('auth.errors.user_not_found'));
        } catch (SocialNotFoundException $e) {
            return $this->socialError(__('auth.errors.social_not_found'));
        } catch (SocialBindException $e) {
            return $this->socialError($e->getMessage());
        } catch (AuthorizationDeniedException) {
            // The user cancelled on the provider's page: close the window, there is nothing to report.
            $back = json_encode(
                redirect('/profile/settings?tab=social')->getTargetUrl(),
                JSON_UNESCAPED_SLASHES | JSON_HEX_TAG,
            );

            return response()->make(
                '<script'
                . CspNonce::attribute()
                . '>if (window.opener) { window.close(); } else { window.location = '
                . $back
                . '; }</script>',
                200,
                ['Cross-Origin-Opener-Policy' => 'unsafe-none'],
            );
        } catch (InvalidAuthorizationCodeException|HttpRequestFailedException $e) {
            logs()->warning($e->getMessage());

            return $this->socialError(SocialService::refusalMessage($e));
        } catch (Throwable $e) {
            logs()->error($e);

            if (is_debug()) {
                throw $e;
            }

            return $this->socialError(__('auth.errors.unknown'));
        }
    }

    protected function socialError(string $error): Response
    {
        $redirectUrl = redirect('/profile/settings?tab=social')->getTargetUrl();
        $errorJs = json_encode($error, JSON_UNESCAPED_UNICODE);
        $redirectUrlJs = json_encode($redirectUrl, JSON_UNESCAPED_SLASHES);
        $origin = json_encode(request()->getSchemeAndHttpHost());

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

    protected function socialSuccess(): Response
    {
        $back = LocalReturn::pull();
        $redirectUrl = redirect($back ?? '/profile/settings?tab=social')->getTargetUrl();
        $redirectUrlJs = json_encode($redirectUrl, JSON_UNESCAPED_SLASHES | JSON_HEX_TAG);
        $origin = json_encode(request()->getSchemeAndHttpHost());

        if ($back !== null) {
            // The page that sent the visitor here asked to be returned to: the opener goes there too.
            return response()->make(
                '<script'
                . CspNonce::attribute()
                . '>if (window.opener) { window.opener.location = '
                . $redirectUrlJs
                . '; window.close(); } else { window.location = '
                . $redirectUrlJs
                . '; }</script>',
                200,
                ['Cross-Origin-Opener-Policy' => 'unsafe-none'],
            );
        }

        return response()->make(
            '<script'
            . CspNonce::attribute()
            . ">if (window.opener) { window.opener.postMessage('authorization_success', "
            . $origin
            . '); window.close(); } else { window.location = '
            . $redirectUrlJs
            . '; }</script>',
            200,
            ['Cross-Origin-Opener-Policy' => 'unsafe-none'],
        );
    }
}
