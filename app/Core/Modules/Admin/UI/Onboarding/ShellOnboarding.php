<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Onboarding;

use Flute\Admin\UI\Home\Setup\SetupChecklist;
use Flute\Core\Database\Entities\User;
use Flute\Core\Update\Services\UpdateService;

/**
 * View data for the onboarding pieces of the admin shell, rebuilt on every full load and htmx swap.
 */
final class ShellOnboarding
{
    /** @var array<string, array{steps: list<array<string, mixed>>, done: int, total: int, percent: int, next: ?array<string, mixed>}|null> */
    private array $setup = [];

    public function __construct(
        private readonly AnnouncementRegistry $announcements,
        private readonly SetupChecklist $checklist,
    ) {
    }

    /**
     * @param callable(string):bool $can
     * @return array{announce: ?array<string, mixed>, setup: ?array<string, mixed>, update: ?array<string, string>, release: ?string}
     */
    public function build(string $path, callable $can, ?User $user): array
    {
        if ($user === null) {
            return ['announce' => null, 'setup' => null, 'update' => null, 'release' => null];
        }

        $seen = OnboardingState::seen($user);
        $setup = $this->setup($can, $seen);
        $item = $this->announcements->next($path, $can, $seen);
        // While the site is still being set up the welcome is the only window that opens by itself.
        if ($item !== null && $item->routes !== [] && $setup !== null && $setup['next'] !== null) {
            $item = null;
        }
        $release = $this->announcements->releases()[0] ?? null;
        $announce = $item === null ? null : self::announcement($item);
        $next = $setup['next'] ?? null;
        if ($announce !== null && $item->id === CoreAnnouncements::WELCOME && $next !== null) {
            $announce['primary'] = [
                'label' => (string) ( $announce['primary']['label'] ?? 'admin-onboarding.welcome.start' ),
                'href' => (string) ( $next['href'] ?? '' ),
                'surface' => $next['surface'] ?? null,
            ];
        }

        return [
            'announce' => $announce,
            'setup' => $setup,
            'update' => $this->update($can, $seen),
            'release' => $release !== null && self::allowed($can, $release->permission) ? $release->id : null,
        ];
    }

    /**
     * Engine update waiting to install, until hidden for that version.
     *
     * @param callable(string):bool $can
     * @param array<string, int> $seen
     * @return array{version: string, label: string, key: string, notes: string, center: string}|null
     */
    public function update(callable $can, array $seen): ?array
    {
        if (!self::allowed($can, 'admin.boss')) {
            return null;
        }

        try {
            $service = app(UpdateService::class); // @mago-expect analysis:mixed-assignment — untyped container helper
            $updates = $service instanceof UpdateService ? $service->getAvailableUpdates() : [];
            $cms = is_array($updates['cms'] ?? null) ? $updates['cms'] : null;
        } catch (\Throwable) {
            $cms = null;
        }
        $version = is_array($cms) ? trim((string) ( $cms['version'] ?? '' )) : '';

        $key = OnboardingState::updateKey($version);
        if ($version === '' || $key === null || isset($seen[$key])) {
            return null;
        }

        return [
            'version' => $version,
            'label' => (string) preg_replace('/^(\d+\.\d+)\.0$/', '$1', $version),
            'key' => $key,
            'notes' => (string) url('/admin/update') . '#whats-new',
            'center' => (string) url('/admin/update'),
        ];
    }

    /**
     * Steps with live state; null when hidden, when there is nothing for this
     * actor, or once the finished state was acknowledged.
     *
     * @param callable(string):bool $can
     * @param array<string, int> $seen
     * @return array{steps: list<array<string, mixed>>, done: int, total: int, percent: int, next: ?array<string, mixed>}|null
     */
    public function setup(callable $can, array $seen): ?array
    {
        if (isset($seen[OnboardingState::SETUP_DONE]) || $this->checklist->isDismissed()) {
            return null;
        }

        // The home page and the dock of the same answer ask alike: the steps probe data once.
        $key = ( user()->getCurrentUser()->id ?? 0 ) . ':' . md5(serialize($seen));
        if (!array_key_exists($key, $this->setup)) {
            $this->setup[$key] = $this->buildSetup($can, $seen);
        }

        return $this->setup[$key];
    }

    /**
     * @param callable(string):bool $can
     * @param array<string, int> $seen
     * @return array{steps: list<array<string, mixed>>, done: int, total: int, percent: int, next: ?array<string, mixed>}|null
     */
    private function buildSetup(callable $can, array $seen): ?array
    {
        $steps = [];
        foreach ($this->checklist->evaluate($can) as $row) {
            $step = $row['step'];
            if (isset($seen['setup.skip.' . $step->key])) {
                continue;
            }
            $surface = str_starts_with($step->href, 'surface:') ? substr($step->href, 8) : null;
            $steps[] = [
                'key' => $step->key,
                'title' => $step->title,
                'desc' => $step->description,
                'minutes' => $step->minutes,
                'href' => $surface === null ? (string) url($step->href) : null,
                'surface' => $surface,
                'docs' => $step->docs !== null ? Docs::url($step->docs) : null,
                'done' => $row['done'],
            ];
        }

        return $steps === [] ? null : self::progress($steps);
    }

    /**
     * @param list<array<string, mixed>> $steps
     * @return array{steps: list<array<string, mixed>>, done: int, total: int, percent: int, next: ?array<string, mixed>}
     */
    public static function progress(array $steps): array
    {
        $done = count(array_filter($steps, static fn(array $s): bool => !empty($s['done'])));
        $next = null;
        foreach ($steps as $s) {
            if (empty($s['done'])) {
                $next = $s;

                break;
            }
        }

        return [
            'steps' => $steps,
            'done' => $done,
            'total' => count($steps),
            'percent' => $steps === [] ? 100 : (int) floor(( $done / count($steps) ) * 100),
            'next' => $next,
        ];
    }

    /** @param callable(string):bool $can */
    private static function allowed(callable $can, string $permission): bool
    {
        try {
            return $can($permission);
        } catch (\Throwable) {
            return false;
        }
    }

    /** @return array<string, mixed> view data for `admin-ui::shell.partials.announce` */
    public static function announcement(Announcement $item): array
    {
        $slides = [];
        foreach ($item->slides as $slide) {
            $image = $slide['image'] ?? '';
            $slides[] = [
                'title' => $slide['title'],
                'text' => $slide['text'],
                'shader' => $slide['shader'] ?? 'warp',
                'tone' => $slide['tone'] ?? 'accent',
                'features' => $slide['features'] ?? [],
                'scenes' => $slide['scenes'] ?? [],
                'image' => $image !== '' && is_file(public_path($image . '.webp'))
                    ? [
                        'webp' => asset($image . '.webp'),
                        'avif' => is_file(public_path($image . '.avif')) ? asset($image . '.avif') : null,
                    ]
                    : null,
            ];
        }

        return [
            'id' => $item->id,
            'layout' => $item->layout,
            'pageIntro' => $item->routes !== [],
            'slides' => $slides,
            'primary' => $item->primary,
            'secondary' => $item->secondary,
        ];
    }
}
