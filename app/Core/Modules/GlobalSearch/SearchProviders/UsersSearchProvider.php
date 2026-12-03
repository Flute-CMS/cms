<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\GlobalSearch\SearchProviders;

use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserSocialNetwork;
use Flute\Core\Modules\GlobalSearch\Contracts\BrowsableSearchProviderInterface;
use Flute\Core\Modules\GlobalSearch\DTO\SearchQuery;
use Flute\Core\Modules\GlobalSearch\DTO\SearchResult;
use Throwable;

class UsersSearchProvider implements BrowsableSearchProviderInterface
{
    private const STEAM_ID_PATTERNS = [
        '/^STEAM_[0-5]:[01]:\d+$/i',
        '/^\[U:1:\d+\]$/i',
        '/^7656(?:119|120)\d{10}$/',
        '/^\d{1,10}$/',
    ];

    public function getKey(): string
    {
        return 'users';
    }

    public function getTitle(): string
    {
        return __('search_module.providers.users');
    }

    public function getDescription(): string
    {
        return __('search_module.providers.users_desc');
    }

    public function getIcon(): string
    {
        return 'sl.linear.users-group-rounded';
    }

    public function isEnabledByDefault(): bool
    {
        return true;
    }

    public function search(SearchQuery $query): array
    {
        $search = $query->value;
        $searchLower = $query->valueLower;

        if ($search === '') {
            return [];
        }

        $results = [];
        $seenUserIds = [];

        $steamId64 = $this->tryConvertToSteam64($search);
        if ($steamId64 !== null) {
            $socialUsers = $this->findUsersBySteamId($steamId64, $query->limit);
            foreach ($socialUsers as $user) {
                if (isset($seenUserIds[$user->id])) {
                    continue;
                }
                $seenUserIds[$user->id] = true;
                $results[] = $this->createResult($user, $searchLower, 5);
            }
        }

        // Prefix only: the name, login and uri indexes serve it; a contains-match scans every account.
        $like = $this->escapeLike($search) . '%';

        $users = User::query()
            ->load('roles')
            ->where('hidden', false)
            ->where(static function ($q) use ($like) {
                $q->where('name', 'LIKE', $like)->orWhere('login', 'LIKE', $like)->orWhere('uri', 'LIKE', $like);
            })
            ->orderBy('name', 'ASC')
            ->limit(min(20, $query->limit))
            ->fetchAll();

        foreach ($users as $user) {
            if (isset($seenUserIds[$user->id])) {
                continue;
            }
            $seenUserIds[$user->id] = true;

            $titleLower = mb_strtolower($user->name ?? '', 'UTF-8');
            $loginLower = mb_strtolower($user->login ?? '', 'UTF-8');
            $uriLower = mb_strtolower($user->uri ?? '', 'UTF-8');

            $relevance = 1;
            if ($titleLower === $searchLower || $loginLower === $searchLower || $uriLower === $searchLower) {
                $relevance = 4;
            } elseif (
                str_starts_with($titleLower, $searchLower)
                || str_starts_with($loginLower, $searchLower)
                || str_starts_with($uriLower, $searchLower)
            ) {
                $relevance = 3;
            }

            $results[] = $this->createResult($user, $searchLower, $relevance);
        }

        return array_slice($results, 0, $query->limit);
    }

    public function browse(int $limit): array
    {
        $users = User::query()
            ->load('roles')
            ->where('hidden', false)
            ->orderBy('id', 'DESC')
            ->limit($limit)
            ->fetchAll();

        return array_map(fn(User $user) => $this->createResult($user, '', 0), $users);
    }

    private function tryConvertToSteam64(string $input): ?string
    {
        $input = trim($input);

        if ($input === '' || mb_strlen($input) > 64) {
            return null;
        }

        $isSteamLike = false;
        foreach (self::STEAM_ID_PATTERNS as $pattern) {
            if (preg_match($pattern, $input)) {
                $isSteamLike = true;

                break;
            }
        }

        if (!$isSteamLike) {
            return null;
        }

        try {
            if (!class_exists(\xPaw\Steam\SteamID::class)) {
                return null;
            }

            $steamId = new \xPaw\Steam\SteamID($input);
            $steam64 = $steamId->ConvertToUInt64();

            if ($steam64 && preg_match('/^7656(?:119|120)\d{10}$/', $steam64)) {
                return $steam64;
            }
        } catch (Throwable) {
            return null;
        }

        return null;
    }

    private function findUsersBySteamId(string $steam64, int $limit): array
    {
        $socialLinks = UserSocialNetwork::query()
            ->load('user.roles')
            ->load('socialNetwork')
            ->where('value', $steam64)
            ->where(['hidden' => false])
            ->limit($limit)
            ->fetchAll();

        $users = [];
        foreach ($socialLinks as $link) {
            if (isset($link->user) && !$link->user->hidden && $link->user->deletedAt === null) {
                $users[] = $link->user;
            }
        }

        return $users;
    }

    private function createResult(User $user, string $searchLower, int $relevance): SearchResult
    {
        $roleNames = [];
        foreach ($user->roles as $role) {
            if (!empty($role->name)) {
                $roleNames[] = $role->name;
            }
        }

        $preview = [
            ['label' => __('search_module.ui.meta.id'), 'value' => '#' . $user->id],
            [
                'label' => __('search_module.ui.meta.roles'),
                'value' => $roleNames ? implode(', ', array_slice($roleNames, 0, 4)) : '—',
            ],
            [
                'label' => __('search_module.ui.meta.registered'),
                'value' => isset($user->createdAt) ? $user->createdAt->format('d.m.Y') : '—',
            ],
        ];

        if (!empty($user->login)) {
            array_splice($preview, 1, 0, [['label' => __('search_module.ui.meta.login'), 'value' => $user->login]]);
        }

        return new SearchResult(
            provider: $this->getKey(),
            providerTitle: $this->getTitle(),
            id: $user->id,
            title: $user->name,
            url: (string) url(route('profile.show', ['id' => $user->id])),
            subtitle: '@' . ( $user->uri ?: $user->id ),
            icon: 'sl.linear.user',
            image: $user->avatar ? (string) url($user->avatar) : null,
            relevance: $relevance,
            meta: [
                'preview' => $preview,
                'card' => $this->previewCard($user),
            ],
        );
    }

    private function previewCard(User $user): array
    {
        // No avatar (and no configured default) means no <img> to render —
        // callers fall back to the provider icon instead of a broken image.
        $hasAvatar = $user->getAvatarUrl() !== '';

        return [
            'banner' => $user->banner ? (string) asset($user->banner) : null,
            'avatarHtml' => $hasAvatar ? $user->getAvatar(true, ['size' => 76]) : null,
            'rowHtml' => $hasAvatar ? $user->getAvatar(true, ['size' => 24]) : null,
            'effect' => $user->getProfileEffectUrl(),
            'themeStyle' => $user->getProfileThemeStyle(),
        ];
    }

    private function escapeLike(string $value): string
    {
        return str_replace(['\\', '%', '_'], ['\\\\', '\\%', '\\_'], $value);
    }
}
