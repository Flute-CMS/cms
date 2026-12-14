<?php

declare(strict_types = 1);

namespace Flute\Admin\Services;

use Flute\Admin\Packages\Dashboard\Services\AttentionService;
use Flute\Admin\Packages\Update\Queries\UpdateListQuery;
use Flute\Admin\Support\AdminAlertPrefs;
use Flute\Core\Cache\CacheKeys;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Optimize\CompiledPaths;
use Flute\Core\Update\Services\UpdateService;
use Throwable;

/**
 * Pushes installation signals (updates, needs attention) into every admin's notification feed.
 */
final class AdminAlertScanner
{
    /** Scans are triggered by the panel itself, so they must stay rare. */
    private const THROTTLE_TTL = 600;

    private const ADMIN_CAPS = ['admin', 'admin.boss'];

    private const ATTENTION_KEY = 'admin-dashboard.attention.';

    /**
     * What each admin was sent is kept in a file, apart from the feed: an admin who cleared the feed must not get the
     * same alert back, only a changed one. The file's age is the throttle, so a failing cache cannot make every bell
     * poll rescan.
     */
    public function scan(bool $force = false): void
    {
        $file = storage_path('app/admin-alerts.' . CacheKeys::database() . '.json');
        if (!$force && (int) @filemtime($file) > ( time() - self::THROTTLE_TTL )) {
            return;
        }

        @touch($file);

        [$alerts, $complete] = $this->collect();
        $adminIds = $alerts === [] ? [] : $this->adminIds();
        if ($alerts !== [] && $adminIds === []) {
            return;
        }

        $sent = $this->readSent($file);
        $ledger = [];

        foreach ($alerts as $alert) {
            try {
                // Opted-out admins are dropped before the dedupe check, so opting out never counts as sent.
                $recipients = AdminAlertPrefs::filterRecipients($adminIds, $alert['pref']);
                $signal = $alert['content'][0];
                $hash = md5((string) json_encode([$alert['title'], $alert['content']]));
                $fresh = array_values(array_filter(
                    $recipients,
                    static fn(int $id): bool => ( $sent[$id][$signal] ?? null ) !== $hash,
                ));

                // Stored text is in the admin's locale for channels without a viewer; the feed re-translates from the keys.
                foreach ($fresh === [] ? [] : $this->byLocale($fresh) as $locale => $ids) {
                    $text = [
                        'title' => __($alert['title'][0], $alert['title'][1], $locale),
                        'content' => __($alert['content'][0], $alert['content'][1], $locale),
                    ];

                    // The feed still answers for admins the file does not know yet.
                    $ids = array_values(array_diff($ids, $this->holding($ids, $text)));
                    if ($ids === []) {
                        continue;
                    }

                    // A new count for the same signal replaces the old row instead of stacking under it.
                    if ($alert['pref'] === AdminAlertPrefs::ATTENTION) {
                        $this->dropEarlier($ids, $signal);
                    }

                    notification()->insertTextNotificationsForUserIds(
                        $ids,
                        $text['title'],
                        $text['content'],
                        $alert['icon'],
                        $alert['url'],
                        ['i18n' => ['title' => $alert['title'], 'content' => $alert['content']]],
                    );
                }

                foreach ($recipients as $id) {
                    $ledger[$id][$signal] = $hash;
                }
            } catch (Throwable $e) {
                $complete = false;
                logs()->warning('Admin alert delivery failed: ' . $e->getMessage());
            }
        }

        // An attention signal gone from a full scan is forgotten, so it arrives again when it comes back. An update
        // signal carries its version, so it is kept: an update feed that is down for a while must not resend it.
        foreach ($sent as $id => $signals) {
            foreach ($signals as $signal => $hash) {
                if (!$complete || !str_starts_with($signal, self::ATTENTION_KEY)) {
                    $ledger[$id][$signal] ??= $hash;
                }
            }
        }

        try {
            CompiledPaths::writeAtomic($file, (string) json_encode($ledger));
        } catch (Throwable $e) {
            logs()->warning('Admin alert ledger not saved: ' . $e->getMessage());
        }
    }

    /** @return array<int, array<string, string>> */
    private function readSent(string $file): array
    {
        $decoded = json_decode((string) @file_get_contents($file), true);

        return is_array($decoded) ? $decoded : [];
    }

    /**
     * @param list<int> $ids
     * @return array<string, list<int>>
     */
    private function byLocale(array $ids): array
    {
        $default = (string) config('lang.locale', 'en');
        $groups = [];

        try {
            $rows = db()
                ->select('id', 'locale')
                ->from('users')
                ->where('id', 'IN', new \Cycle\Database\Injection\Parameter($ids))
                ->fetchAll();
        } catch (Throwable) {
            $rows = [];
        }

        $seen = [];
        foreach ($rows as $row) {
            $locale = (string) ( $row['locale'] ?? '' ) ?: $default;
            $groups[$locale][] = (int) $row['id'];
            $seen[(int) $row['id']] = true;
        }

        foreach ($ids as $id) {
            if (!isset($seen[$id])) {
                $groups[$default][] = $id;
            }
        }

        return $groups;
    }

    /**
     * @param list<int> $adminIds
     * @param array{title: string, content: string} $alert
     * @return array<int> the admins whose feed already holds this alert
     */
    private function holding(array $adminIds, array $alert): array
    {
        $rows = db()
            ->select('user_id')
            ->distinct()
            ->from('notifications')
            ->where('user_id', 'IN', new \Cycle\Database\Injection\Parameter($adminIds))
            ->where('title', $alert['title'])
            ->where('content', $alert['content'])
            ->fetchAll();

        return array_map(static fn(array $row): int => (int) $row['user_id'], $rows);
    }

    /** @param list<int> $adminIds */
    private function dropEarlier(array $adminIds, string $contentKey): void
    {
        db()
            ->delete('notifications')
            ->where('user_id', 'IN', new \Cycle\Database\Injection\Parameter($adminIds))
            ->where('extra_data', 'LIKE', '%"' . $contentKey . '"%')
            ->run();
    }

    /**
     * @return array{0: list<array{title: array{0: string, 1: array<string, mixed>}, content: array{0: string, 1: array<string, mixed>}, icon: ?string, url: ?string, pref: string}>, 1: bool} the alerts, and whether every source answered
     */
    private function collect(): array
    {
        $updates = $this->updateAlerts();
        $attention = $this->attentionAlerts();

        return [array_merge($updates ?? [], $attention ?? []), $updates !== null && $attention !== null];
    }

    /**
     * @return list<array{title: array{0: string, 1: array<string, mixed>}, content: array{0: string, 1: array<string, mixed>}, icon: ?string, url: ?string, pref: string}>|null null when the source failed
     */
    private function updateAlerts(): ?array
    {
        try {
            $service = app(UpdateService::class);
            $updates = $service->getAvailableUpdates();
            $rows = ( new UpdateListQuery($service) )->all();
        } catch (Throwable) {
            return null;
        }

        $alerts = [];
        $url = '/admin/update';

        if (!empty($updates['cms'])) {
            $version = (string) ( $updates['cms']['version'] ?? '' );

            $alerts[] = [
                'title' => ['admin.shell.notifications.update_cms', ['version' => $version]],
                'content' => ['admin.shell.notifications.update_cms_body', ['version' => $version]],
                'icon' => 'sl.linear.refresh-circle',
                'url' => $url,
                'pref' => AdminAlertPrefs::UPDATES,
            ];
        }

        $addons = array_column(array_filter($rows, static fn(array $row): bool => $row['type'] !== 'cms'), 'name');

        if ($addons !== []) {
            sort($addons);

            $alerts[] = [
                'title' => ['admin.shell.notifications.update_addons', ['count' => count($addons)]],
                'content' => [
                    'admin.shell.notifications.update_addons_body',
                    [
                        'list' => implode(', ', array_slice($addons, 0, 10)),
                    ],
                ],
                'icon' => 'sl.linear.widget',
                'url' => $url,
                'pref' => AdminAlertPrefs::UPDATES,
            ];
        }

        return $alerts;
    }

    /**
     * @return list<array{title: array{0: string, 1: array<string, mixed>}, content: array{0: string, 1: array<string, mixed>}, icon: ?string, url: ?string, pref: string}>|null null when the source failed
     */
    private function attentionAlerts(): ?array
    {
        try {
            $items = app(AttentionService::class)->getItems();
        } catch (Throwable) {
            return null;
        }

        $alerts = [];

        foreach ($items as $item) {
            $key = (string) ( $item['key'] ?? '' );
            if ($key === '' || $key === 'updates') {
                // Updates are reported per version above, not as a bare count.
                continue;
            }

            $count = (int) ( $item['count'] ?? 0 );

            // Store the path, not the absolute url: a stored notification must survive a domain change.
            $url = (string) ( $item['url'] ?? '' );
            $path = $url !== '' ? ( parse_url($url, PHP_URL_PATH) ?: null ) : null;

            $alerts[] = [
                'title' => ['admin.shell.notifications.attention', []],
                'content' => [self::ATTENTION_KEY . $key, ['count' => $count]],
                'icon' => (string) ( $item['icon'] ?? 'sl.linear.danger-triangle' ),
                'url' => $path,
                'pref' => AdminAlertPrefs::ATTENTION,
            ];
        }

        return $alerts;
    }

    /**
     * Recipients: every user holding an admin capability; only the id lookup hits the database.
     *
     * @return list<int>
     */
    private function adminIds(): array
    {
        try {
            $roleIds = [];

            foreach (Role::query()->load('permissions')->fetchAll() as $role) {
                foreach ($role->permissions as $permission) {
                    if (in_array($permission->name, self::ADMIN_CAPS, true)) {
                        $roleIds[] = $role->id;

                        break;
                    }
                }
            }

            if ($roleIds === []) {
                return [];
            }

            $rows = db()
                ->select('user_id')
                ->distinct()
                ->from('user_roles')
                ->where('role_id', 'IN', new \Cycle\Database\Injection\Parameter($roleIds))
                ->fetchAll();

            $ids = [];
            foreach ($rows as $row) {
                $id = (int) ( is_array($row) ? $row['user_id'] ?? 0 : $row );
                if ($id > 0) {
                    $ids[] = $id;
                }
            }

            return array_values(array_unique($ids));
        } catch (Throwable $e) {
            logs()->warning('Admin alert recipients lookup failed: ' . $e->getMessage());

            return [];
        }
    }
}
