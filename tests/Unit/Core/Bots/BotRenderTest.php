<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Bots;

use DateTimeImmutable;
use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\Discord\DiscordForms;
use Flute\Core\Bots\Render\DiscordRenderer;
use Flute\Core\Bots\Render\TelegramRenderer;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Surfaces\Values\Field;
use PHPUnit\Framework\TestCase;

final class BotRenderTest extends TestCase
{
    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    private function reply(): BotReply
    {
        return BotReply::make('Servers <now>', 'Playing: 12 *players* @everyone')
            ->fact('Public #1', '12 / 32')
            ->fact('Since', '01.10.2026', new DateTimeImmutable('@1790000000'))
            ->tone(BotReply::TONE_GOOD)
            ->buttons(
                BotButton::press('Refresh', 'refresh', ['p' => '2'], BotButton::PRIMARY),
                BotButton::link('Site', 'https://example.test/'),
            );
    }

    public function test_telegram_rich_message_is_blocks_with_a_table_dates_and_styled_buttons(): void
    {
        $blocks = TelegramRenderer::rich($this->reply(), 'online')['blocks'];

        self::assertSame(['heading', 'paragraph', 'table', 'buttons'], array_column($blocks, 'type'));
        self::assertSame('Servers <now>', $blocks[0]['text'], 'block text is plain: nothing to escape');
        self::assertSame(1790000000, $blocks[2]['cells'][1][1]['text']['unix_time']);
        self::assertSame('primary', $blocks[3]['buttons'][0]['style']);
        self::assertSame('b:online:refresh:p=2', $blocks[3]['buttons'][0]['callback_data']);
        self::assertSame('https://example.test/', $blocks[3]['buttons'][1]['url']);
        self::assertArrayNotHasKey('style', $blocks[3]['buttons'][1]);
    }

    public function test_telegram_fallback_is_escaped_html_with_an_inline_keyboard(): void
    {
        $plain = TelegramRenderer::plain($this->reply(), 'online');

        self::assertSame('HTML', $plain['parse_mode']);
        self::assertStringContainsString('<b>Servers &lt;now&gt;</b>', $plain['text']);
        self::assertStringContainsString('<b>Public #1:</b> 12 / 32', $plain['text']);
        self::assertSame('Refresh', $plain['reply_markup']['inline_keyboard'][0][0]['text']);
    }

    public function test_discord_message_is_a_components_v2_container(): void
    {
        $message = DiscordRenderer::message($this->reply()->private(), 'online');

        self::assertSame(DiscordRenderer::FLAG_COMPONENTS_V2 | DiscordRenderer::FLAG_EPHEMERAL, $message['flags']);
        self::assertArrayNotHasKey('content', $message);
        $container = $message['components'][0];
        self::assertSame(17, $container['type']);
        self::assertSame(0x17C964, $container['accent_color']);
        self::assertSame([10, 14, 1], array_column($container['components'], 'type'));

        $text = $container['components'][0]['content'];
        self::assertStringContainsString('<t:1790000000:f>', $text);
        self::assertStringContainsString('\\*players\\*', $text, 'site text is not markup');
        self::assertStringNotContainsString('@everyone', $text, 'and pings nobody');

        $buttons = $container['components'][2]['components'];
        self::assertSame([1, 5], array_column($buttons, 'style'));
        self::assertSame('b:online:refresh:p=2', $buttons[0]['custom_id']);
    }

    public function test_discord_form_is_a_modal_of_labelled_inputs(): void
    {
        $modal = DiscordRenderer::modal(
            BotReply::ask(
                'Punish',
                'apply',
                [
                    new Field('term', 'Term', Field::SEGMENT, true, '1d', ['1d' => 'Day', '7d' => 'Week']),
                    new Field('reason', 'Reason', Field::SELECT, true, null, ['cheat' => 'Cheats']),
                    new Field('note', 'Note', Field::TEXTAREA),
                ],
                ['player' => '7'],
            ),
            'punish',
        );

        self::assertSame('b:punish:apply:player=7', $modal['custom_id']);
        self::assertSame([18, 18, 18], array_column($modal['components'], 'type'));
        self::assertSame(
            [21, 3, 4],
            array_map(static fn(array $c): int => $c['component']['type'], $modal['components']),
        );
        self::assertTrue($modal['components'][0]['component']['options'][0]['default']);
    }

    public function test_a_paged_discord_field_keeps_ticks_of_other_pages_and_clamps_its_page(): void
    {
        self::assertSame(['30', '2'], DiscordForms::pick(['1', '30'], ['1', '2', '3'], ['2', '99']));
        self::assertSame([0, 1, 1], [DiscordForms::page(-3, 30), DiscordForms::page(1, 30), DiscordForms::page(7, 30)]);

        $many = [];
        foreach (range(1, 30) as $id) {
            $many[$id] = 'Server ' . $id;
        }
        $field = new Field('server', 'Servers', Field::MULTI, true, [], $many);
        $step = DiscordRenderer::step('Grant', $field, DiscordRenderer::choices($field), 1, ['26', '3'], 'grant');
        [, $menu, $nav] = $step['components'][0]['components'];

        self::assertSame(['26', '27', '28', '29', '30'], array_column($menu['components'][0]['options'], 'value'));
        self::assertSame([true, false], array_slice(array_column($menu['components'][0]['options'], 'default'), 0, 2));
        self::assertSame(
            [DiscordForms::PAGE, DiscordForms::DONE, DiscordForms::CANCEL],
            array_map(
                static fn(array $button): ?string => BotCallback::decode($button['custom_id'])['button'] ?? null,
                $nav['components'],
            ),
            'the last page has no "next"',
        );
    }

    public function test_discord_form_asks_a_multi_field_a_toggle_and_a_term_with_menus(): void
    {
        $many = [];
        foreach (range(1, 30) as $id) {
            $many[$id] = 'Server ' . $id;
        }
        $modal = DiscordRenderer::modal(BotReply::ask('Grant', 'apply', [
            new Field('server', 'Servers', Field::MULTI, true, [1, 2], [1 => 'A', 2 => 'B', 3 => 'C']),
            new Field('replace', 'Replace', Field::TOGGLE),
            new Field('term', 'Term', Field::DURATION, true, 86400, [86400 => 'Day', 0 => 'Forever']),
            new Field('wide', 'Wide', Field::MULTI, false, null, $many, groups: ['EU' => range(1, 20)]),
            new Field('until', 'Until', Field::DURATION),
        ]), 'grant');
        [$servers, $replace, $term, $wide, $until] = array_column($modal['components'], 'component');

        self::assertSame([3, 1, 3], [$servers['type'], $servers['min_values'], $servers['max_values']]);
        self::assertSame([true, true, false], array_column($servers['options'], 'default'));
        self::assertSame([21, ['1', '0']], [$replace['type'], array_column($replace['options'], 'value')]);
        self::assertSame(['86400s', '0', DiscordForms::OTHER], array_column($term['options'], 'value'));
        self::assertTrue($term['options'][0]['default']);
        self::assertSame('#0', $wide['options'][0]['value'], 'past 25 options a group stands for its servers');
        self::assertCount(11, $wide['options']);
        self::assertSame(4, $until['type'], 'a term without presets is typed');
    }

    public function test_callback_round_trips_and_rejects_foreign_data(): void
    {
        self::assertSame(
            ['command' => 'online', 'button' => 'refresh', 'args' => ['p' => '2']],
            BotCallback::decode(BotCallback::encode('online', 'refresh', ['p' => '2'])),
        );
        self::assertNull(BotCallback::decode('x:online:refresh'));
        self::assertNull(BotCallback::decode('b:Bad Name:refresh'));
    }
}
