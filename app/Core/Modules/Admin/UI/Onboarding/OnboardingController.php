<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Onboarding;

use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Core\Database\Entities\User;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Symfony\Component\HttpFoundation\Response;

final class OnboardingController extends BaseController
{
    #[Route(
        uri: '/admin/onboarding/seen',
        methods: ['POST'],
        name: 'admin.onboarding.seen',
        middleware: ['can:admin', 'csrf'],
    )]
    public function seen(AnnouncementRegistry $announcements, SetupChecklist $checklist): Response
    {
        $key = (string) request()->input('key', '');
        $user = user()->getCurrentUser();
        $step = str_starts_with($key, 'setup.skip.') ? substr($key, 11) : null;

        // Only known keys: the map must not grow with whatever a client posts.
        $known = $step !== null
            ? isset($checklist->all()[$step]) && OnboardingState::skipKey($step) === $key
            : OnboardingState::isKnown($key, $announcements);
        if (!$user instanceof User || !$known) {
            return $this->respondWithError(__('def.unknown_error'), 422);
        }

        if (str_starts_with($key, 'hint.') && count(OnboardingState::seen($user)) >= OnboardingState::HINT_LIMIT) {
            return $this->respondWithError(__('def.unknown_error'), 422);
        }

        OnboardingState::mark($user, $key);

        // Release notes are for an admin who knew the panel before the update, not for one who has just been welcomed.
        $release = $key === CoreAnnouncements::WELCOME ? $announcements->releases()[0] ?? null : null;
        if ($release !== null) {
            OnboardingState::mark($user, $release->id);
        }

        return $this->json(['ok' => true]);
    }

    #[Route(
        uri: '/admin/onboarding/replay',
        methods: ['POST'],
        name: 'admin.onboarding.replay',
        middleware: ['can:admin', 'csrf'],
    )]
    public function replay(AnnouncementRegistry $announcements): Response
    {
        $user = user()->getCurrentUser();
        if (!$user instanceof User) {
            return $this->respondWithError(__('def.unknown_error'), 422);
        }

        OnboardingState::forget(
            $user,
            static fn(string $key): bool => (
                str_starts_with($key, 'hint.')
                || str_starts_with($key, 'setup.skip.')
                || ( $announcements->get($key)->routes ?? [] ) !== []
            ),
        );

        return $this->json(['ok' => true]);
    }

    #[Route(
        uri: '/admin/onboarding/announcement',
        methods: ['GET'],
        name: 'admin.onboarding.announcement',
        middleware: ['can:admin'],
    )]
    public function announcement(AnnouncementRegistry $announcements): Response
    {
        $item = $announcements->get((string) request()->input('id', ''));
        if ($item === null || !user()->can($item->permission)) {
            return $this->respondWithError(__('def.not_found'), 404);
        }

        return response()->view('admin-ui::shell.partials.announce', [
            'announce' => ShellOnboarding::announcement($item),
        ]);
    }

    /** The setup dock as it stands now: a save on the page moves the progress without a reload. */
    #[Route(uri: '/admin/onboarding/dock', methods: ['GET'], name: 'admin.onboarding.dock', middleware: ['can:admin'])]
    public function dock(ShellOnboarding $onboarding): Response
    {
        $can = static fn(string $cap): bool => user()->can($cap);
        $seen = OnboardingState::seen(user()->getCurrentUser());

        return response()->view('admin-ui::shell.partials.setup-dock', [
            'setup' => $onboarding->setup($can, $seen),
            'update' => $onboarding->update($can, $seen),
        ]);
    }

    #[Route(
        uri: '/admin/onboarding/setup/hide',
        methods: ['POST'],
        name: 'admin.onboarding.setup.hide',
        middleware: ['can:admin', 'csrf'],
    )]
    public function hideSetup(SetupChecklist $checklist): Response
    {
        // The owner hides the checklist for the whole panel; anyone else only for themselves.
        $user = user()->getCurrentUser();
        if (user()->can('admin.boss')) {
            $checklist->dismiss();
        } elseif ($user instanceof User) {
            OnboardingState::mark($user, OnboardingState::SETUP_DONE);
        }

        return $this->json(['ok' => true]);
    }
}
