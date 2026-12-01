<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\AvatarFrame;
use Flute\Core\Database\Entities\BalanceHistory;
use Flute\Core\Database\Entities\PurchaseRecord;
use Flute\Core\Database\Entities\User;
use Flute\Core\Database\Entities\UserCosmetic;
use Flute\Core\Enums\CosmeticKind;
use Flute\Core\Exceptions\BalanceNotEnoughException;
use Flute\Core\Exceptions\CosmeticUnavailableException;
use Flute\Core\Services\CosmeticShopService;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class CosmeticShopIntegrationTest extends IntegrationTestCase
{
    private ?User $user = null;

    /** @var list<AvatarFrame> */
    private array $frames = [];

    public function test_purchase_debits_once_and_grants_ownership(): void
    {
        $this->boot(100.0);
        $frame = $this->frame(40.0);

        $first = CosmeticShopService::purchase($this->user, CosmeticKind::ProfileFrame, $frame->id);
        $second = CosmeticShopService::purchase($this->user, CosmeticKind::ProfileFrame, $frame->id);

        self::assertSame('purchased', $first['status']);
        self::assertSame('owned', $second['status']);
        self::assertSame(60.0, round($this->reload()->balance, 2));
        self::assertTrue(CosmeticShopService::owns($this->user, CosmeticKind::ProfileFrame, $frame->id));

        $ledger = BalanceHistory::query()->where(['user_id' => $this->user->id])->fetchAll();
        self::assertCount(1, $ledger);
        self::assertSame(-40.0, round($ledger[0]->amount, 2));
        self::assertSame(CosmeticShopService::SOURCE, $ledger[0]->source);
    }

    public function test_insufficient_balance_charges_nothing_and_reports_shortfall(): void
    {
        $this->boot(10.0);
        $frame = $this->frame(25.5);

        try {
            CosmeticShopService::purchase($this->user, CosmeticKind::ProfileFrame, $frame->id);
            self::fail('Expected BalanceNotEnoughException');
        } catch (BalanceNotEnoughException $e) {
            self::assertSame(15.5, round($e->getNeededSum(), 2));
        }

        self::assertSame(10.0, round($this->reload()->balance, 2));
        self::assertFalse(CosmeticShopService::owns($this->user, CosmeticKind::ProfileFrame, $frame->id));
        self::assertCount(0, BalanceHistory::query()->where(['user_id' => $this->user->id])->fetchAll());
    }

    public function test_equip_requires_ownership_for_paid_items_and_rejects_bad_ids(): void
    {
        $this->boot(0.0);
        $paid = $this->frame(50.0);
        $free = $this->frame(0.0);
        $disabled = $this->frame(0.0, active: false);
        $avatarKind = $this->frame(0.0, kind: AvatarFrame::KIND_AVATAR);

        self::assertFalse(CosmeticShopService::equip($this->user, CosmeticKind::ProfileFrame, $paid->id));
        self::assertFalse(CosmeticShopService::equip($this->user, CosmeticKind::ProfileFrame, $disabled->id));
        self::assertFalse(CosmeticShopService::equip($this->user, CosmeticKind::ProfileFrame, $avatarKind->id));
        self::assertFalse(CosmeticShopService::equip($this->user, CosmeticKind::ProfileFrame, 999_999_999));
        self::assertNull($this->reload()->profileFrameId);

        self::assertTrue(CosmeticShopService::equip($this->user, CosmeticKind::ProfileFrame, $free->id));
        self::assertSame($free->id, $this->reload()->profileFrameId);

        $this->expectException(CosmeticUnavailableException::class);
        CosmeticShopService::purchase($this->user, CosmeticKind::ProfileFrame, $disabled->id);
    }

    public function test_grant_allows_equip_and_revoke_unequips(): void
    {
        $this->boot(0.0);
        $paid = $this->frame(70.0);

        CosmeticShopService::grant($this->user, CosmeticKind::ProfileFrame, $paid->id);
        CosmeticShopService::grant($this->user, CosmeticKind::ProfileFrame, $paid->id);
        self::assertSame(1, (int) UserCosmetic::query()->where(['user_id' => $this->user->id])->count());

        self::assertTrue(CosmeticShopService::equip($this->user, CosmeticKind::ProfileFrame, $paid->id));
        self::assertTrue(CosmeticShopService::revoke($this->user, CosmeticKind::ProfileFrame, $paid->id));
        self::assertNull($this->reload()->profileFrameId);
        self::assertFalse(CosmeticShopService::equip($this->user, CosmeticKind::ProfileFrame, $paid->id));
        self::assertFalse(CosmeticShopService::revoke($this->user, CosmeticKind::ProfileFrame, $paid->id));
    }

    protected function tearDown(): void
    {
        if ($this->user !== null) {
            foreach (UserCosmetic::query()->where(['user_id' => $this->user->id])->fetchAll() as $row) {
                $row->delete();
            }
            foreach (PurchaseRecord::query()->where(['user_id' => $this->user->id])->fetchAll() as $row) {
                $row->delete();
            }
            foreach (BalanceHistory::query()->where(['user_id' => $this->user->id])->fetchAll() as $row) {
                $row->delete();
            }
            $this->user->delete();
        }

        foreach ($this->frames as $frame) {
            $frame->delete();
        }

        parent::tearDown();
    }

    private function boot(float $balance): void
    {
        $this->bootApp()->get(DatabaseConnection::class)->getOrm();

        $user = new User();
        $user->name = 'PHPUnit Cosmetics';
        $user->email = 'phpunit_cos_' . bin2hex(random_bytes(6)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->balance = $balance;
        $user->saveOrFail();

        $this->user = $user;
    }

    private function frame(float $price, bool $active = true, string $kind = AvatarFrame::KIND_PROFILE): AvatarFrame
    {
        $frame = new AvatarFrame();
        $frame->name = 'phpunit-frame';
        $frame->image = 'assets/img/profile-frames/starter/sakura.svg';
        $frame->kind = $kind;
        $frame->price = $price;
        $frame->active = $active;
        $frame->saveOrFail();

        return $this->frames[] = $frame;
    }

    private function reload(): User
    {
        $user = User::query()->where('id', $this->user->id)->fetchOne();
        self::assertInstanceOf(User::class, $user);

        return $user;
    }
}
