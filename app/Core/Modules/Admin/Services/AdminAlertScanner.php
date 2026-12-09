<?php

declare(strict_types = 1);

namespace Flute\Admin\Services;

use Flute\Admin\Packages\Dashboard\Services\AttentionService;
use Flute\Admin\Packages\Update\Queries\UpdateListQuery;
use Flute\Admin\Support\AdminAlertPrefs;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Update\Services\UpdateService;
use Throwable;

/**
 * Pushes installation signals (updates, needs attention) into every admin's notification feed.
 */
final class AdminAlertScanner
{
    /** Scans are triggered by the panel itself, so they must stay rare. */
    private const THROTTLE_KEY = 'admin_alerts_scan';
    private const THROTTLE_TTL = 600;

    private const ADMIN_CAPS = ['admin', 'admin.boss'];

    public function scan(bool $force = false): void
    {
        if (!$force && cache()->has(self::THROTTLE_KEY)) {
            return;
        }

        cache()->set(self::THROTTLE_KEY, time(), self::THROTTLE_TTL);

        $alerts = $this->collect();
        if ($alerts === []) {
            return;
        }

        $adminIds = $this->adminIds();
        if ($adminIds === []) {
            return;
        }

        foreach ($alerts as $alert) {
            try {
                // Opted-out admins are dropped before the dedupe check, so opting out never counts as sent.
                $recipients = AdminAlertPrefs::filterRecipients($adminIds, $alert['pref']);
                if ($recipients === []) {
                    continue;
                }

                // Stored text is in the admin's locale for channels without a viewer; the feed re-translates from the keys.
                foreach ($this->byLocale($recipients) as $locale => $ids) {
                    $text = [
                        'title' => __($alert['title'][0], $alert['title'][1], $locale),
                        'content' => __($alert['content'][0], $alert['content'][1], $locale),
                    ];

                    if ($this->alreadySent($ids, $text)) {
                        continue;
                    }

                    // A new count for the same signal replaces the old row instead of stacking under it.
                    if ($alert['pref'] === AdminAlertPrefs::ATTENTION) {
                        $this->dropEarlier($ids, $alert['content'][0]);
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
            } catch (Throwable $e) {
                logs()->warning('Admin alert delivery failed: ' . $e->getMessage());
            }
        }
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
     * Dedupe against the feed, not a cache entry: cache:clear must not make alerts arrive twice.
     *
     * @param list<int> $adminIds
     * @param array{title: string, content: string} $alert
     */
    private function alreadySent(array $adminIds, array $alert): bool
    {
        return (
            db()
                ->select('id')
                ->from('notifications')
                ->where('user_id', 'IN', new \Cycle\Database\Injection\Parameter($adminIds))
                ->where('title', $alert['title'])
                ->where('content', $alert['content'])
                ->limit(1)
                ->fetchAll() !== []
        );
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
     * @return list<array{title: array{0: string, 1: array<string, mixed>}, content: array{0: string, 1: array<string, mixed>}, icon: ?string, url: ?string, pref: string}>
     */
    private function collect(): array
    {
        return array_merge($this->updateAlerts(), $this->attentionAlerts());
    }

    /**
     * @return list<array{title: array{0: string, 1: array<string, mixed>}, content: array{0: string, 1: array<string, mixed>}, icon: ?string, url: ?string, pref: string}>
     */
    private function updateAlerts(): array
    {
        try {
            $service = app(UpdateService::class);
            $updates = $service->getAvailableUpdates();
            $rows = ( new UpdateListQuery($service) )->all();
        } catch (Throwable) {
            return [];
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
     * @return list<array{title: array{0: string, 1: array<string, mixed>}, content: array{0: string, 1: array<string, mixed>}, icon: ?string, url: ?string, pref: string}>
     */
    private function attentionAlerts(): array
    {
        try {
            $items = app(AttentionService::class)->getItems();
        } catch (Throwable) {
            return [];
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
                'content' => ["admin-dashboard.attention.{$key}", ['count' => $count]],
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
