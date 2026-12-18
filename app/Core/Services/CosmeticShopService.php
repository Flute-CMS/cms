<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Cycle\Database\Injection\Fragment;
use Cycle\Database\Injection\Parameter;
use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Database\Entities\NicknameStyle;
use Flute\Core\Database\Entities\ProfileEffect;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserCosmetic;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Events\CosmeticPurchasedEvent;
use Flute\Core\Exceptions\BalanceNotEnoughException;
use Flute\Core\Exceptions\CosmeticUnavailableException;
use Flute\Core\Modules\Payments\Exceptions\WalletException;
use Flute\Core\Modules\Payments\Services\Purchase;
use Throwable;

/**
 * Pricing, ownership, purchase and equip for every cosmetic kind ({@see CosmeticKind}).
 *
 * Rules: a price of 0 means free for everyone (no ownership row needed); a priced
 * item is equippable only with a {@see UserCosmetic} row (bought or granted).
 * Modules grant items through {@see grant()} and ask {@see isAvailableTo()}.
 */
final class CosmeticShopService
{
    public const SOURCE = 'cosmetics';

    public static function price(AvatarFrame|ProfileEffect|NicknameStyle $item): float
    {
        return round(max(0.0, (float) $item->price), 2);
    }

    /** @phpstan-impure */
    public static function owns(User $user, CosmeticKind $kind, int $itemId): bool
    {
        return (
            (int) UserCosmetic::query()
                ->where(['user_id' => $user->id, 'kind' => $kind->value, 'item_id' => $itemId])
                ->count() > 0
        );
    }

    /** @return array<int, true> item ids of this kind the user owns */
    public static function ownedIds(User $user, CosmeticKind $kind): array
    {
        $query = UserCosmetic::query()->buildQuery();
        $query->columns(['item_id']);
        $query->where(['user_id' => $user->id, 'kind' => $kind->value]);

        $ids = [];
        foreach ($query->fetchAll() as $row) {
            $ids[(int) $row['item_id']] = true;
        }

        return $ids;
    }

    public static function isAvailableTo(
        User $user,
        CosmeticKind $kind,
        AvatarFrame|ProfileEffect|NicknameStyle $item,
    ): bool {
        return $item->active && ( self::price($item) <= 0 || self::owns($user, $kind, $item->id) );
    }

    /** Give an item to a user (idempotent: an existing row is returned untouched). */
    public static function grant(
        User $user,
        CosmeticKind $kind,
        int $itemId,
        string $source = UserCosmetic::SOURCE_GRANT,
        float $pricePaid = 0.0,
    ): UserCosmetic {
        $existing = UserCosmetic::query()
            ->where(['user_id' => $user->id, 'kind' => $kind->value, 'item_id' => $itemId])
            ->fetchOne();

        if ($existing instanceof UserCosmetic) {
            return $existing;
        }

        $row = new UserCosmetic();
        $row->user = $user;
        $row->kind = $kind->value;
        $row->itemId = $itemId;
        $row->source = $source;
        $row->pricePaid = round($pricePaid, 2);
        $row->saveOrFail();

        return $row;
    }

    /** Take an item back; unequips it when it is priced (a free item stays wearable). */
    public static function revoke(User $user, CosmeticKind $kind, int $itemId): bool
    {
        $row = UserCosmetic::query()
            ->where(['user_id' => $user->id, 'kind' => $kind->value, 'item_id' => $itemId])
            ->fetchOne();

        if (!$row instanceof UserCosmetic) {
            return false;
        }

        db()->transaction(static function () use ($row, $user, $kind, $itemId): void {
            $row->deleteOrFail();

            $field = $kind->userField();
            $item = $kind->find($itemId);
            if ($user->{$field} === $itemId && ( $item === null || self::price($item) > 0 )) {
                $user->{$field} = null;
                $user->saveOrFail();
            }
        });

        return true;
    }

    /**
     * Buy an item with the user's balance. Idempotent under a user row lock: a second
     * call (double click, retry) finds the ownership row and charges nothing.
     *
     * @throws CosmeticUnavailableException unknown / disabled item or kind
     * @throws BalanceNotEnoughException    {@see BalanceNotEnoughException::getNeededSum()} is the shortfall
     *
     * @return array{status: 'purchased'|'owned'|'free', price: float}
     */
    public static function purchase(User $user, CosmeticKind $kind, int $itemId): array
    {
        $item = $kind->find($itemId);
        if ($item === null || !$item->active || !$kind->enabled()) {
            throw new CosmeticUnavailableException('Cosmetic is not available.');
        }

        $price = self::price($item);
        if ($price <= 0) {
            return ['status' => 'free', 'price' => 0.0];
        }

        $owned = ['status' => 'owned', 'price' => $price];

        if (self::owns($user, $kind, $item->id)) {
            return $owned;
        }

        try {
            // A revoked item can be bought again, so the purchase key is per attempt;
            // a double click is stopped by the ownership check under the buyer's lock.
            $row = Purchase::run(
                $user,
                $price,
                self::SOURCE,
                $kind->value . ':' . $item->id . ':' . $user->id . ':' . bin2hex(random_bytes(6)),
                static fn(): UserCosmetic => self::owns($user, $kind, $item->id)
                    ? throw new CosmeticUnavailableException('Cosmetic is already owned.')
                    : self::grant($user, $kind, $item->id, UserCosmetic::SOURCE_PURCHASE, $price),
                BalanceHistoryMeta::make()->itemId($item->id)->itemName($item->name)->set('kind', $kind->value),
                __('profile.shop.purchase_description', [
                    ':kind' => mb_strtolower(__($kind->label())),
                    ':name' => $item->name,
                ]),
            )->delivered;
        } catch (BalanceNotEnoughException|WalletException|CosmeticUnavailableException $e) {
            // The other click of a double click bought it: owned, whatever this one was refused for.
            if (self::owns($user, $kind, $item->id)) {
                return $owned;
            }

            throw $e;
        }

        try {
            events()->dispatch(new CosmeticPurchasedEvent($user, $row, $item->name), CosmeticPurchasedEvent::NAME);
        } catch (Throwable $e) {
            logs()->error('CosmeticPurchasedEvent listener failed: ' . $e->getMessage());
        }

        return ['status' => 'purchased', 'price' => $price];
    }

    /** Equip (or clear with null). False when the kind is off or the item is unknown, inactive or not owned. */
    public static function equip(User $user, CosmeticKind $kind, ?int $itemId): bool
    {
        if (!$kind->enabled()) {
            return false;
        }

        $field = $kind->userField();

        if ($itemId !== null) {
            $item = $kind->find($itemId);
            if ($item === null || !self::isAvailableTo($user, $kind, $item)) {
                return false;
            }
        }

        $user->{$field} = $itemId;
        $user->saveOrFail();

        return true;
    }

    /**
     * Picker payload: every active item of a kind with price and the user's rights.
     *
     * @return list<array{id: int, name: string, image: string, class: string, price: float, free: bool, owned: bool, equippable: bool, equipped: bool}>
     */
    public static function catalog(User $user, CosmeticKind $kind): array
    {
        $owned = self::ownedIds($user, $kind);
        $equipped = $user->{$kind->userField()};
        $query = $kind->query()->where('active', true);
        $query = $kind === CosmeticKind::NickStyle
            ? $query->orderBy('sort', 'ASC')->orderBy('name', 'ASC')
            : $query->orderBy('name', 'ASC');

        $out = [];
        foreach ($query->fetchAll() as $item) {
            $price = self::price($item);
            $isOwned = isset($owned[$item->id]);
            $out[] = [
                'id' => $item->id,
                'name' => $item->name,
                'image' => $item instanceof NicknameStyle ? '' : $item->imageUrl(),
                'class' => $item instanceof NicknameStyle ? $item->cssClass() : '',
                'price' => $price,
                'free' => $price <= 0,
                'owned' => $isOwned,
                'equippable' => $price <= 0 || $isOwned,
                'equipped' => $equipped === $item->id,
            ];
        }

        return $out;
    }

    /**
     * Owners and revenue per item for admin lists.
     *
     * @param list<int> $ids
     *
     * @return array<int, array{owners: int, revenue: float}>
     */
    public static function stats(CosmeticKind $kind, array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        $query = UserCosmetic::query()->buildQuery();
        $query->columns(['item_id', new Fragment('COUNT(*) as owners'), new Fragment('SUM(price_paid) as revenue')]);
        $query->where('kind', $kind->value);
        $query->where('item_id', 'in', $ids);
        $query->groupBy('item_id');

        $out = [];
        foreach ($query->fetchAll() as $row) {
            $out[(int) $row['item_id']] = ['owners' => (int) $row['owners'], 'revenue' => (float) $row['revenue']];
        }

        // A free item is worn without a purchase row: its wearers count as owners too.
        $column = 'u.' . strtolower((string) preg_replace('/[A-Z]/', '_$0', $kind->userField()));
        $wearers = db()
            ->select([$column . ' AS item_id', new Fragment('COUNT(*) AS wearers')])
            ->from('users AS u')
            ->leftJoin('user_cosmetics', 'uc')
            ->on('uc.user_id', 'u.id')
            ->on('uc.item_id', $column)
            ->onWhere('uc.kind', $kind->value)
            ->where($column, 'IN', new Parameter($ids))
            ->where('uc.user_id', null)
            ->groupBy($column);
        foreach ($wearers->fetchAll() as $row) {
            $id = (int) $row['item_id'];
            $out[$id] ??= ['owners' => 0, 'revenue' => 0.0];
            $out[$id]['owners'] += (int) $row['wearers'];
        }

        return $out;
    }

    /** @return array{sales: int, revenue: float} purchases of one kind */
    public static function totals(CosmeticKind $kind): array
    {
        $query = UserCosmetic::query()->buildQuery();
        $query->columns([new Fragment('COUNT(*) as sales'), new Fragment('COALESCE(SUM(price_paid), 0) as revenue')]);
        $query->where(['kind' => $kind->value, 'source' => UserCosmetic::SOURCE_PURCHASE]);
        $row = $query->fetchAll()[0] ?? [];

        return ['sales' => (int) ( $row['sales'] ?? 0 ), 'revenue' => (float) ( $row['revenue'] ?? 0 )];
    }
}
