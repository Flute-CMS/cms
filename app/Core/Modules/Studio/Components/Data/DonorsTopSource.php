<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Components\Data;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\PaymentInvoice;
use Flute\Core\Database\Entities\User;

/**
 * Paid top-up totals in balance units; hidden and temporary users are skipped, ranks count only the listed ones.
 */
final class DonorsTopSource implements ComponentSource
{
    private const PERIODS = ['7d' => '-7 days', '30d' => '-30 days'];

    public function key(): string
    {
        return 'donors_top';
    }

    public function label(): string
    {
        return 'Top donors';
    }

    public function description(): string
    {
        return 'users who topped up the most, highest first: rank (1…), name, avatar, profile link, rounded total in the site balance unit';
    }

    public function params(): array
    {
        return ['period' => '7d | 30d | all (default all)'];
    }

    public function fields(): array
    {
        return ['rank', 'name', 'avatar', 'link', 'amount', 'currency'];
    }

    /** @mago-ignore analysis:mixed-assignment,mixed-argument,mixed-array-access */
    public function rows(array $params, int $limit): array
    {
        $select = PaymentInvoice::query()->where('isPaid', true);
        $since = self::PERIODS[$params['period'] ?? ''] ?? null;

        if ($since !== null) {
            $select->where('paidAt', '>=', new \DateTimeImmutable($since));
        }

        $query = $select->buildQuery();
        $query->columns(['user_id', new Fragment('COALESCE(SUM(amount), 0) AS total')]);
        $query->groupBy('user_id');
        $query->orderBy(new Fragment('COALESCE(SUM(amount), 0)'), 'DESC');
        $query->limit($limit * 3);
        $totals = [];

        foreach ($query->fetchAll() as $row) {
            $totals[(int) $row['user_id']] = (float) $row['total'];
        }

        if ($totals === []) {
            return [];
        }

        $users = [];

        foreach (User::query()
            ->where('id', 'IN', new Parameter(array_keys($totals)))
            ->fetchAll() as $user) {
            if ($user instanceof User) {
                $users[$user->id] = $user;
            }
        }

        $out = [];

        foreach ($totals as $id => $total) {
            $user = $users[$id] ?? null;

            if ($user === null || !PurchasesRecentSource::listed($user) || count($out) >= $limit) {
                continue;
            }

            $out[] = ['rank' => count($out) + 1]
            + PurchasesRecentSource::person($user)
            + [
                'amount' => (int) round($total),
                'currency' => PurchasesRecentSource::currency(),
            ];
        }

        return $out;
    }
}
