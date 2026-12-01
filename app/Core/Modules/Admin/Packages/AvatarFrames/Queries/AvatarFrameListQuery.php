<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\AvatarFrames\Queries;

use Cycle\ORM\Select;
use Flute\Admin\Packages\AvatarFrames\Support\CosmeticAdmin;
use Flute\Admin\UI\Table\TableState;
use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Database\Entities\NicknameStyle;
use Flute\Core\Database\Entities\ProfileEffect;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Services\CosmeticShopService;

/**
 * Read model for one catalogue: search, sort whitelist and pagination; rows carry the resolved image, price and owners.
 */
final class AvatarFrameListQuery
{
    private const SORT = [
        'name' => 'name',
        'active' => 'active',
        'price' => 'price',
        'createdAt' => 'createdAt',
    ];

    public function __construct(
        private readonly CosmeticKind $kind = CosmeticKind::Frame,
    ) {
    }

    /**
     * @return array{rows: list<array<string, mixed>>, total: int}
     */
    public function paginate(TableState $state): array
    {
        $total = $this->build($state)->count();

        $field = self::SORT[$state->sort() ?? ''] ?? 'createdAt';
        $dir = strtoupper($state->direction()) === 'ASC' ? 'ASC' : 'DESC';

        $items = $this
            ->build($state)
            ->orderBy($field, $dir)
            ->limit($state->perPage())
            ->offset($state->offset())
            ->fetchAll();

        $stats = CosmeticShopService::stats($this->kind, array_map(static fn($item): int => $item->id, $items));

        $rows = [];
        foreach ($items as $item) {
            $rows[] = $this->toRow($item, $stats[$item->id] ?? ['owners' => 0, 'revenue' => 0.0]);
        }

        return ['rows' => $rows, 'total' => $total];
    }

    /** Items of the whole kind whose image file is not on disk — players see nothing for them. */
    public function missingFiles(): int
    {
        if ($this->kind === CosmeticKind::NickStyle) {
            return 0;
        }

        $missing = 0;
        foreach ($this->kind->query()->fetchAll() as $item) {
            $missing += self::fileMissing($item) ? 1 : 0;
        }

        return $missing;
    }

    /** External addresses count as present: only a site-local path can be checked on disk. */
    private static function fileMissing(object $item): bool
    {
        $image = $item instanceof AvatarFrame || $item instanceof ProfileEffect ? $item->image : '';
        if ($image === '' || str_contains($image, '..') || preg_match('~^(https?:)?//~i', $image) === 1) {
            return false;
        }

        return !is_file(public_path((string) strtok($image, '?#')));
    }

    /** @return Select<AvatarFrame|NicknameStyle|ProfileEffect> */
    private function build(TableState $state): Select
    {
        $select = $this->kind->query();

        $q = trim($state->search());
        if ($q !== '') {
            $like = '%' . addcslashes($q, '%_\\') . '%';
            $select->where(static function ($qb) use ($like): void {
                $qb->where('name', 'like', $like);
            });
        }

        return $select;
    }

    /**
     * @param array{owners: int, revenue: float} $stats
     *
     * @return array<string, mixed>
     */
    private function toRow(AvatarFrame|NicknameStyle|ProfileEffect $item, array $stats): array
    {
        $isStyle = $item instanceof NicknameStyle;

        return [
            'id' => $item->id,
            'name' => $item->name,
            'image' => $isStyle ? '' : $item->imageUrl(),
            'styleClass' => $isStyle ? $item->cssClass() : '',
            'fileMissing' => self::fileMissing($item),
            'active' => $item->active,
            'price' => CosmeticAdmin::price(CosmeticShopService::price($item)),
            'owners' => $stats['owners'],
            'revenue' => CosmeticAdmin::money($stats['revenue']),
            'createdAt' => isset($item->createdAt) ? $item->createdAt->format(default_date_format()) : '',
        ];
    }
}
