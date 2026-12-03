<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Admin\Packages\Bots\Pages\BotCommandsPage;
use Flute\Admin\Packages\Bots\Support\BotCommandSettings;
use Flute\Admin\Packages\Bots\Surfaces\BotCommandEditSurface;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Support\AdminUI;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Values\BotRequest;
use Flute\Core\Database\DatabaseConnection;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BotCommandsAdminTest extends IntegrationTestCase
{
    protected function tearDown(): void
    {
        if (function_exists('config')) {
            config()->set('bots', ['commands' => [], 'greeting' => []]);
            config()->saveOne('bots');
            BotCommandSettings::synced();
        }

        parent::tearDown();
    }

    public function test_the_screen_lists_every_command_with_its_controls_and_says_when_the_menu_is_stale(): void
    {
        $this->boot();

        $html = $this->render();
        self::assertStringContainsString('/help', $html);
        self::assertStringContainsString('/online', $html);
        self::assertStringContainsString('data-flute-action="toggleBotCommand"', $html);
        self::assertStringContainsString('data-flute-action="setBotPlatforms"', $html);
        self::assertStringContainsString('data-flute-action="toggleBotGreeting"', $html);
        self::assertStringContainsString('/admin/bots"', $html);
        self::assertStringNotContainsString('data-flute-component="bots-menu-stale"', $html);

        $this->act('toggleBotCommand', ['id' => 'online']);
        self::assertStringContainsString('data-flute-component="bots-menu-stale"', $this->render());
    }

    public function test_a_switch_turns_a_command_off_and_back_without_leaving_an_override(): void
    {
        $this->boot();
        $commands = app(BotCommands::class);

        self::assertTrue($this->act('toggleBotCommand', ['id' => 'online'])->isOk());
        self::assertSame(['enabled' => false], config('bots.commands.online'));
        self::assertNull($commands->find('online', BotRequest::TELEGRAM));

        $this->act('toggleBotCommand', ['id' => 'online']);
        self::assertArrayNotHasKey('online', (array) config('bots.commands'));
        self::assertNotNull($commands->find('online', BotRequest::TELEGRAM));

        $this->act('toggleBotCommand', ['id' => 'help']);
        self::assertTrue($commands->enabled('help'), 'help stays on');
    }

    public function test_platforms_and_the_greeting_are_stored_only_when_they_differ(): void
    {
        $this->boot();
        $commands = app(BotCommands::class);

        $this->act('setBotPlatforms', ['id' => 'online', 'platforms' => 'telegram']);
        self::assertSame(['telegram'], $commands->platformsOf('online'));
        $this->act('setBotPlatforms', ['id' => 'online', 'platforms' => 'both']);
        self::assertArrayNotHasKey('online', (array) config('bots.commands'));

        $this->act('toggleBotGreeting', ['id' => 'online']);
        self::assertFalse($commands->featured('online'));
        self::assertSame(['featured' => false], config('bots.commands.online'));

        $this->act('toggleBotGreeting', ['id' => 'balance']);
        $this->act('saveBotGreeting', ['sortable' => json_encode([['id' => 'balance'], ['id' => 'me']])]);
        self::assertSame(['balance', 'me'], array_slice($commands->greeting(), 0, 2));
    }

    public function test_the_edit_form_checks_the_name_and_saves_name_and_description(): void
    {
        $this->boot();
        $commands = app(BotCommands::class);
        $save = static fn(string $name): ActionResult => BotCommandEditSurface::save(
            new PageContext(
                [
                    'id' => 'online',
                    'command_name' => $name,
                    'command_description' => 'Who is in',
                ],
                [],
                static fn(): bool => true,
            ),
        );

        foreach (['Bad name', 'start', 'help', 'me'] as $refused) {
            self::assertFalse($save($refused)->isOk(), $refused);
        }
        self::assertArrayNotHasKey('online', (array) config('bots.commands'));

        self::assertTrue($save('who')->isOk());
        self::assertSame('online', $commands->keyOf('who', BotRequest::DISCORD));
        self::assertNull($commands->keyOf('online', BotRequest::DISCORD));
        self::assertSame('Who is in', $commands->describe('online'));

        $save('');
        self::assertSame('online', $commands->nameOf('online'));
    }

    public function test_the_screen_its_actions_and_its_form_need_the_bots_permission(): void
    {
        $this->boot();
        $denied = new PageContext([], [], static fn(): bool => false);
        $page = new BotCommandsPage();

        self::assertSame('admin.socials', $page->permission());
        foreach ([
            'toggleBotCommand',
            'setBotPlatforms',
            'toggleBotGreeting',
            'saveBotGreeting',
            'syncBotMenus',
        ] as $name) {
            $action = $page->actions($denied)->get($name);
            self::assertNotNull($action, $name);
            self::assertFalse($action->isAuthorized($denied), $name);
        }
        self::assertFalse(( new BotCommandEditSurface() )->authorize($denied));
        self::assertFalse(
            (new BotCommandEditSurface())
                ->actions($denied)
                ->get('save')
                ?->isAuthorized($denied),
        );
    }

    private function boot(): void
    {
        $app = $this->bootApp('/admin/bots');
        $app->get(DatabaseConnection::class)->getOrm();
        template()->addNamespace('admin', path('app/Core/Modules/Admin/Resources/views'));
        template()->addNamespace('admin-bots', path('app/Core/Modules/Admin/Packages/Bots/Resources/views'));
        config()->set('bots', ['commands' => [], 'greeting' => []]);
        BotCommandSettings::synced();
    }

    private function render(): string
    {
        return AdminUI::renderer()->render(( new BotCommandsPage() )->schema(
            new PageContext([], [], static fn(): bool => true),
        ));
    }

    /** @param array<string, mixed> $input */
    private function act(string $name, array $input): ActionResult
    {
        $ctx = new PageContext($input, [], static fn(): bool => true);
        $action = ( new BotCommandsPage() )->actions($ctx)->get($name);
        self::assertNotNull($action);

        return $action->run($ctx, static fn(mixed $handler): mixed => is_string($handler) ? app($handler) : $handler);
    }
}
