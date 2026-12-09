<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Profile\Controllers;

use DateTime;
use DateTimeInterface;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Profile\Events\ProfileRenderEvent;
use Flute\Core\Modules\Profile\Events\ProfileSearchEvent;
use Flute\Core\Modules\Profile\Services\ProfileOverviewService;
use Flute\Core\Modules\Profile\Services\ProfileTabService;
use Flute\Core\Modules\Profile\Support\ProfileTab;
use Flute\Core\Support\BaseController;
use Flute\Core\Support\FluteRequest;
use Flute\Core\Support\UserData;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\Response;

class ProfileIndexController extends BaseController
{
    protected ?string $path;

    protected ?ProfileRenderEvent $event = null;

    public function __construct()
    {
        $tab = request()->input('tab');
        $this->path = is_string($tab) ? $tab : '';
    }

    public function index(FluteRequest $request, string|int $id, ProfileTabService $profileTabService): Response|View
    {
        if ($this->path !== '' && $profileTabService->getTabsByPath($this->path)->count() === 0) {
            return $this->errors()->notFound();
        }
        $user = $this->resolveProfileUser($id);

        if (!$user) {
            return $this->errors()->notFound();
        }

        // The middleware's hidden flag is cached; the account just read is the truth.
        if (!$user->profileOpensForViewer()) {
            return $this->errors()->custom(__('profile.profile_hidden'), 404);
        }

        $this->dispatchEvent($user);

        if ($request->isOnlyHtmx() && $request->input('menu') === 'actions') {
            return response()->make(view('flute::partials.profile.actions-menu', ['user' => $user])->render());
        }

        $lazy = $request->input('cards');
        if ($request->isOnlyHtmx() && is_string($lazy) && $lazy !== '') {
            $overview = app(ProfileOverviewService::class);

            return response()->make(
                view('flute::partials.profile.overview.lazy', [
                    'cards' => $overview->only($user, array_slice(array_unique(explode(',', $lazy)), 0, 64)),
                    'settings' => $overview->settings(),
                    'user' => $user,
                    'skeletons' => max(0, min(3, (int) $request->input('skeletons', 3))),
                ])->render(),
            );
        }

        // A history restore swaps the whole page back in, so it needs the page, not the tab fragment.
        if ($request->isOnlyHtmx() && $this->path !== '' && !$request->htmx()->isHistoryRestoreRequest()) {
            return response()->make($profileTabService->renderTabsByPath($this->path, $user));
        }

        breadcrumb()->add(__('def.home'), (string) url('/'))->add((string) $user->name);

        $tabs = $profileTabService->getTabs($user);

        $profileTabService->cacheTabsForAdmin();

        // A tab this visitor may not open answers as missing instead of quietly showing the first one.
        if (
            $this->path !== ''
            && !$profileTabService->getTabsByPath($this->path)->contains(
                static fn(ProfileTab $tab): bool => $tab->canView($user),
            )
        ) {
            return $this->errors()->notFound();
        }

        if (empty($this->path) && $tabs->count() > 0) {
            $this->path = $tabs[0]['path'];
        }

        $initialTabHtml = '';

        if (!empty($this->path)) {
            $initialTabHtml = $profileTabService->renderTabsByPath($this->path, $user);
        }

        return view('flute::pages.profile.index', [
            'id' => $user->id,
            'user' => $this->event->getUser(),
            'activePath' => $this->path,
            'tabs' => $tabs,
            'last_logged' => $this->getLastLoggedPhrase($this->event->getUser()->last_logged),
            'initialTabHtml' => $initialTabHtml,
            'statusBadges' => $this->statusBadges($user),
        ]);
    }

    /** @return list<\Flute\Core\Players\Values\Badge> */
    private function statusBadges(User $user): array
    {
        $viewer = user();
        $owner = $viewer->isLoggedIn() && $viewer->id === $user->id;
        $staff = $viewer->isLoggedIn() && ( $viewer->can('admin.users.view') || $viewer->can('admin.users') );

        // Kept until the account's data changes ({@see UserData}): one read instead of a query per module.
        return UserData::remember(
            'profile.badges.' . (int) $owner . (int) $staff,
            [(int) $user->id],
            static fn(): array => app(\Flute\Core\Players\PlayerTimeline::class)->badgesForUser($user, $owner, $staff),
        );
    }

    public function mini(string|int $id, ProfileTabService $profileTabService): Response|View
    {
        $user = $this->resolveProfileUser($id);

        if (!$user) {
            return $this->errors()->notFound();
        }

        if (!$user->profileOpensForViewer()) {
            return $this->errors()->forbidden(__('profile.profile_hidden'));
        }

        $this->dispatchEvent($user, 'mini');

        return view('flute::partials.user-card', [
            'id' => $user->id,
            'user' => $this->event->getUser(),
        ]);
    }

    /** Search-event lookups are cached by account id: a URI moves to another account, an id never does. */
    private function resolveProfileUser(string|int $id): ?User
    {
        $stringId = (string) $id;
        $cacheKey = 'profile.search.resolve.' . sha1($stringId);
        $cachedId = filter_var(cache()->get($cacheKey), FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);

        if ($cachedId !== false) {
            $cached = user()->get($cachedId);
            if ($cached !== null) {
                return $cached;
            }

            // A stale id (a deleted account, or a cache shared between databases) must not hide a profile.
            cache()->delete($cacheKey);
        }

        $searchEvent = events()->dispatch(new ProfileSearchEvent($stringId), ProfileSearchEvent::NAME);
        $candidate = $searchEvent->getUser();
        $user = $candidate instanceof User && isset($candidate->id) ? $candidate : $this->getUser($id);

        if ($user !== null) {
            // Written once per lookup: a profile view is a read, and every write here is two files on disk.
            cache()->set($cacheKey, (int) $user->id, 86400);
        }

        return $user;
    }

    protected function getUser(string|int $id): ?User
    {
        return is_int($id) || ctype_digit($id) ? user()->get((int) $id) : user()->getByRoute($id);
    }

    protected function dispatchEvent(User $user, string $type = 'full'): void
    {
        $event = new ProfileRenderEvent($user, $this->path, $type);

        $this->event = events()->dispatch($event, ProfileRenderEvent::NAME);
    }

    /**
     * @param DateTimeInterface $lastLoggedDateTime
     */
    private function getLastLoggedPhrase($lastLoggedDateTime): string
    {
        if (!$lastLoggedDateTime instanceof DateTimeInterface) {
            return __('def.not_online');
        }

        $now = new DateTime();
        $interval = $now->getTimestamp() - $lastLoggedDateTime->getTimestamp();

        if ($interval <= 600) {
            return __('def.online');
        }

        if ($lastLoggedDateTime->getTimestamp() > 0) {
            return \Carbon\Carbon::parse($lastLoggedDateTime)->diffForHumans();
        }

        return __('def.not_online');
    }
}
