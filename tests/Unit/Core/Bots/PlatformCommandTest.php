<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Bots;

use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\PlatformCommand;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\Bots\FakeOnlineCommand;
use PHPUnit\Framework\TestCase;

final class PlatformCommandTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
        require_once dirname(__DIR__, 3) . '/Support/logs_stub.php';
    }

    public function test_a_command_of_one_platform_is_neither_listed_nor_run_on_another(): void
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::BOT_COMMAND, new FakeOnlineCommand());
        $registry->add(SurfaceKeys::BOT_COMMAND, new class implements BotCommand, PlatformCommand {
            public function platforms(): array
            {
                return [BotRequest::DISCORD];
            }

            public function name(): string
            {
                return 'link';
            }

            public function description(): string
            {
                return 'Link a Discord account';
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
                return false;
            }

            public function handle(BotRequest $request): BotReply
            {
                return BotReply::make('Linked');
            }
        });
        $commands = new BotCommands($registry, []);

        self::assertSame(['online'], array_column($commands->listed(BotRequest::TELEGRAM), 'name'));
        self::assertSame(['online', 'link'], array_column($commands->listed(BotRequest::DISCORD), 'name'));
        self::assertNull($commands->find('link', BotRequest::TELEGRAM));
        self::assertSame('Linked', $commands->run(new BotRequest(BotRequest::DISCORD, null, '1', 'link'))->title);
        self::assertNotSame('Linked', $commands->run(new BotRequest(BotRequest::TELEGRAM, null, '1', 'link'))->title);
    }
}
