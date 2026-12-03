<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio\Inserts;

use Flute\Core\Modules\Studio\Inserts\HtmlTagScanner;
use PHPUnit\Framework\TestCase;

final class HtmlTagScannerTest extends TestCase
{
    public function test_offsets_and_tree(): void
    {
        $html = '<div id="a"><p>Hi <b>there</b></p><img src="x.png"></div>';
        $els = HtmlTagScanner::scan($html);

        self::assertSame(['div', 'p', 'b', 'img'], array_column($els, 'tag'));
        self::assertSame([-1, 0, 1, 0], array_column($els, 'parent'));
        self::assertSame([0, 1, 2, 1], array_column($els, 'depth'));

        [$div, $p, , $img] = $els;
        self::assertSame('<div id="a">', self::slice($html, $div['openStart'], $div['openEnd']));
        self::assertSame('</div>', self::slice($html, $div['closeStart'], $div['closeEnd']));
        self::assertSame('</p>', self::slice($html, $p['closeStart'], $p['closeEnd']));
        self::assertSame($img['openEnd'], $img['closeStart']);
        self::assertSame($img['openEnd'], $img['closeEnd']);
    }

    public function test_attributes_quoted_unquoted_and_bare(): void
    {
        $html = "<a HREF=\"/x?a=1&amp;b=2\" data-x='q\"q' title=plain disabled class = \"c1  c2\">t</a>";
        $els = HtmlTagScanner::scan($html);

        self::assertSame(
            ['href' => '/x?a=1&b=2', 'data-x' => 'q"q', 'title' => 'plain', 'disabled' => '', 'class' => 'c1  c2'],
            HtmlTagScanner::attributes($html, $els[0]),
        );
    }

    public function test_gt_inside_quoted_attribute_does_not_end_the_tag(): void
    {
        $html = '<div data-rule="a > b" title=\'x>y\'><span></span></div>';
        $els = HtmlTagScanner::scan($html);

        self::assertSame(['div', 'span'], array_column($els, 'tag'));
        self::assertSame(1, $els[1]['depth']);
        self::assertSame('a > b', HtmlTagScanner::attributes($html, $els[0])['data-rule']);
    }

    public function test_raw_text_elements_hide_their_content(): void
    {
        $html =
            '<script>if (a < b) { x = "<div>"; }</script><style>p>b{}</style>'
            . '<textarea><p>no</p></textarea><title>a<b</title><div></div>';
        $els = HtmlTagScanner::scan($html);

        self::assertSame(['script', 'style', 'textarea', 'title', 'div'], array_column($els, 'tag'));
        self::assertSame('</script>', self::slice($html, $els[0]['closeStart'], $els[0]['closeEnd']));
        self::assertSame(-1, $els[4]['parent']);
    }

    public function test_comments_doctype_cdata_and_processing_instructions(): void
    {
        $html = '<!DOCTYPE html><!-- <div>not</div> --><![CDATA[<p>]]><?xml x?><main></main><!-->';
        self::assertSame(['main'], array_column(HtmlTagScanner::scan($html), 'tag'));
    }

    public function test_void_and_self_closing_elements_never_nest(): void
    {
        $html = '<div><br><input name=a><svg><path d="M0"/><circle/></svg><hr/></div>';
        $els = HtmlTagScanner::scan($html);

        self::assertSame(['div', 'br', 'input', 'svg', 'path', 'circle', 'hr'], array_column($els, 'tag'));
        self::assertSame([-1, 0, 0, 0, 3, 3, 0], array_column($els, 'parent'));
    }

    public function test_implied_end_tags(): void
    {
        $html =
            '<ul><li>a<li>b</ul><p>one<p>two<div>x</div>'
            . '<table><tr><td>1<td>2<tr><th>3</table><dl><dt>t<dd>d</dl><select><option>1<option>2</select>';
        $els = HtmlTagScanner::scan($html);
        $parents = [];

        foreach ($els as $el) {
            $parents[] = $el['tag'] . '<' . ( $el['parent'] < 0 ? '' : $els[$el['parent']]['tag'] );
        }

        self::assertSame(
            [
                'ul<',
                'li<ul',
                'li<ul',
                'p<',
                'p<',
                'div<',
                'table<',
                'tr<table',
                'td<tr',
                'td<tr',
                'tr<table',
                'th<tr',
                'dl<',
                'dt<dl',
                'dd<dl',
                'select<',
                'option<select',
                'option<select',
            ],
            $parents,
        );
        self::assertSame($els[2]['closeStart'], strpos($html, '</ul>'));
        self::assertSame($els[1]['closeEnd'], $els[2]['openStart']);
    }

    public function test_broken_html_never_throws(): void
    {
        foreach ([
            '',
            '<',
            '<div',
            '<div class="x',
            '</div></span>',
            '<a><b></a></b>',
            "<p>\x00\xff<",
            '<script>',
            '<!--',
        ] as $html) {
            $els = HtmlTagScanner::scan($html);
            foreach ($els as $el) {
                self::assertLessThanOrEqual(strlen($html), $el['closeEnd']);
                self::assertLessThanOrEqual($el['closeStart'], $el['openEnd']);
            }
        }

        $els = HtmlTagScanner::scan('<a><b></a>tail');
        self::assertSame($els[0]['closeStart'], $els[1]['closeStart'], 'an unclosed child ends where its parent ends');
    }

    public function test_real_pages_scan_fast_and_balanced(): void
    {
        foreach (glob(__DIR__ . '/../Fixtures/inserts/*.html') ?: [] as $file) {
            $html = (string) file_get_contents($file);
            $start = hrtime(true);
            $els = HtmlTagScanner::scan($html);
            $ms = ( hrtime(true) - $start ) / 1e6;

            self::assertGreaterThan(500, count($els), basename($file));
            self::assertLessThan(60, $ms, basename($file) . ' took ' . $ms . 'ms');
            self::assertSame('html', $els[0]['tag']);
            self::assertSame(strrpos($html, '</html>'), $els[0]['closeStart']);
        }
    }

    public function test_own_text_skips_children_and_decodes(): void
    {
        $html = '<p>  Hello&nbsp;<b>bold</b>  world &amp; co <!-- c --></p>';
        $els = HtmlTagScanner::scan($html);

        self::assertSame('Hello world & co', HtmlTagScanner::ownText($html, $els, 0));
    }

    private static function slice(string $html, int $from, int $to): string
    {
        return substr($html, $from, $to - $from);
    }
}
