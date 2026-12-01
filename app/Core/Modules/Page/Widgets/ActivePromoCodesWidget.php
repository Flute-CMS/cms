<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Page\Widgets;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Core\Database\Entities\PromoCode;
use Flute\Core\Database\Entities\Role;

class ActivePromoCodesWidget extends AbstractWidget
{
    protected const CACHE_TIME = 300;

    public function getName(): string
    {
        return 'widgets.active_promo_codes';
    }

    public function getIcon(): string
    {
        return 'sl.linear.ticket';
    }

    public function render(array $settings): string
    {
        $currentUser = user()->getCurrentUser();
        $userId = $currentUser->id ?? 0;
        $userRoleIds = $currentUser ? array_map(static fn($role) => $role->id, $currentUser->roles) : [];

        $promoData = cache()->callback(
            'flute.widget.promo_codes',
            static function (): array {
                $codes = PromoCode::query()
                    ->load('roles')
                    ->where('expires_at', '>', new DateTimeImmutable())
                    ->orWhere('expires_at', null)
                    ->fetchAll();

                return self::promoData(
                    $codes,
                    self::usesByCode(array_map(static fn(PromoCode $code): int => $code->id, $codes)),
                );
            },
            self::CACHE_TIME,
        );

        $validPromoIds = self::visibleIds($promoData, $currentUser ? $userId : null, $userRoleIds, time());

        $promoCodes = !empty($validPromoIds)
            ? PromoCode::query()->where('id', 'IN', new Parameter($validPromoIds))->fetchAll()
            : [];

        return view('flute::widgets.active-promo-codes', ['promoCodes' => $promoCodes])->render();
    }

    public function getCategory(): string
    {
        return 'payments';
    }

    public function getDescription(): string
    {
        return 'widgets.active_promos_desc';
    }

    public function getDefaultWidth(): int
    {
        return 3;
    }

    /**
     * A code limited to roles is shown only to a holder of one of them, never to a guest.
     *
     * @param list<array{id: int, expires_at: ?int, max_usages: ?int, max_uses_per_user: ?int, usage_count: int, role_ids: list<int>, user_usage_map: array<int, int>}> $promoData
     * @param list<int> $roleIds
     * @return list<int>
     */
    public static function visibleIds(array $promoData, ?int $userId, array $roleIds, int $now): array
    {
        $ids = [];

        foreach ($promoData as $data) {
            if ($data['expires_at'] !== null && $data['expires_at'] < $now) {
                continue;
            }

            if ($data['max_usages'] !== null && $data['usage_count'] >= $data['max_usages']) {
                continue;
            }

            if ($data['role_ids'] !== [] && array_intersect($roleIds, $data['role_ids']) === []) {
                continue;
            }

            if ($userId !== null) {
                $userUsageCount = $data['user_usage_map'][$userId] ?? 0;
                if ($data['max_uses_per_user'] !== null && $userUsageCount >= $data['max_uses_per_user']) {
                    continue;
                }
                if ($data['max_uses_per_user'] === null && $userUsageCount > 0) {
                    continue;
                }
            }

            $ids[] = $data['id'];
        }

        return $ids;
    }

    /**
     * @param list<PromoCode> $promoCodes
     * @param array<int, array<int, int>> $uses promo code id => user id => uses
     * @return list<array{id: int, expires_at: ?int, max_usages: ?int, max_uses_per_user: ?int, usage_count: int, role_ids: list<int>, user_usage_map: array<int, int>}>
     */
    public static function promoData(array $promoCodes, array $uses): array
    {
        return array_map(static fn(PromoCode $code): array => [
            'id' => $code->id,
            'expires_at' => $code->expires_at?->getTimestamp(),
            'max_usages' => $code->max_usages,
            'max_uses_per_user' => $code->max_uses_per_user,
            'usage_count' => array_sum($uses[$code->id] ?? []),
            'role_ids' => array_map(static fn(Role $role): int => $role->id, $code->roles),
            'user_usage_map' => $uses[$code->id] ?? [],
        ], $promoCodes);
    }

    /**
     * @param list<int> $ids
     * @return array<int, array<int, int>> promo code id => user id => uses
     */
    private static function usesByCode(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $rows = db()
            ->select('promoCode_id', 'user_id', new Fragment('COUNT(*) AS uses'))
            ->from('promo_code_usages')
            ->where('promoCode_id', 'IN', new Parameter($ids))
            ->groupBy('promoCode_id')
            ->groupBy('user_id')
            ->fetchAll();

        $uses = [];
        foreach ($rows as $row) {
            $uses[(int) $row['promoCode_id']][(int) $row['user_id']] = (int) $row['uses'];
        }

        return $uses;
    }
}
