<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Markdown;

use Flute\Core\Markdown\Parser;
use Flute\Tests\Support\FluteTestCase;
use PHPUnit\Framework\Attributes\DataProvider;

final class ContainersTest extends FluteTestCase
{
    public function test_a_spoiler_becomes_details_with_its_title_and_parsed_body(): void
    {
        $html = ( new Parser() )->parseMarkdown(":::spoiler Ending\nThe **butler** did it.\n:::\n\nafter");

        self::assertMatchesRegularExpression(
            '#<details class="md-spoiler">\s*<summary>Ending</summary>\s*<div>\s*<p>The <strong>butler</strong> did it\.</p>\s*</div>\s*</details>\s*<p>after</p>#',
            $html,
        );
    }

    public function test_a_quote_names_its_author_and_links_only_to_a_safe_address(): void
    {
        $parser = new Parser();

        $linked = $parser->parseMarkdown(":::quote Wren | /profile/wren\nSaid so.\n:::");
        self::assertStringContainsString('<blockquote class="md-quote">', $linked);
        self::assertStringContainsString('<p>Said so.</p>', $linked);
        self::assertMatchesRegularExpression(
            '#<p class="md-quote__author">\s*<a href="/profile/wren">Wren</a>\s*</p>#',
            $linked,
        );

        self::assertMatchesRegularExpression(
            '#<p class="md-quote__author">\s*<span>@wren</span>\s*</p>#',
            $parser->parseMarkdown(":::quote @wren\nSaid so.\n:::"),
        );
        self::assertStringNotContainsString('md-quote__author', $parser->parseMarkdown(":::quote\nNobody.\n:::"));

        foreach (['javascript:alert(1)', '//evil.test/x', 'data:text/html,x', '/ok" onmouseover="x'] as $address) {
            $html = $parser->parseMarkdown(":::quote Wren | {$address}\nSaid so.\n:::");
            self::assertStringNotContainsString('<a ', $html, $address);
            self::assertStringNotContainsString('onmouseover="', $html);
        }
    }

    public function test_a_typed_tag_stays_text_and_an_address_inside_it_is_no_link(): void
    {
        $html = ( new Parser() )->parseMarkdown(
            "hello\n\n<img src=\"http://evil.example/x.png\"> and http://site.example",
        );

        self::assertStringContainsString('&lt;img src="http://evil.example/x.png"&gt;', $html);
        self::assertSame(1, substr_count($html, '<a href='));
        self::assertStringContainsString('<a href="http://site.example">', $html);
    }

    public function test_callouts_take_one_of_three_kinds_and_an_optional_title(): void
    {
        $parser = new Parser();

        foreach (['note', 'warning', 'tip'] as $kind) {
            $html = $parser->parseMarkdown(":::{$kind} Heads up\n- one\n- two\n:::");
            self::assertStringContainsString('<aside class="md-callout md-callout--' . $kind . '">', $html);
            self::assertStringContainsString('<p class="md-callout__title">Heads up</p>', $html);
            self::assertStringContainsString('<li>one</li>', $html);
        }
        self::assertStringNotContainsString('md-callout__title', $parser->parseMarkdown(":::note\nplain\n:::"));
        self::assertStringNotContainsString('<aside', $parser->parseMarkdown(":::danger\nnot a kind\n:::"));
    }

    public function test_containers_nest_and_one_left_open_runs_to_the_end(): void
    {
        $parser = new Parser();

        $nested = $parser->parseMarkdown(
            ":::spoiler Outer\nbefore\n\n:::note\ninner\n:::\n\nstill outer\n:::\n\noutside",
        );
        self::assertMatchesRegularExpression(
            '#<details.*<aside.*inner.*</aside>.*still outer.*</details>\s*<p>outside</p>#s',
            $nested,
        );

        $open = $parser->parseMarkdown(":::tip\nnever closed\n\nsecond paragraph");
        self::assertMatchesRegularExpression('#<aside[^>]*>.*never closed.*second paragraph.*</aside>\s*$#s', $open);
    }

    public function test_a_fence_inside_a_container_and_a_container_marker_inside_a_fence_stay_what_they_are(): void
    {
        $parser = new Parser();

        $code = $parser->parseMarkdown("```\n:::spoiler x\nnot a spoiler\n:::\n```");
        self::assertStringNotContainsString('<details', $code);
        self::assertStringContainsString(':::spoiler x', $code);
    }

    public function test_a_lone_titled_image_becomes_a_figure_and_any_other_image_does_not(): void
    {
        $parser = new Parser();

        $figure = $parser->parseMarkdown('![A map](https://img.test/map.png "de_mirage, A site")');
        self::assertSame(
            '<figure class="md-figure"><img src="https://img.test/map.png" alt="A map"><figcaption>de_mirage, A site</figcaption></figure>',
            $figure,
        );

        self::assertStringNotContainsString('<figure', $parser->parseMarkdown('![A map](https://img.test/map.png)'));
        self::assertStringNotContainsString(
            '<figure',
            $parser->parseMarkdown('text ![A map](https://img.test/map.png "title") text'),
        );
    }

    /** @return iterable<string, array{string}> */
    public static function attacks(): iterable
    {
        $payloads = [
            '<script>alert(1)</script>',
            '<img src=x onerror=alert(1)>',
            '[x](javascript:alert(1))',
            '<a href="javascript:alert(1)">x</a>',
            '<svg onload=alert(1)>',
            '" onmouseover="alert(1)',
        ];
        foreach ($payloads as $index => $payload) {
            yield "spoiler title #{$index}" => [":::spoiler {$payload}\nbody\n:::"];
            yield "spoiler body #{$index}" => [":::spoiler t\n{$payload}\n:::"];
            yield "quote author #{$index}" => [":::quote {$payload}\nbody\n:::"];
            yield "quote link #{$index}" => [":::quote name | {$payload}\nbody\n:::"];
            yield "quote body #{$index}" => [":::quote name\n{$payload}\n:::"];
            yield "callout title #{$index}" => [":::warning {$payload}\nbody\n:::"];
            yield "callout body #{$index}" => [":::note\n{$payload}\n:::"];
            yield "nested body #{$index}" => [":::spoiler a\n:::tip b\n{$payload}\n:::\n:::"];
            yield "figure caption #{$index}" => ["![alt](https://img.test/a.png \"{$payload}\")"];
            yield "figure alt #{$index}" => ["![{$payload}](https://img.test/a.png \"caption\")"];
        }
        yield 'figure address' => ['![alt](javascript:alert(1) "caption")'];
        yield 'figure data address' => ['![alt](data:image/svg+xml;base64,PHN2Zy8+ "caption")'];
    }

    #[DataProvider('attacks')]
    public function test_no_extension_lets_markup_or_a_script_address_through(string $markdown): void
    {
        $html = ( new Parser() )->parseMarkdown($markdown);
        $dom = new \DOMDocument();
        $previous = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8"><div>' . $html . '</div>', LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        foreach (( new \DOMXPath($dom) )->query('//*') ?: [] as $node) {
            self::assertInstanceOf(\DOMElement::class, $node);
            self::assertNotContains($node->tagName, ['script', 'svg', 'iframe', 'style', 'object'], $html);
            foreach ($node->attributes as $attribute) {
                self::assertStringStartsNotWith('on', strtolower($attribute->name), $html);
                if (in_array($attribute->name, ['href', 'src'], true)) {
                    self::assertDoesNotMatchRegularExpression(
                        '#^\s*(javascript|data|vbscript):#i',
                        $attribute->value,
                        $html,
                    );
                }
            }
        }
    }

    public function test_the_sanitizer_keeps_only_the_fixed_classes_on_the_new_tags_of_html_content(): void
    {
        $html = ( new Parser() )->parse(
            '<details class="md-spoiler evil" open onclick="x()"><summary class="x">t</summary><p>b</p></details>'
            . '<aside class="md-callout md-callout--tip fixed-overlay">a</aside>'
            . '<figure class="md-figure hero"><img src="https://img.test/a.png"><figcaption style="position:fixed">c</figcaption></figure>',
        );

        self::assertStringContainsString('<details class="md-spoiler">', $html);
        self::assertStringContainsString('<summary>t</summary>', $html);
        self::assertStringContainsString('<aside class="md-callout md-callout--tip">', $html);
        self::assertStringContainsString('<figure class="md-figure">', $html);
        self::assertStringContainsString('<figcaption>c</figcaption>', $html);
        self::assertStringNotContainsString('onclick', $html);
    }
}
