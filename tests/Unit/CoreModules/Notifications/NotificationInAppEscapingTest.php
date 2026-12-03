<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\CoreModules\Notifications;

use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Markdown\Parser;
use Flute\Core\Modules\Notifications\Services\NotificationChannelDispatcher;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class NotificationInAppEscapingTest extends FluteTestCase
{
    /** @return iterable<string, array{string}> */
    public static function hostile(): iterable
    {
        yield 'tag' => ['<img src=x onerror=alert(1)>'];
        yield 'markdown link' => ['[x](http://evil.example/a)'];
        yield 'markdown image' => ['![x](http://evil.example/a.png)'];
        yield 'bare address' => ['http://evil.example/a'];
        yield 'emphasis' => ['**bold** _it_ `code`'];
        yield 'second paragraph' => ["first\n\n# heading"];
    }

    #[DataProvider('hostile')]
    public function test_a_value_stays_text_in_the_in_app_content(string $value): void
    {
        foreach (['Reward «{title}» revoked. {reason}', '<p>Reward «{title}» revoked. {reason}</p>'] as $content) {
            $html = $this->shown($content, ['title' => $value, 'reason' => $value]);

            self::assertDoesNotMatchRegularExpression('~<(img|a|strong|em|code|h1)\b~i', $html);
            self::assertSame('Reward «' . $value . '» revoked. ' . $value, html_entity_decode(
                strip_tags($html),
                ENT_QUOTES | ENT_HTML5,
            ));
        }
    }

    public function test_the_template_s_own_markdown_and_links_still_work(): void
    {
        $html = $this->shown('Topped up by **{amount}**, see [the wallet]({url}). {transaction_id} {missing}', [
            'amount' => '150.00 USD',
            'url' => 'https://example.test/wallet?a=1',
            'transaction_id' => 'tx_1_2',
        ]);

        self::assertStringContainsString('<strong>150.00 USD</strong>', $html);
        self::assertStringContainsString('<a href="https://example.test/wallet?a=1"', $html);
        self::assertStringContainsString('tx_1_2 {missing}', $html);
    }

    public function test_a_module_phrase_with_colon_placeholders_is_filled(): void
    {
        self::assertStringContainsString('Anna in «General» at 10:30 :missing', $this->shown(':author in «:channel» at 10:30 :missing', [
            'author' => 'Anna',
            'channel' => 'General',
        ]));
    }

    #[DataProvider('hostileAddresses')]
    public function test_a_value_in_a_link_or_a_picture_is_kept_only_as_a_safe_address(string $url): void
    {
        $template = new NotificationTemplate();
        $template->content = '[Open]({url}) ![pic]({url})';

        foreach ([
            NotificationChannelDispatcher::inAppContent($template, ['url' => $url], 'en'),
            $this->shown($template->content, ['url' => $url]),
        ] as $html) {
            self::assertDoesNotMatchRegularExpression('/(href|src)="(?!#")[^"]*"/i', $html, $html);
        }
    }

    /** @return iterable<string, array{string}> */
    public static function hostileAddresses(): iterable
    {
        yield 'script scheme' => ['javascript:alert(document.domain)'];
        yield 'scheme split by a tab' => ["java\tscript:alert(1)"];
        yield 'scheme as an entity' => ['javascript&colon;alert(1)'];
        yield 'data' => ['data:text/html,<script>alert(1)</script>'];
        yield 'protocol-relative' => ['//evil.test/x'];
        yield 'breaks out of the attribute' => ['" onmouseover="alert(1)'];
    }

    public function test_a_picture_from_a_value_is_only_one_of_this_site(): void
    {
        $template = new NotificationTemplate();
        $template->content = '![pic]({url})';
        $content = static fn(string $url): string => NotificationChannelDispatcher::inAppContent(
            $template,
            ['url' => $url],
            'en',
        );

        self::assertStringContainsString('src="#"', $content('https://evil.test/track.png'));
        self::assertStringContainsString('src="/uploads/a.png"', $content('/uploads/a.png'));
    }

    public function test_other_channels_keep_the_plain_text(): void
    {
        $template = new NotificationTemplate();
        $template->content = 'Reason: {reason}';

        self::assertSame('Reason: a < b & c', $template->getParsedContent(['reason' => 'a < b & c'], 'en'));
    }

    /**
     * What the notification list prints: the stored text goes through the parser once more there.
     *
     * @param array<string, mixed> $data
     */
    private function shown(string $content, array $data): string
    {
        $template = new NotificationTemplate();
        $template->content = $content;

        return ( new Parser() )->parse(NotificationChannelDispatcher::inAppContent($template, $data, 'en'));
    }
}
