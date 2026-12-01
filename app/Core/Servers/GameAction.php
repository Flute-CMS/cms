<?php

declare(strict_types = 1);

namespace Flute\Core\Servers;

/**
 * The site-to-server vocabulary of GameLink. A module's own action is not a case here: it is registered with GameActions::register().
 */
enum GameAction: string
{
    case GroupAdd = 'group.add';
    case GroupRemove = 'group.remove';
    case BanApply = 'ban.apply';
    case BanLift = 'ban.lift';
    case CommsMute = 'comms.mute';
    case CommsGag = 'comms.gag';
    case CommsUnblock = 'comms.unblock';
    case Kick = 'player.kick';
    case MessagePlayer = 'message.player';
    case MessageBroadcast = 'message.broadcast';
    case MessageTitle = 'message.title';
    case Notify = 'notify.player';
    case EconomyDeposit = 'economy.deposit';
    case EconomyWithdraw = 'economy.withdraw';
    case AdminReload = 'admin.reload';
    case VipReload = 'vip.reload';
    case MenuRefresh = 'menu.refresh';
    case Raw = 'raw';

    /** First name segments a module action may not use. */
    public const RESERVED = [
        'group',
        'ban',
        'comms',
        'player',
        'message',
        'notify',
        'economy',
        'admin',
        'vip',
        'menu',
        'raw',
    ];

    public function needsPlayer(): bool
    {
        return match ($this) {
            self::MessageBroadcast, self::AdminReload, self::VipReload, self::MenuRefresh, self::Raw => false,
            default => true,
        };
    }

    /** Seconds a queued action stays deliverable; null = it must arrive whenever the server returns. */
    public function defaultTtl(): ?int
    {
        return match ($this) {
            self::Kick, self::MessageTitle => 120,
            self::MessageBroadcast, self::MenuRefresh => 300,
            self::MessagePlayer, self::Notify, self::AdminReload, self::VipReload => 600,
            default => null,
        };
    }

    public function defaultRequireOnline(): bool
    {
        return match ($this) {
            self::Kick, self::MessagePlayer, self::MessageTitle, self::Notify => true,
            default => false,
        };
    }

    /** @return list<string> */
    public function requiredArgs(): array
    {
        return match ($this) {
            self::GroupAdd, self::GroupRemove => ['group'],
            self::BanApply, self::CommsMute, self::CommsGag => ['reason', 'duration'],
            self::CommsUnblock => ['type'],
            self::Kick => ['reason'],
            self::MessagePlayer, self::MessageBroadcast => ['text'],
            self::MessageTitle => ['title'],
            self::Notify => ['title', 'text'],
            self::EconomyDeposit, self::EconomyWithdraw => ['amount'],
            self::Raw => ['command'],
            default => [],
        };
    }
}
