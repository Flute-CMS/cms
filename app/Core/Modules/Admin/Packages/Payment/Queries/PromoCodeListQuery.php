<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Payment\Queries;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use DateTimeImmutable;
use Flute\Admin\Packages\Payment\Support\PromoStatus;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\PromoCode;

/**
 * Read model for the promo-codes table: search, type filter, sort and pagination; status is derived via PromoStatus so the row stays markup-free.
 */
final class PromoCodeListQuery
{
    /** Sort allow-list: public column key => Cycle entity field. */
    private const SORT = [
        'code' => 'code',
        'createdAt' => 'createdAt',
        'expiresAt' => 'expires_at',
    ];

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $total = $this->build($state)->count();

        $field = self::SORT[$state->sort() ?? ''] ?? 'createdAt';
        $dir = strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

        $codes = $this
            ->build($state)
            ->orderBy($field, $dir)
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        $ids = array_map(static fn(PromoCode $code): int => $code->id, $codes);
        $used = $this->usages($ids);
        $recent = $this->usages($ids, new DateTimeImmutable('-30 days'));

        $rows = [];
        foreach ($codes as $code) {
            $rows[] = $this->toRow($code, $used[$code->id] ?? 0, $recent[$code->id] ?? 0);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /**
     * Uses per code of the page, counted in SQL: a popular code has thousands.
     *
     * @param list<int> $ids
     * @return array<int, int> promo code id => uses
     */
    private function usages(array $ids, ?DateTimeImmutable $since = null): array
    {
        if ($ids === []) {
            return [];
        }

        $query = db()
            ->select('promoCode_id', new Fragment('COUNT(*) AS uses'))
            ->from('promo_code_usages')
            ->where('promoCode_id', 'IN', new Parameter($ids))
            ->groupBy('promoCode_id');
        if ($since !== null) {
            $query->where('used_at', '>=', $since);
        }

        $counts = [];
        foreach ($query->fetchAll() as $row) {
            $counts[(int) $row['promoCode_id']] = (int) $row['uses'];
        }

        return $counts;
    }

    /** @return \Cycle\ORM\Select<PromoCode> */
    private function build(TableState $state): \Cycle\ORM\Select
    {
        $select = rep(PromoCode::class)->select();

        $q = trim($state->search());
        if ($q !== '') {
            $select->where('code', 'like', '%' . addcslashes($q, '%_\\') . '%');
        }

        $type = (string) ( $state->filters()['type'] ?? '' );
        if ($type === 'amount' || $type === 'percentage') {
            $select->where('type', $type);
        }

        return $select;
    }

    /**
     * @return array<string, mixed>
     */
    private function toRow(PromoCode $code, int $used, int $recent): array
    {
        $remaining = PromoStatus::remainingUsages($code, $used);

        return [
            'id' => $code->id,
            'code' => $code->code,
            'type' => $code->type,
            'value' => PromoStatus::formatValue($code),
            'usagesLeft' => $remaining === null ? __('admin-payment.status.unlimited') : (string) max(0, $remaining),
            'uses30d' => $recent,
            'status' => PromoStatus::token($code, $used),
            'expiresAt' => $code->expires_at ? $code->expires_at->format(default_date_format()) : '',
        ];
    }
}
