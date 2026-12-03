<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Controllers;

use Flute\Admin\Packages\User\Support\UserAuditRecorder;
use Flute\Core\Api\Auth\PersonalAccessTokenService;
use Flute\Core\Modules\Auth\Services\SessionDeviceService;
use Flute\Core\Modules\Profile\Tabs\Index\Cards\DevicesCard;
use Flute\Core\Router\Annotations\Post;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Symfony\Component\HttpFoundation\Response;

/**
 * Identity is always the signed-in user; the device id is checked in the service.
 */
class ProfileSessionsController extends BaseController
{
    public function __construct(
        private readonly SessionDeviceService $sessions,
    ) {
    }

    #[Post(
        uri: '/profile/sessions/{device}/end',
        name: 'profile.sessions.end',
        middleware: ['auth', 'csrf'],
        where: ['device' => '\d+'],
    )]
    public function end(FluteRequest $request, int $device): Response
    {
        $user = user()->getCurrentUser();

        if ($device === $this->sessions->currentDeviceId()) {
            return $this->error(__('profile.overview.devices_section.cant_end_current'), 422);
        }

        if (!$this->sessions->revoke($user, $device)) {
            return $this->error(__('profile.overview.devices_section.not_found'), 404);
        }

        ( new UserAuditRecorder() )->record('auth.session_terminated', $user, ['device_id' => $device]);
        $this->toast(__('profile.overview.devices_section.ended'), 'success');

        return $this->list();
    }

    #[Post(uri: '/profile/sessions/end-others', name: 'profile.sessions.end_others', middleware: ['auth', 'csrf'])]
    public function endOthers(FluteRequest $request): Response
    {
        $user = user()->getCurrentUser();
        $count = $this->sessions->revokeOthers($user);

        ( new UserAuditRecorder() )->record('auth.sessions_cleared', $user, ['count' => $count]);
        $this->toast(__('profile.overview.devices_section.ended_others', [':count' => $count]), 'success');

        return $this->list();
    }

    #[Post(
        uri: '/profile/tokens/{token}/revoke',
        name: 'profile.tokens.revoke',
        middleware: ['auth', 'csrf'],
        where: ['token' => '\d+'],
    )]
    public function revokeToken(FluteRequest $request, int $token): Response
    {
        $user = user()->getCurrentUser();

        if (!app(PersonalAccessTokenService::class)->revoke($user, $token)) {
            return $this->error(__('profile.overview.devices_section.token_not_found'), 404);
        }

        ( new UserAuditRecorder() )->record('auth.token_revoked', $user, ['token_id' => $token]);
        $this->toast(__('profile.overview.devices_section.token_revoked'), 'success');

        return $this->list();
    }

    private function list(): Response
    {
        $user = user()->getCurrentUser();
        $user->userDevices = \Flute\Core\Database\Entities\UserDevice::query()->where('user_id', $user->id)->fetchAll();

        return response()->make(( new DevicesCard() )->getContent($user));
    }
}
