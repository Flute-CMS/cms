<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Wire;

use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Action\ActionUnauthorizedException;
use Flute\Admin\UI\PageContext;
use Flute\Core\Modules\Auth\Events\LoginFormRenderingEvent;
use Flute\Core\Modules\Auth\Middlewares\StandardAuthMiddleware;
use Flute\Core\Wire\Contracts\SignInSurface;

/**
 * Public login wire surface: actions `login`, `verifyTwoFactor`, `cancelTwoFactor`,
 * `acceptConsent`, `cancelConsent` via {@see LoginFlow}. Guest-only authorize(); registered unconditionally in
 * {@see \Flute\Core\Modules\Auth\Providers\AuthWireProvider}. CSRF/throttle via web on /wire.
 */
final class LoginWireSurface implements SignInSurface
{
    public const ID = 'auth.login';

    public function __construct(
        private readonly LoginFlow $flow,
    ) {
    }

    public function id(): string
    {
        return self::ID;
    }

    public function authorize(PageContext $context): bool
    {
        if (!function_exists('user')) {
            return true;
        }

        return !user()->isLoggedIn();
    }

    public function actions(PageContext $context): ActionRegistry
    {
        return (new ActionRegistry())
            ->register(ActionDescriptor::make('login')->handler(function (PageContext $ctx): ActionResult {
                // Password login is off (only_social with providers / auth disabled):
                // the hidden form must not stay reachable through POST /wire.
                // The 2FA step stays open — social logins land on it too.
                if (!StandardAuthMiddleware::standardAuthAllowed()) {
                    throw new ActionUnauthorizedException('login');
                }

                return $this->flow->login($ctx);
            }))
            ->register(ActionDescriptor::make('verifyTwoFactor')->handler(
                fn(PageContext $ctx) => $this->flow->verifyTwoFactor($ctx),
            ))
            ->register(ActionDescriptor::make('cancelTwoFactor')->handler(
                fn(PageContext $ctx) => $this->flow->cancelTwoFactor($ctx),
            ))
            ->register(ActionDescriptor::make('acceptConsent')->handler(
                fn(PageContext $ctx) => $this->flow->acceptConsent($ctx),
            ))
            ->register(ActionDescriptor::make('cancelConsent')->handler(
                fn(PageContext $ctx) => $this->flow->cancelConsent($ctx),
            ));
    }

    /**
     * Re-render the login fragment. Only the `form` fragment is addressable;
     * the consent / 2FA / credentials step is decided by the SESSION (never the client),
     * so a re-fetch always reflects the trusted server state.
     */
    public function renderFragment(string $fragmentId, PageContext $context): ?string
    {
        if ($fragmentId !== 'form') {
            return null;
        }

        // Drawn by the core, not the theme: the step must exist under any theme.
        if ($this->flow->isConsentPending() && function_exists('view')) {
            return view('ui::partials.legal.consent-step', [
                'documents' => $this->flow->pendingConsentDocuments(),
            ])->render();
        }

        $showTwoFactor = $this->flow->isTwoFactorPending();

        $formEvent = new LoginFormRenderingEvent([
            'loginOrEmail' => (string) $context->input('loginOrEmail', ''),
        ]);

        if (function_exists('events')) {
            events()->dispatch($formEvent, LoginFormRenderingEvent::NAME);
        }

        if (!function_exists('view')) {
            return null;
        }

        return view('flute::components.auth.login-native', [
            'native' => true,
            'showTwoFactor' => $showTwoFactor,
            'formEvent' => $formEvent,
            'loginOrEmail' => '',
            'password' => '',
            'rememberMe' => null,
            'twoFactorCode' => null,
        ])->render();
    }
}
