<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Markdown;

use Flute\Core\Markdown\Parser;
use Flute\Tests\Support\FluteTestCase;

final class ParserTest extends FluteTestCase
{
    public function test_html_sanitizer_strips_mixed_xss_payloads_but_keeps_safe_content(): void
    {
        $parser = new Parser();

        $html = $parser->parse(<<<'HTML'
            <script>alert(1)</script>
            <p onclick="evil()" class="lead bad@class">Hello</p>
            <a href="java&#10;script:alert(1)" target="_top">bad link</a>
            <a href="//evil.test/x">protocol relative link</a>
            <a href="https://safe.test" target="_blank">safe link</a>
            <img src="data:image/svg+xml;base64,PHN2Zy8+" onerror="evil()" width="99999">
            <img src="//evil.test/tracker.png" alt="tracker">
            <img src="data:image/png;base64,AAAA" width="50%">
            <span style="color: #fff; background-image: url(javascript:evil); background-color: rgba(1, 2, 3, .5)">paint</span>
            <!--hidden-->
            HTML);

        self::assertStringNotContainsString('<script', $html);
        self::assertStringNotContainsString('onclick', $html);
        self::assertStringNotContainsString('javascript', strtolower($html));
        self::assertStringNotContainsString('svg+xml', strtolower($html));
        self::assertStringNotContainsString('onerror', $html);
        self::assertStringNotContainsString('width="99999"', $html);
        self::assertStringNotContainsString('href="//evil.test/x"', $html);
        self::assertStringNotContainsString('src="//evil.test/tracker.png"', $html);
        self::assertStringNotContainsString('background-image', $html);
        self::assertStringNotContainsString('<!--hidden-->', $html);

        self::assertStringContainsString('class="lead badclass"', $html);
        self::assertStringContainsString('href="https://safe.test"', $html);
        self::assertStringContainsString('target="_blank"', $html);
        self::assertStringContainsString('rel="noopener noreferrer"', $html);
        self::assertStringContainsString('src="data:image/png;base64,AAAA"', $html);
        self::assertStringContainsString('width="50%"', $html);
        self::assertStringContainsString('color: #fff', $html);
        self::assertStringContainsString('background-color: rgba(1, 2, 3, .5)', $html);
    }

    public function test_markdown_safe_mode_escapes_raw_html_before_sanitizing_output(): void
    {
        $parser = new Parser();

        $html = $parser->parseMarkdown('**ok** <img src=x onerror=alert(1)> [safe](https://safe.test)');

        self::assertStringContainsString('<strong>ok</strong>', $html);
        self::assertStringContainsString('&lt;img src=x onerror=alert(1)&gt;', $html);
        self::assertStringContainsString('<a href="https://safe.test">safe</a>', $html);
        self::assertStringNotContainsString('<img', $html);
    }

    public function test_sanitizer_root_id_does_not_whitelist_forbidden_tags(): void
    {
        $html = ( new Parser() )->parse('<p>x</p><script id="__sanitize_root__">alert(1)</script>');

        self::assertStringNotContainsString('<script', $html);
    }

    public function test_remote_images_become_links_only_when_asked(): void
    {
        $parser = new Parser();
        $text = <<<'HTML'
            <p>Look <img src="https://tracker.example/p.gif?u=42" alt="proof"> and
            <img src="/assets/uploads/own.webp" alt="own"> and
            <img src="data:image/png;base64,AAAA" alt="inline"></p>
            HTML;

        $default = $parser->parse($text);
        self::assertStringContainsString(
            '<img src="https://tracker.example/p.gif?u=42"',
            $default,
            'the default is unchanged',
        );

        $private = $parser->parse($text, remoteImages: false);
        self::assertStringNotContainsString('<img src="https://tracker.example', $private);
        self::assertStringContainsString(
            '<a href="https://tracker.example/p.gif?u=42" target="_blank" rel="noopener noreferrer nofollow">proof</a>',
            $private,
        );
        // Absolute once any test has defined the global url(), relative before; a function cannot be undefined.
        self::assertMatchesRegularExpression('~<img src="(?:https?://[^/"]+)?/assets/uploads/own\.webp"~', $private);
        self::assertStringContainsString('<img src="data:image/png;base64,AAAA"', $private);

        $markdown = $parser->parse('![shot](https://tracker.example/a.png)', remoteImages: false);
        self::assertStringNotContainsString('<img', $markdown);
        self::assertStringContainsString('>shot</a>', $markdown);

        self::assertStringContainsString(
            '<img',
            $parser->parse('![shot](https://tracker.example/a.png)'),
            'the option does not stick',
        );
    }

    public function test_the_moderator_queue_never_loads_a_picture_from_another_host(): void
    {
        $parser = new Parser();

        $html = $parser->parseMarkdown('![shot](https://tracker.example/a.png)', remoteImages: false);
        self::assertStringNotContainsString('<img', $html);
        self::assertStringContainsString('>shot</a>', $html);
        self::assertStringContainsString('<img', $parser->parseMarkdown('![shot](https://tracker.example/a.png)'));

        // What a queue source hands over was typed by a visitor.
        foreach (['record', 'evidence'] as $view) {
            $source = (string) file_get_contents(
                BASE_PATH . 'app/Themes/standard/views/partials/staff/' . $view . '.blade.php',
            );
            self::assertSame(1, preg_match_all('/markdown\(\)->parse\w*\((.*)\) !!}/', $source, $calls), $view);
            self::assertStringContainsString('remoteImages: false', $calls[1][0], $view);
        }
    }

    public function test_a_scheme_without_slashes_is_still_a_remote_image(): void
    {
        $parser = new Parser();

        foreach ([
            'https:evil.example/x.png',
            'http:evil.example/x.png',
            'https:/evil.example/x.png',
            " ht\ttps:evil.example/x.png",
        ] as $src) {
            $html = $parser->parse('<p><img src="' . $src . '"></p>', remoteImages: false);
            self::assertStringNotContainsString('<img', $html, $src);
        }
    }

    public function test_an_escaped_angle_bracket_is_the_character_and_never_a_tag(): void
    {
        $parser = new Parser();

        self::assertSame('<p>a&lt;b and c&gt;d</p>', $parser->parseMarkdown('a\\<b and c\\>d'));
        self::assertSame('<p>&lt;script>alert(1)&lt;/script></p>', $parser->parseMarkdown(
            '\\<script\\>alert(1)\\</script\\>',
            safe: false,
            setMarkupEscaped: false,
        ));
        self::assertSame('<p><code>a\\&lt;b</code></p>', $parser->parseMarkdown('`a\\<b`'), 'code keeps the backslash');
    }

    /**
     * A text is read as one format, whole: editor HTML if it opens with a block, Markdown otherwise.
     */
    public function test_editor_markup_is_html_and_a_typed_tag_inside_markdown_stays_text(): void
    {
        $parser = new Parser();

        self::assertSame('<p><strong>bold</strong> and <em>more</em></p>', $parser->parse('**bold** and *more*'));
        self::assertSame(
            '<p><strong>bold</strong> and &lt;strong onclick="x()"&gt;tag&lt;/strong&gt;</p>',
            $parser->parse('**bold** and <strong onclick="x()">tag</strong>'),
        );
        self::assertSame(
            '<p><strong>tag</strong> and **text**</p>',
            $parser->parse('<p><strong onclick="x()">tag</strong> and **text**</p>'),
        );
        // Markdown asked for by name escapes the tag instead.
        self::assertSame(
            '<p><strong>bold</strong> and &lt;strong&gt;tag&lt;/strong&gt;</p>',
            $parser->parseMarkdown('**bold** and <strong>tag</strong>'),
        );
    }

    /** A picture with a relative address is asked from this site and tells no one else who opened the page. */
    public function test_a_relative_image_stays_a_picture_even_where_remote_ones_become_links(): void
    {
        $parser = new Parser();

        foreach ([
            '<p><img src="/uploads/a.png" onerror="x()"></p>',
            '<p><img src="a.png"></p>',
            '![a](/uploads/a.png)',
        ] as $text) {
            $html = $parser->parse($text, remoteImages: false);
            self::assertStringContainsString('<img', $html, $text);
            self::assertStringNotContainsString('onerror', $html);
        }
        self::assertStringNotContainsString(
            'evil.example',
            $parser->parse('<p><img src="//evil.example/a.png"></p>'),
            'an address without a scheme is another host: it is dropped whatever was asked',
        );
    }

    /** User Markdown with tags in it: everything renders as Markdown, nothing of the tags runs. */
    public function test_user_markdown_with_tags_renders_and_no_vector_survives(): void
    {
        $parser = new Parser();
        $vectors = [
            '**Hi** <img src=x onerror=alert(1)>',
            'text <script>alert(1)</script>',
            '[x](javascript:alert(1)) and <a href="javascript:alert(2)">y</a>',
            '![p](javascript:alert(3))',
            '**b** <svg onload=alert(4)>',
            '<iframe src=//evil.example></iframe> opens with a tag: sanitized as markup',
            '`<img src=x onerror=alert(5)>` in code',
            '<p onclick="alert(6)">a block from a person</p>',
            '<div><img src=x onerror=alert(7)></div>',
            '[a](data:text/html;base64,PHNjcmlwdD5hbGVydCg4KTwvc2NyaXB0Pg==)',
        ];
        foreach ($vectors as $text) {
            $html = $parser->parse($text, true);
            self::assertDoesNotMatchRegularExpression(
                '/<(script|iframe|svg)\b|<[a-z][^>]*\son\w+=|<[a-z][^>]*(href|src)="\s*(javascript:|data:text)/i',
                $html,
                $text,
            );
        }
        self::assertStringContainsString('<strong>Hi</strong> &lt;img', $parser->parse(
            '**Hi** <img src=x onerror=alert(1)>',
            true,
        ));
    }

    public function test_no_encoded_or_obfuscated_script_scheme_survives_in_a_link_or_picture(): void
    {
        $parser = new Parser();
        $markdown = [
            '[x](javascript&#58;alert(1))',
            '![x](javascript&#58;alert(1))',
            '[x](javascript&#x3a;alert(1))',
            '[x](javascript&#58alert(1))',
            '[x](javascript&colon;alert(1))',
        ];
        $html = [
            '<a href="javascript&colon;alert(1)">a</a>',
            '<img src="javascript&colon;alert(1)">',
            '<img src="javascript&#58;alert(1)">',
            "<a href=\"java\tscript:alert(1)\">a</a>",
            '<a href="java&#09;script:alert(1)">a</a>',
            '<a href="&#x6A;avascript:alert(1)">a</a>',
            '<a href="&#106&#97&#118&#97&#115&#99&#114&#105&#112&#116&#58alert(1)">a</a>',
            '<a href="&#0000106;avascript:alert(1)">a</a>',
            '<a href="javascript&amp;colon;alert(1)">a</a>',
            '<a href="JaVaScRiPt:alert(1)">a</a>',
            '<a href=" &#14; javascript:alert(1)">a</a>',
            '<a href="data:text/html,<script>alert(1)</script>">a</a>',
            '<img src="data:image/svg+xml;base64,PHN2Zy8+">',
            '<a href="vbscript:msgbox(1)">a</a>',
            '<a href="/\\evil.example">a</a>',
        ];

        foreach ([
            ...array_map(static fn(string $md): string => $parser->parse($md), $markdown),
            ...array_map(static fn(string $tag): string => $parser->parse($tag, true), $html),
        ] as $i => $out) {
            self::assertDoesNotMatchRegularExpression('/\s(href|src)=/i', $out, (string) $i);
        }

        self::assertStringContainsString('href="https://a.test/?x=1&amp;y=2"', $parser->parse(
            '<a href="https://a.test/?x=1&amp;y=2">ok</a>',
            true,
        ));
        self::assertStringContainsString('href="mailto:a@b.test"', $parser->parse('[m](mailto:a@b.test)'));
        self::assertStringContainsString('href="#top"', $parser->parse('[t](#top)'));
        self::assertStringContainsString('src="data:image/png;base64,AAAA"', $parser->parse(
            '<img src="data:image/png;base64,AAAA">',
            true,
        ));
    }
}
