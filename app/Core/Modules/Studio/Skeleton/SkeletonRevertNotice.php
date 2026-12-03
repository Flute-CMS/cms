<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skeleton;

use Cycle\Database\DatabaseInterface;
use Cycle\Database\Injection\Parameter;

/** Tells everyone who can publish that the site template was put back by the health guard. */
final class SkeletonRevertNotice
{
    private const REASONS = ['contract', 'throw'];

    private const RIGHTS = ['sections.publish', 'admin.boss'];

    /**
     * Sent from a visitor's render: a failure here is logged, never thrown.
     *
     * @mago-ignore analysis:invalid-method-access,mixed-method-access,mixed-argument,mixed-array-access — Cycle DBAL sits outside the analysed sources
     */
    public static function send(DatabaseInterface $db, string $why): void
    {
        try {
            $ids = array_column(
                $db
                    ->select('ur.user_id')
                    ->distinct()
                    ->from('user_roles AS ur')
                    ->innerJoin('role_permissions', 'rp')
                    ->on('rp.role_id', 'ur.role_id')
                    ->innerJoin('permissions', 'p')
                    ->on('p.id', 'rp.permission_id')
                    ->where('p.name', 'IN', new Parameter(self::RIGHTS))
                    ->fetchAll(),
                'user_id',
            );

            // Written once for several readers, from a visitor's request: the site's default language, not the visitor's.
            $locale = is_string(config('lang.locale')) ? config('lang.locale') : null;
            $t = static fn(string $key, array $with = []): string => __($key, $with, $locale);

            notification()->createTextNotificationsForUserIds(
                $ids,
                $t('studio.site.layers.skeleton'),
                $t('studio.skeleton.reverted', [
                    'reason' => $t(
                        'studio.skeleton.revert_reason.' . ( in_array($why, self::REASONS, true) ? $why : 'throw' ),
                    ),
                ]),
                null,
                (string) url('/?studio=1'),
            );
        } catch (\Throwable $e) {
            if (function_exists('logs')) {
                logs()->warning('studio.skeleton_revert_notice: ' . $e->getMessage());
            }
        }
    }
}
