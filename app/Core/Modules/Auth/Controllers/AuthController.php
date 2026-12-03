<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Auth\Controllers;

use Flute\Core\Exceptions\AccountNotVerifiedException;
use Flute\Core\Modules\Auth\Services\AuthenticationService;
use Flute\Core\Modules\Auth\Wire\LoginFlow;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;
use Throwable;

class AuthController extends BaseController
{
    // getLogin/getRegister stay registered programmatically in
    // AuthServiceProvider (config('app.auth_enabled') gate) — a route that
    // must not exist at all when the flag is off can't be expressed as a
    // static #[Route] attribute without changing 404 behaviour.
    public function getLogin(FluteRequest $request): Response|string
    {
        breadcrumb()->add(transConfig('app.name'), (string) url('/'))->add(__('auth.header.login'));

        // A parked second factor or consent step is finished on this page, not at the provider again.
        $flow = app(LoginFlow::class);
        $stepParked = $flow->isConsentPending() || $flow->isTwoFactorPending();

        if (!$stepParked && config('auth.only_social', false)) {
            $providers = social()->getAll();

            if (sizeof($providers) === 1) {
                $key = array_key_first($providers);

                return redirect((string) url("social/{$key}"));
            }
        }

        return view('flute::pages.login', [
            'social' => social()->toDisplay(),
        ])->fragmentIf($request->isOnlyHtmx() && config('auth.only_modal'), 'auth-card');
    }

    public function getRegister(FluteRequest $request): string
    {
        breadcrumb()->add(transConfig('app.name'), (string) url('/'))->add(__('auth.header.register'));

        return view('flute::pages.register', [
            'social' => social()->toDisplay(),
        ])->fragmentIf($request->isOnlyHtmx() && config('auth.only_modal'), 'register-card');
    }

    #[Post('/logout', middleware: ['auth', 'csrf'], withoutMiddleware: 'ban.check')]
    public function logout(FluteRequest $request): Response
    {
        try {
            auth()->logout();

            social()->clearAuthData();

            flash()->success(__('auth.logout_success'));

            // Honour an explicit same-site redirect (e.g. "switch account" on the
            // OAuth consent screen). Only local, absolute paths — never an open
            // redirect to another host. Browsers read `\` as `/` and drop tab/CR/LF,
            // so `/\evil.com` or `/<TAB>/evil.com` would still leave the site.
            $to = (string) $request->input('redirect', '');
            if (preg_match('#^/(?!/)[^\\\\\x00-\x1F\x7F]*$#', $to) === 1) {
                return response()->redirect($to);
            }

            return response()->redirect('/');
        } catch (Throwable $e) {
            logs()->error($e);
            $message = is_debug() ? $e->getMessage() : __('def.unknown_error');

            return response()->error(500, $message);
        }
    }

    #[Get('/confirm/{token}')]
    public function getConfirmation(FluteRequest $request, string $token): Response
    {
        try {
            auth()->verify($token);
            flash()->add('success', __('auth.confirmation.success'));

            return response()->redirect('/');
        } catch (AccountNotVerifiedException $e) {
            return response()->error(404, __('auth.confirmation.verify_old'));
        } catch (Throwable $e) {
            return response()->error(404, __('auth.confirmation.verify_old'));
        }
    }

    #[Get('/confirm-email/{token}')]
    public function confirmEmailChange(FluteRequest $request, string $token): Response
    {
        try {
            app(AuthenticationService::class)->confirmEmailChange($token);
        } catch (Throwable) {
            return response()->error(404, __('auth.confirmation.verify_old'));
        }

        flash()->add('success', __('profile.edit.main.basic_information.email_changed_success'));

        return response()->redirect('/');
    }

    #[Get('api/auth/check', name: 'api.auth.check')]
    public function authCheck(): Response
    {
        return response()->make('', Response::HTTP_NO_CONTENT);
    }
}
