<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Tests\Support\FluteTestCase;

final class ComponentMarkupTest extends FluteTestCase
{
    public function test_inverted_section_renders_when_empty(): void
    {
        $tpl = '{{#children}}<button>{{title}}</button>{{/children}}{{^children}}<a href="{{url}}">{{title}}</a>{{/children}}';

        self::assertSame('<a href="/x">Home</a>', ComponentMarkup::fill($tpl, ['title' => 'Home', 'url' => '/x']));
        self::assertSame('<button>A</button>', ComponentMarkup::fill($tpl, [
            'title' => 'Home',
            'children' => [['title' => 'A']],
        ]));
    }

    public function test_declared_part_is_placed_raw(): void
    {
        $tpl = ComponentMarkup::clean('<div class="menu">{{&panel}}</div>');

        self::assertSame('<div class="menu"><ul><li>x</li></ul></div>', ComponentMarkup::fill(
            $tpl,
            [],
            ['panel' => '<ul><li>x</li></ul>'],
        ));
    }

    public function test_undeclared_part_renders_nothing(): void
    {
        $tpl = ComponentMarkup::clean('<div>{{&title}}</div>');

        self::assertSame('<div></div>', ComponentMarkup::fill($tpl, ['title' => '<b>x</b>']));
    }

    public function test_contract_attributes_survive_only_when_listed(): void
    {
        $html = '<button id="sidebar-toggle" data-global-search-open data-evil="1">S</button>';

        self::assertSame('<button id="sidebar-toggle" data-global-search-open type="button">S</button>', ComponentMarkup::clean($html, [
            'id',
            'data-global-search-open',
        ]));
        self::assertSame('<button type="button">S</button>', ComponentMarkup::clean($html));
    }

    public function test_arbitrary_microdata_does_not_pass_the_faq_rules(): void
    {
        $html = ComponentMarkup::clean(
            '<details itemtype="https://example.org" itemprop="price"><span itemscope itemprop="{{prop}}">Q</span></details>',
        );
        self::assertStringNotContainsString('item', $html);
    }

    public function test_kbd_is_allowed(): void
    {
        self::assertSame('<kbd>⌘K</kbd>', ComponentMarkup::clean('<kbd>⌘K</kbd>'));
    }

    public function test_details_disclosure_is_allowed_with_open_only_on_details(): void
    {
        self::assertSame(
            '<details open><summary>Q</summary><p>A</p></details><p>x</p>',
            ComponentMarkup::clean(
                '<details open ontoggle="x()"><summary open>Q</summary><p>A</p></details><p open>x</p>',
            ),
        );
    }

    public function test_icon_takes_a_literal_path_or_a_slot_even_when_listed_as_extra(): void
    {
        $html = '<i data-icon="tb.outline.plus"></i><i data-icon="{{icon}}"></i><i data-icon="x y"></i>';
        $expected = '<i data-icon="tb.outline.plus"></i><i data-icon="{{icon}}"></i><i></i>';

        self::assertSame($expected, ComponentMarkup::clean($html));
        self::assertSame($expected, ComponentMarkup::clean($html, ['data-icon']));
    }

    public function test_raw_part_in_attribute_is_dropped(): void
    {
        $tpl = ComponentMarkup::clean('<div title="{{&children}}">x</div>');
        $out = ComponentMarkup::fill($tpl, [], ['children' => '<img alt="x onfocus=alert(1) autofocus">']);

        self::assertSame('<div>x</div>', $out);
    }

    public function test_inverted_section_in_row_reads_the_row(): void
    {
        $tpl = '{{#items}}<a>{{^url}}none{{/url}}{{url}}</a>{{/items}}';

        self::assertSame('<a>/a</a><a>none</a>', ComponentMarkup::fill($tpl, ['items' => [['url' => '/a'], []]]));
    }

    public function test_substituted_output_is_not_rescanned(): void
    {
        self::assertSame('<p>{{title}}</p>', ComponentMarkup::fill('<p>{{label}}</p>', [
            'label' => '{{title}}',
            'title' => 'LEAK',
        ]));
        self::assertSame('<p>{{secret}}</p>', ComponentMarkup::fill('{{#items}}<p>{{label}}</p>{{/items}}', [
            'secret' => 'S',
            'items' => [['label' => '{{secret}}']],
        ]));
        self::assertSame('<div><p>{{x}}</p></div>', ComponentMarkup::fill(
            '<div>{{&children}}</div>',
            ['x' => 'LEAK'],
            ['children' => '<p>{{x}}</p>'],
        ));
        self::assertSame('<p>{{&amp;x}}</p>', ComponentMarkup::fill(
            ComponentMarkup::clean('<p>{{v}}</p>'),
            ['v' => '{{&x}}'],
            ['x' => '<b>'],
        ));
    }

    public function test_zero_is_not_empty(): void
    {
        $tpl = '{{#n}}yes{{/n}}{{^n}}no{{/n}}';

        self::assertSame('yes', ComponentMarkup::fill($tpl, ['n' => '0']));
        self::assertSame('no', ComponentMarkup::fill($tpl, ['n' => '']));
    }

    public function test_contract_cannot_unlock_handlers_or_style(): void
    {
        self::assertSame('<div>x</div>', ComponentMarkup::clean('<div onclick="alert" style="color:red">x</div>', [
            'onclick',
            'style',
        ]));
    }

    public function test_section_tags_in_attributes_are_dropped(): void
    {
        $evil = ComponentMarkup::clean('<div title="{{#a}}">{{/a}}" onclick="alert(1)" x="</div>');
        self::assertSame('<div>{{/a}}" onclick="alert(1)" x="</div>', ComponentMarkup::fill($evil, [])); // inert text
        self::assertStringNotContainsString('title=', $evil);

        $part = ComponentMarkup::clean('<div title="x{{#a}}">{{/a}}{{&children}}</div>');
        $out = ComponentMarkup::fill($part, [], ['children' => '<img alt="x onfocus=alert(1) autofocus tabindex=0">']);
        self::assertSame('<div>{{/a}}<img alt="x onfocus=alert(1) autofocus tabindex=0"></div>', $out);

        self::assertSame(
            '<div class="card">x</div>',
            ComponentMarkup::clean('<div class="card" title="{{#f}}y{{/f}}">x</div>'),
        );
    }

    public function test_tabindex_takes_an_integer_or_a_slot(): void
    {
        foreach (['0', '-1', '5', '32767', '{{tab}}'] as $value) {
            $html = '<li tabindex="' . $value . '">x</li>';
            self::assertSame($html, ComponentMarkup::clean($html), $value);
        }

        foreach (['javascript:1', '1 onfocus=x', '32768', '-2', '01', '1.5', '', '{{&tab}}', '{{#t}}'] as $value) {
            self::assertSame(
                '<li>x</li>',
                ComponentMarkup::clean('<li tabindex="' . $value . '">x</li>', ['tabindex']),
                $value,
            );
        }

        $filled = ComponentMarkup::fill(ComponentMarkup::clean('<li tabindex="{{t}}">x</li>'), [
            't' => '0" onfocus="x',
        ]);
        self::assertStringNotContainsString('onfocus="', $filled);
    }

    public function test_links_take_mailto_tel_and_anchors_but_no_other_scheme(): void
    {
        foreach ([
            'mailto:team@example.com',
            'mailto:a@b.c?subject=Hi',
            'tel:+1(555)010-99',
            '#faq',
            '/rules',
            'https://x.test/',
        ] as $url) {
            $html = '<a href="' . $url . '">x</a>';
            self::assertSame($html, ComponentMarkup::safeUrls($html), $url);
            self::assertSame($html, ComponentMarkup::clean($html), $url);
        }

        foreach ([
            'javascript:alert(1)',
            'JaVaScRiPt:x',
            'data:text/html,x',
            'vbscript:x',
            '//evil.test',
            'tel:javascript',
            '#a"b',
            'mailto:',
        ] as $url) {
            $attr = htmlspecialchars($url, ENT_QUOTES);
            self::assertSame('<a href="#">x</a>', ComponentMarkup::safeUrls('<a href="' . $attr . '">x</a>'), $url);
            self::assertSame('<a>x</a>', ComponentMarkup::clean('<a href="' . $attr . '">x</a>'), $url);
        }

        // href only: an image source stays http(s) or a path
        self::assertSame('<img src="">', ComponentMarkup::safeUrls('<img src="mailto:a@b.c">'));
        self::assertSame('<img src="">', ComponentMarkup::safeUrls('<img src="#faq">'));
    }

    public function test_an_embed_names_a_known_provider_and_never_carries_a_frame(): void
    {
        self::assertSame(
            '<div data-lx-embed="youtube" data-lx-video="dQw4w9WgXcQ" title="Trailer"><img src="/a.png" alt=""><button data-lx-play aria-label="Play" type="button"></button></div>'
            . '<div data-lx-embed="{{provider}}" data-lx-video="{{video}}"></div><div data-lx-video="x"></div><div></div>',
            ComponentMarkup::clean(
                '<div data-lx-embed="youtube" data-lx-video="dQw4w9WgXcQ" title="Trailer"><img src="/a.png" alt=""><button data-lx-play aria-label="Play"></button>'
                . '<iframe src="https://evil.test"></iframe></div>'
                . '<div data-lx-embed="{{provider}}" data-lx-video="{{video}}"></div>'
                . '<div data-lx-embed="evil" data-lx-video="x"></div><div data-lx-video="https://evil.test/x"></div>',
            ),
        );
    }

    public function test_an_entrance_gets_the_motion_runtime_twin_and_keeps_it_on_a_second_clean(): void
    {
        $once = ComponentMarkup::clean(
            '<h2 data-lx-enter="fade-up">A</h2><p data-lx-enter="stagger">B</p><p data-fs-enter="fade">C</p>',
        );

        self::assertSame('<h2 data-lx-enter="fade-up" data-fs-enter="fade-up">A</h2><p>B</p><p>C</p>', $once);
        self::assertSame($once, ComponentMarkup::clean($once));
    }

    public function test_countdown_marquee_and_zoom_take_their_own_values(): void
    {
        self::assertSame('<div data-fs-until="2026-12-31T18:00:00+03:00"><span data-fs-unit="d">0</span><p data-fs-after hidden>Go</p></div>'
        . '<div data-fs-until="{{date}}"></div><div></div><div></div>'
        . '<ul data-lx-marquee="slow"><li>a</li></ul><ul></ul>'
        . '<a href="/full.png" data-lightbox="shots"><img src="/thumb.png" alt=""></a>', ComponentMarkup::clean(
            '<div data-fs-until="2026-12-31T18:00:00+03:00"><span data-fs-unit="d">0</span><p data-fs-after hidden>Go</p></div>'
            . '<div data-fs-until="{{date}}"></div><div data-fs-until="2026-12-31 18:00"></div><div data-fs-until="tomorrow"></div>'
            . '<ul data-lx-marquee="slow"><li>a</li></ul><ul data-lx-marquee="1s"></ul>'
            . '<a href="/full.png" data-lightbox="shots" data-lightbox-src="https://evil.test/x.png"><img src="/thumb.png" alt=""></a>',
        ));
    }
}
