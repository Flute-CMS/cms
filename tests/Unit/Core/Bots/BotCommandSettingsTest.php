<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Bots;

use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Contracts\BotCommand;
use Flute\Core\Bots\Contracts\Featured;
use Flute\Core\Bots\Contracts\PlatformCommand;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\Entities\User;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\Bots\FakeStaffCommand;
use PHPUnit\Framework\TestCase;

final class BotCommandSettingsTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
        require_once dirname(__DIR__, 3) . '/Support/logs_stub.php';
    }

    public function test_a_switched_off_command_is_not_run_listed_nor_typed(): void
    {
        $commands = self::commands(['commands' => ['shop' => ['enabled' => false]]]);

        self::assertNull($commands->find('shop'));
        self::assertNull($commands->keyOf('shop', BotRequest::TELEGRAM));
        self::assertNotContains('shop', array_column($commands->listed(BotRequest::DISCORD), 'key'));
        self::assertSame('bots.errors.off', self::said($commands->run(self::call('shop'))));
        self::assertArrayNotHasKey('shop', $commands->offered(null, BotRequest::TELEGRAM)['public']);
    }

    public function test_help_cannot_be_switched_off(): void
    {
        $commands = self::commands(['commands' => ['help' => ['enabled' => false, 'platforms' => ['discord']]]]);

        self::assertNotNull($commands->find('help', BotRequest::TELEGRAM));
    }

    public function test_a_platform_choice_narrows_where_it_works_but_never_widens_it(): void
    {
        $commands = self::commands([
            'commands' => [
                'shop' => ['platforms' => ['telegram']],
                'link' => ['platforms' => ['telegram']],
            ],
        ]);

        self::assertNotNull($commands->find('shop', BotRequest::TELEGRAM));
        self::assertNull($commands->find('shop', BotRequest::DISCORD));
        self::assertSame(['discord'], $commands->platformsOf('link'), 'link knows Discord only');
        self::assertSame('bots.errors.off', self::said($commands->run(self::call('shop', BotRequest::DISCORD))));
    }

    public function test_a_renamed_command_answers_to_its_new_name_only_and_old_buttons_keep_working(): void
    {
        $commands = self::commands(['commands' => ['shop' => ['name' => 'store']]]);

        self::assertSame('shop', $commands->keyOf('store', BotRequest::TELEGRAM));
        self::assertSame('shop', $commands->keyOf('STORE', BotRequest::DISCORD));
        self::assertNull($commands->keyOf('shop', BotRequest::TELEGRAM));
        self::assertContains('store', array_column($commands->listed(BotRequest::DISCORD), 'name'));

        $old = BotCallback::decode(BotCallback::encode('shop', BotCallback::RUN));
        self::assertSame('Shop', self::said($commands->run(self::call((string) $old['command']))));
    }

    public function test_a_custom_name_that_clashes_falls_back_to_the_key(): void
    {
        $commands = self::commands([
            'commands' => [
                'shop' => ['name' => 'top'],
                'top' => ['name' => 'best'],
                'online' => ['name' => 'best'],
                'link' => ['name' => 'connect'],
            ],
        ]);

        self::assertSame('top', $commands->nameOf('top'), 'two want best: both keep their keys');
        self::assertSame('online', $commands->nameOf('online'));
        self::assertSame('shop', $commands->nameOf('shop'), 'top is taken again by its own command');
        self::assertSame('connect', $commands->nameOf('link'));
    }

    public function test_a_name_is_checked_for_form_reserved_words_and_other_commands(): void
    {
        $commands = self::commands(['commands' => ['top' => ['name' => 'best']]]);

        self::assertSame('format', $commands->refusesName('shop', 'Bad Name'));
        self::assertSame('format', $commands->refusesName('shop', str_repeat('a', 33)));
        self::assertSame('reserved', $commands->refusesName('shop', 'start'));
        self::assertSame('reserved', $commands->refusesName('shop', 'cancel'));
        self::assertSame('taken', $commands->refusesName('shop', 'help'));
        self::assertSame('taken', $commands->refusesName('shop', 'best'));
        self::assertSame('taken', $commands->refusesName('shop', 'top'), 'another command\'s key stays its own');
        self::assertNull($commands->refusesName('shop', 'store_2'));
        self::assertNull($commands->refusesName('top', 'best'), 'its own name again');
    }

    public function test_an_empty_own_description_falls_back_to_the_commands(): void
    {
        $commands = self::commands(['commands' => ['shop' => ['description' => []]]]);

        self::assertSame('Shop desc', $commands->describe('shop'));
    }

    public function test_the_greeting_takes_featured_commands_in_the_admins_order(): void
    {
        $plain = self::commands([]);
        self::assertSame(['online', 'shop'], self::targets($plain->shortcuts(null, BotRequest::TELEGRAM)));

        $set = self::commands([
            'commands' => ['online' => ['featured' => false], 'top' => ['featured' => true]],
            'greeting' => ['top', 'shop'],
        ]);
        self::assertSame(['top', 'shop'], self::targets($set->shortcuts(null, BotRequest::TELEGRAM)));
        self::assertSame(['top', 'shop'], array_slice(array_keys($set->offered(null, '')['public']), 0, 2));
    }

    public function test_a_button_to_a_switched_off_command_is_not_drawn(): void
    {
        $commands = self::commands(['commands' => ['top' => ['enabled' => false]]]);

        $reply = $commands->run(self::call('shop'));

        self::assertSame(['help'], self::targets(array_merge(...$reply->buttons)));
    }

    public function test_a_staff_command_is_offered_only_to_whom_it_serves_and_judges_each_call_itself(): void
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::BOT_COMMAND, new FakeStaffCommand());
        $commands = new BotCommands($registry, []);
        $command = $commands->find('tgstaff', BotRequest::TELEGRAM);
        self::assertNotNull($command);

        FakeStaffCommand::$serves = false;
        self::assertFalse(BotCommands::allows($command, new User()));
        self::assertNull($commands->refuses(new BotRequest(BotRequest::TELEGRAM, new User(), '1', 'tgstaff')));

        FakeStaffCommand::$serves = true;
        self::assertTrue(BotCommands::allows($command, new User()));
    }

    /** @param array<string, mixed> $settings */
    private static function commands(array $settings): BotCommands
    {
        $registry = new SurfaceRegistry();
        $registry->add(SurfaceKeys::BOT_COMMAND, self::command('help'));
        $registry->add(SurfaceKeys::BOT_COMMAND, self::command('online', rank: 10));
        $registry->add(SurfaceKeys::BOT_COMMAND, self::command('shop', rank: 20));
        $registry->add(SurfaceKeys::BOT_COMMAND, self::command('top'));
        $registry->add(SurfaceKeys::BOT_COMMAND, self::command('link', ['discord']));

        return new BotCommands($registry, $settings);
    }

    /** @param ?list<string> $platforms */
    private static function command(string $name, ?array $platforms = null, ?int $rank = null): BotCommand
    {
        $plain = new class($name) implements BotCommand {
            public function __construct(
                private readonly string $key,
            ) {
            }

            public function name(): string
            {
                return $this->key;
            }

            public function description(): string
            {
                return ucfirst($this->key) . ' desc';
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
                return BotReply::make(ucfirst($this->key))->buttons(
                    BotButton::command('Top', 'top'),
                    BotButton::command('Help', 'help'),
                );
            }
        };

        if ($platforms !== null) {
            return new class($plain, $platforms) implements BotCommand, PlatformCommand {
                /** @param list<string> $only */
                public function __construct(
                    private readonly BotCommand $inner,
                    private readonly array $only,
                ) {
                }

                public function platforms(): array
                {
                    return $this->only;
                }

                public function name(): string
                {
                    return $this->inner->name();
                }

                public function description(): string
                {
                    return $this->inner->description();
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
                    return $this->inner->handle($request);
                }
            };
        }

        if ($rank !== null) {
            return new class($plain, $rank) implements BotCommand, Featured {
                public function __construct(
                    private readonly BotCommand $inner,
                    private readonly int $at,
                ) {
                }

                public function rank(): int
                {
                    return $this->at;
                }

                public function name(): string
                {
                    return $this->inner->name();
                }

                public function description(): string
                {
                    return $this->inner->description();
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
                    return $this->inner->handle($request);
                }
            };
        }

        return $plain;
    }

    private static function call(string $name, string $platform = BotRequest::TELEGRAM): BotRequest
    {
        return new BotRequest($platform, null, '1', $name);
    }

    private static function said(BotReply $reply): string
    {
        return $reply->title !== '' ? $reply->title : implode(' ', $reply->text);
    }

    /**
     * @param list<BotButton> $buttons
     * @return list<?string>
     */
    private static function targets(array $buttons): array
    {
        return array_map(static fn(BotButton $button): ?string => $button->command, $buttons);
    }
}
