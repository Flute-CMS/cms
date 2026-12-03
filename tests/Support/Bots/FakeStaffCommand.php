<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Bots;

use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\StaffCommand;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\User;

/** `/tgstaff`: a staff command serving whom `$serves` says. */
final class FakeStaffCommand implements BotCommand, StaffCommand
{
    public static bool $serves = false;

    public function name(): string
    {
        return 'tgstaff';
    }

    public function description(): string
    {
        return 'tgstaff';
    }

    public function options(): array
    {
        return [];
    }

    public function permission(): ?string
    {
        return null;
    }

    public function needsAccount(): bool
    {
        return true;
    }

    public function availableTo(User $user): bool
    {
        return self::$serves;
    }

    public function handle(BotRequest $request): BotReply
    {
        return BotReply::make('Staff');
    }
}
