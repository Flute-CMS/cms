<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Bots;

use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class BotCommandsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
        require_once dirname(__DIR__, 3) . '/Support/logs_stub.php';
    }

    public function test_a_failed_plain_call_offers_a_retry_and_a_pressed_button_only_help(): void
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::BOT_COMMAND, new class implements BotCommand {
            public function name(): string
            {
                return 'boom';
            }

            public function description(): string
            {
                return 'boom';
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
                throw new RuntimeException('down');
            }
        });
        $commands = new BotCommands($registry, []);

        $plain = $commands->run(new BotRequest(BotRequest::TELEGRAM, null, '1', 'boom'));
        $pressed = $commands->run(new BotRequest(BotRequest::TELEGRAM, null, '1', 'boom', [], 'confirm'));

        self::assertSame(['boom', 'help'], self::targets($plain));
        self::assertSame(['help'], self::targets($pressed), 'a pressed button may have changed something');
    }

    public function test_a_command_button_comes_back_as_the_command_itself(): void
    {
        $button = BotButton::command('Online', 'online');

        self::assertSame(
            ['command' => 'online', 'button' => null, 'args' => []],
            BotCallback::decode(BotCallback::encode((string) $button->command, (string) $button->name)),
        );
    }

    /** @return list<?string> */
    private static function targets(BotReply $reply): array
    {
        return array_map(static fn(BotButton $b): ?string => $b->command, $reply->buttons[0] ?? []);
    }
}
