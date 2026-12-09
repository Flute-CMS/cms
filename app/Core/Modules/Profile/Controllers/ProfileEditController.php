<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Controllers;

use Flute\Core\Modules\Profile\Services\ProfileEditTabService;
use Flute\Core\Modules\Profile\Wire\UserSettingsSurface;
use Flute\Core\Router\Annotations\Get;
use Flute\Core\Router\Annotations\Middleware;
use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\LocalReturn;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

#[Route('/profile/')]
#[Middleware(['auth', 'site_mode:profile'])]
class ProfileEditController extends BaseController
{
    public function __construct()
    {
        page()->disablePageEditor();
    }

    /**
     * User settings live in a modal ("user-settings-modal"), not a standalone page.
     */
    #[Get('settings', name: 'profile.settings')]
    public function index(
        FluteRequest $request,
        ProfileEditTabService $profileTabService,
        UserSettingsSurface $sections,
    ): Response|View {
        $user = user()->getCurrentUser();
        // `return`: a page of this site to go back to once a social account is linked from here.
        LocalReturn::remember(request()->input('return'));

        $tab = request()->input('tab');
        $path = is_string($tab) && $tab !== '' ? $tab : null;
        // The words a person types for the money tab lead to it.
        $path = in_array($path, ['balance', 'finance'], true) ? 'payments' : $path;

        $isModalRequest = $request->isOnlyHtmx() && !request()->htmx()->isBoosted();

        if (!$isModalRequest) {
            $target = url(route('profile.show', ['id' => $user->getUrl()]))->addParams([
                'openSettings' => $path ?? 'full',
            ]);

            return redirect((string) $target);
        }

        if ($path !== null) {
            abort_unless($profileTabService->getTabsByPath($path)->count() !== 0, 404);

            return view('flute::partials.profile-tabs.settings-card', [
                'user' => $user,
                'activePath' => $path,
                'activeTab' => $profileTabService->getTabsByPath($path),
                'activeTabContent' =>
                    $profileTabService->renderTabsByPath($path, $user) . $sections->render($path, $user),
            ]);
        }

        $tabs = $profileTabService->getTabs($user);
        $firstPath = $tabs->first()['path'] ?? 'main';

        return view('flute::pages.profile.settings-modal', [
            'user' => $user,
            'tabs' => $tabs,
            'activePath' => $firstPath,
            'activeTab' => $profileTabService->getTabsByPath($firstPath),
            'activeTabContent' =>
                $profileTabService->renderTabsByPath($firstPath, $user) . $sections->render($firstPath, $user),
        ]);
    }

    /**
     * Lazy-loaded inner panels of the "Finance" tab (balance history / payments).
     * Returns just the yoyo island so each sub-tab fetches on demand with a skeleton.
     */
    #[Get('settings/finance/{panel}')]
    public function financePanel(FluteRequest $request, string $panel): Response|View
    {
        abort_unless(in_array($panel, ['balance', 'payments'], true), 404);

        // A sub-tab opened in a new tab of the browser: the finance tab of the settings, on the profile.
        if (!$request->isOnlyHtmx()) {
            return redirect((string) url(route('profile.show', [
                'id' => user()->getCurrentUser()->getUrl(),
            ]))->addParams([
                'openSettings' => 'payments',
            ]));
        }

        return view('flute::partials.profile-tabs.edit.finance-panel', [
            'user' => user()->getCurrentUser(),
            'panel' => $panel,
        ]);
    }
}
