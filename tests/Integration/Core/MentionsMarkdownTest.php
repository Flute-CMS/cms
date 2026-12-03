<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\Database\Entities\User;
use Flute\Core\Markdown\Mentions;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class MentionsMarkdownTest extends IntegrationTestCase
{
    public function test_rendered_markdown_links_known_logins_in_text_only(): void
    {
        $this->bootApp();
        $html = markdown()->parse(
            "Thanks @bob, ask @nobody.\n\n`@bob in code` and [@bob](https://example.test/x) <script>@bob</script>\n\n    @bob indented",
            true,
        );

        $out = Mentions::linked($html, ['bob' => self::user(7, 'Bob')]);

        // The escaped tag is text: its login is linked, the tag stays text.
        self::assertSame(2, substr_count($out, 'class="mention"'));
        self::assertMatchesRegularExpression(
            '#Thanks <a class="mention" href="[^"]*/7">@Bob</a>, ask @nobody\.#',
            $out,
        );
        self::assertStringContainsString('<code>@bob in code</code>', $out);
        self::assertStringContainsString('<pre><code>@bob indented', $out);
        self::assertStringContainsString('>@bob</a>', $out);
        self::assertStringNotContainsString('<script>', $out);
        self::assertStringContainsString('&lt;script&gt;<a class="mention"', $out);
        self::assertSame($html, Mentions::linked($html, []));
    }

    public function test_text_around_a_link_stays_escaped(): void
    {
        $this->bootApp();

        $out = Mentions::linked('<p>&lt;b&gt; @ann_1. &amp; é</p>', ['ann_1' => self::user(3, 'ann_1')]);

        self::assertMatchesRegularExpression(
            '#^<p>&lt;b&gt; <a class="mention" href="[^"]*/3">@ann_1</a>\. &amp; é</p>$#u',
            $out,
        );
    }

    private static function user(int $id, string $login): User
    {
        $user = new User();
        $user->id = $id;
        $user->login = $login;

        return $user;
    }
}
