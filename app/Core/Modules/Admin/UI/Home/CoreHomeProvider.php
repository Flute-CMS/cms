<?php

declare(strict_types = 1);

namespace Flute\Admin\UI\Home;

use Carbon\Carbon;
use Flute\Admin\Packages\Dashboard\Queries\DashboardOverview;
use Flute\Admin\Packages\Dashboard\Services\Support\DashboardUserAnalytics;
use Flute\Admin\UI\Home\Contracts\HomeWidgetProvider;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\UserBlock;
use Throwable;

/**
 * Core widgets for the admin home slot-host; services resolve inside the render closures, never in widgets().
 */
final class CoreHomeProvider implements HomeWidgetProvider
{
    /**
     * @return list<HomeWidget>
     */
    public function widgets(HomeActor $actor): array
    {
        return [
            HomeWidget::stat('core.status.overview', 'admin', 100, null, fn(): Component => $this->statusComponent()),
            HomeWidget::attention('core.attention', 'admin', 90, null, fn(): Component => $this->attentionComponent()),
            HomeWidget::feed('core.feed.activity', 'admin', 80, null, fn(): Component => $this->feedComponent()),
        ];
    }

    /**
     * Core emits one stat-cell; packages add theirs and HomePage folds every cell into one strip.
     */
    private function statusComponent(): Component
    {
        $cell = Component::make('stat-cell', 'home-stat-online_users');

        try {
            foreach (( new DashboardOverview() )->stats() as $card) {
                if ($card['key'] !== 'online_users') {
                    continue;
                }

                // A % where either side is under 5 people is noise, not a trend.
                $now = (int) preg_replace('/\D/', '', $card['value']);
                $trend = $card['base'] >= 5 && $now >= 5 ? $card['trend'] : null;

                return $cell->props([
                    'label' => 'admin-home.status.on_site',
                    'value' => $card['value'],
                    'sub' => $trend,
                    'subVariant' => $trend === null
                        ? ''
                        : match ($card['dir']) {
                            'up' => 'success',
                            'down' => 'danger',
                            default => '',
                        },
                    'hint' => $trend !== null ? 'admin-home.status.vs_week' : null,
                    'empty' => $now === 0,
                ]);
            }
        } catch (Throwable $e) {
            logs()->warning('Home status cell failed: ' . $e->getMessage());
        }

        return $cell->props(['label' => 'admin-home.status.on_site', 'value' => '0', 'empty' => true]);
    }

    private function attentionComponent(): Component
    {
        try {
            $strip = Component::make('home-attention', 'home-attention-list');

            $rows = [];
            foreach (( new DashboardOverview() )->warnings() as $i => $warning) {
                $severity = match ($warning['variant']) {
                    'danger', 'warning' => 'high',
                    default => 'normal',
                };

                $rows[] = Component::make('attention-row', 'home-attention-' . $i)->props([
                    'icon' => $warning['icon'],
                    'title' => $warning['text'],
                    'desc' => '',
                    'href' => $warning['href'],
                    'variant' => $severity,
                ]);
            }

            // No rows, no section: an all-clear placeholder is noise.
            return $strip->children($rows);
        } catch (Throwable) {
            return $this->placeholder('home-attention', 'admin-home.attention.title', 'sl.linear.danger-triangle');
        }
    }

    private function feedComponent(): Component
    {
        try {
            // Modules can append rows into the same slot; HomePage coalesces them. href stays a plain /admin URL: the shell boosts it.
            $feed = Component::make('home-feed', 'home-feed-list');

            $recent = (array) ( ( new DashboardUserAnalytics() )->getDashboardWidgetData()['recentUsers'] ?? [] );

            $rows = [];
            foreach ($recent as $user) {
                if (!is_object($user)) {
                    continue;
                }

                $userId = (int) ( $user->id ?? 0 );
                $name = (string) ( $user->name ?? $user->login ?? '' );
                if ($name === '' || $userId <= 0) {
                    continue;
                }

                $avatar = '';
                try {
                    $avatar = method_exists($user, 'getAvatarUrl')
                        ? (string) $user->getAvatarUrl()
                        : (string) ( $user->avatar ?? '' );
                } catch (Throwable) {
                    $avatar = (string) ( $user->avatar ?? '' );
                }
                // The site-wide placeholder says nothing in a 20px row: the row's own icon reads better.
                $placeholder = (string) config('profile.default_avatar', 'assets/img/no_avatar.webp');
                if ($placeholder !== '' && str_contains($avatar, $placeholder)) {
                    $avatar = '';
                }

                $rows[] = Component::make('feed-row', 'home-feed-user-' . $userId)->props([
                    'icon' => 'sl.linear.user-plus',
                    'avatar' => $avatar !== '' ? $avatar : null,
                    'actor' => $name,
                    'text' => 'admin-home.feed.registered',
                    'chip' => 'admin-home.feed.chip',
                    'time' => $this->relativeTime($user->createdAt ?? null),
                    'ts' => $this->timestamp($user->createdAt ?? null),
                    'href' => $this->playerUrlForUser($userId),
                ]);
            }

            foreach ($this->recentBlocks() as $block) {
                $rows[] = $block;
            }

            if ($rows === []) {
                $rows[] = Component::make('feed-row', 'home-feed-empty')->props([
                    'icon' => 'sl.linear.pulse',
                    'text' => 'admin-home.feed.empty',
                    'empty' => true,
                ]);
            }

            return $feed->children($rows);
        } catch (Throwable) {
            return $this->placeholder('home-feed-activity', 'admin-home.feed.title', 'sl.linear.pulse');
        }
    }

    /**
     * @return list<Component>
     */
    private function recentBlocks(): array
    {
        try {
            $blocks = UserBlock::query()
                ->where('isActive', true)
                ->load(['user', 'blockedBy'])
                ->orderBy('blockedFrom', 'DESC')
                ->limit(5)
                ->fetchAll();
        } catch (Throwable) {
            return [];
        }

        $rows = [];
        foreach ($blocks as $block) {
            $userId = (int) ( $block->user->id ?? 0 );
            $name = (string) ( $block->user->name ?? $block->user->login ?? '' );
            if ($userId <= 0 || $name === '') {
                continue;
            }

            $rows[] = Component::make('feed-row', 'home-feed-block-' . (int) $block->id)->props([
                'icon' => 'sl.linear.forbidden-circle',
                'actor' => $name,
                'text' => __('admin-home.feed.blocked', ['by' => (string) ( $block->blockedBy->name ?? '' )]),
                'chip' => 'admin-home.feed.chip_bans',
                'time' => $this->relativeTime($block->blockedFrom),
                'ts' => $this->timestamp($block->blockedFrom),
                'href' => $this->playerUrlForUser($userId),
            ]);
        }

        return $rows;
    }

    private function timestamp(mixed $date): int
    {
        try {
            return $date === null ? 0 : Carbon::parse($date)->getTimestamp();
        } catch (Throwable) {
            return 0;
        }
    }

    private function playerUrlForUser(int $userId): string
    {
        return $this->url(route('admin.players.user', ['user' => $userId]));
    }

    private function relativeTime(mixed $date): string
    {
        if ($date === null) {
            return '';
        }

        try {
            return (string) Carbon::parse($date)->diffForHumans();
        } catch (Throwable) {
            return '';
        }
    }

    private function url(string $path): string
    {
        try {
            return (string) url($path);
        } catch (Throwable) {
            return $path;
        }
    }

    private function placeholder(string $id, string $title, string $icon): Component
    {
        return Component::make('card', $id)->props([
            'title' => $title,
            'icon' => $icon,
        ]);
    }
}
