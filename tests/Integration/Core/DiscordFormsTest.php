<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\BotCommands;
use Flute\Core\Bots\Discord\DiscordForms;
use Flute\Core\Bots\Discord\DiscordInteractions;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Support\Bots\FakeWideCommand;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DiscordFormsTest extends IntegrationTestCase
{
    private const CALLER = '990000099';

    private DiscordInteractions $interactions;

    protected function setUp(): void
    {
        parent::setUp();
        $app = $this->bootApp('/');
        $registry = $app->get(SurfaceRegistry::class);
        $registry->add(SurfaceKeys::BOT_COMMAND, new FakeWideCommand());
        FakeWideCommand::$last = null;
        $this->interactions = new DiscordInteractions(new BotCommands($registry));
    }

    protected function tearDown(): void
    {
        cache()->delete('bots.discord.form.' . self::CALLER);
        parent::tearDown();
    }

    public function test_long_menus_are_paged_and_a_typed_term_follows_the_modal(): void
    {
        $step = $this->interactions->handle([
            'type' => 2,
            'user' => ['id' => self::CALLER],
            'data' => ['name' => 'wide'],
        ], null);
        self::assertSame(4, $step['type'], 'a menu that does not fit is asked as a message');
        [$menu, $nav] = self::rows($step);
        self::assertCount(25, $menu['options']);

        $page = $this->press(self::named($nav, DiscordForms::PAGE));
        self::assertSame(7, $page['type']);
        [$menu] = self::rows($page);
        self::assertSame(['26', '27', '28', '29', '30'], array_column($menu['options'], 'value'));

        $many = $this->press($menu['custom_id'], ['27']);
        [$menu, $nav] = self::rows($many);
        self::assertSame(60, ( $menu['max_values'] * 2 ) + 10, 'the second field: 25 of its 60 options a page');
        $this->press($menu['custom_id'], ['1', '2']);
        [, $nav] = self::rows($this->press(self::named($nav, DiscordForms::PAGE)));
        $ticked = $this->press($menu['custom_id'], ['30']);
        [, $nav] = self::rows($ticked);
        self::assertStringContainsString('3', self::label($nav, DiscordForms::DONE), 'ticks of every page are counted');

        $modal = $this->press(self::named($nav, DiscordForms::DONE));
        self::assertSame(9, $modal['type'], 'what fits is asked in one modal');
        $term = $modal['data']['components'][0]['component'];
        self::assertSame('term', $term['custom_id']);
        self::assertContains(DiscordForms::OTHER, array_column($term['options'], 'value'));

        $other = $this->submit($modal['data']['custom_id'], ['term' => DiscordForms::OTHER]);
        self::assertSame(4, $other['type']);
        self::assertNull(FakeWideCommand::$last, 'the command waits for the typed term');

        $typed = $this->press(self::named(
            $other['data']['components'][0]['components'][2]['components'],
            DiscordForms::TERM,
        ));
        self::assertSame(9, $typed['type']);
        self::assertSame(4, $typed['data']['components'][0]['component']['type'], 'the term is typed');

        $this->submit($typed['data']['custom_id'], ['term' => '2w']);
        $last = FakeWideCommand::$last;
        self::assertNotNull($last);
        self::assertSame('submit', $last->button);
        $args = $last->args;
        ksort($args);
        self::assertSame(['keep' => '1', 'many' => '1,2,30', 'pick' => '27', 'term' => '2w'], $args);
    }

    public function test_a_page_press_without_its_form_has_expired(): void
    {
        $response = $this->press(BotCallback::encode('wide', DiscordForms::PAGE, ['f' => 'pick', 'p' => '1']));

        self::assertSame(__('bots.errors.expired'), $response['data']['components'][0]['components'][0]['content']);
        self::assertNull(FakeWideCommand::$last);
    }

    /**
     * @param list<string> $values
     * @return array<string, mixed>
     */
    private function press(string $customId, array $values = []): array
    {
        return $this->interactions->handle([
            'type' => 3,
            'user' => ['id' => self::CALLER],
            'message' => ['id' => '1'],
            'data' => ['custom_id' => $customId] + ( $values === [] ? [] : ['values' => $values] ),
        ], null);
    }

    /**
     * @param array<string, string> $answers
     * @return array<string, mixed>
     */
    private function submit(string $customId, array $answers): array
    {
        $components = [];
        foreach ($answers as $name => $value) {
            $components[] = ['type' => 18, 'component' => ['custom_id' => $name, 'value' => $value]];
        }

        return $this->interactions->handle([
            'type' => 5,
            'user' => ['id' => self::CALLER],
            'data' => ['custom_id' => $customId, 'components' => $components],
        ], null);
    }

    /**
     * The menu and the buttons of a paged step.
     *
     * @param array<string, mixed> $response
     * @return array{0: array<string, mixed>, 1: list<array<string, mixed>>}
     */
    private static function rows(array $response): array
    {
        $inside = $response['data']['components'][0]['components'];

        return [$inside[1]['components'][0], $inside[2]['components']];
    }

    /** @param list<array<string, mixed>> $buttons */
    private static function named(array $buttons, string $name): string
    {
        foreach ($buttons as $button) {
            if (( BotCallback::decode((string) ( $button['custom_id'] ?? '' ))['button'] ?? null ) === $name) {
                return (string) $button['custom_id'];
            }
        }
        self::fail('No button ' . $name);
    }

    /** @param list<array<string, mixed>> $buttons */
    private static function label(array $buttons, string $name): string
    {
        foreach ($buttons as $button) {
            if (( $button['custom_id'] ?? '' ) === self::named($buttons, $name)) {
                return (string) $button['label'];
            }
        }

        return '';
    }
}
