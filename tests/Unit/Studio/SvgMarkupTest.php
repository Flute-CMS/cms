<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Tests\Support\FluteTestCase;

final class SvgMarkupTest extends FluteTestCase
{
    public function test_a_gradient_picture_keeps_its_names_and_local_references(): void
    {
        $svg =
            '<svg viewBox="0 0 120 40" preserveAspectRatio="xMidYMid meet" aria-hidden="true" class="logo">'
            . '<defs><linearGradient id="hero-grad" gradientUnits="userSpaceOnUse" x1="0" y1="0" x2="120" y2="0">'
            . '<stop offset="0" stop-color="#1570ef"></stop><stop offset="1" stop-color="currentColor" stop-opacity=".4"></stop>'
            . '</linearGradient><clipPath id="hero-clip" clipPathUnits="userSpaceOnUse"><rect width="120" height="40" rx="8"></rect></clipPath></defs>'
            . '<g clip-path="url(#hero-clip)"><path id="hero-wave" d="M0 20 Q30 0 60 20 T120 20" fill="url(#hero-grad)" stroke-width="2"></path>'
            . '<use href="#hero-wave" transform="translate(0 8)" opacity=".5"></use></g>'
            . '<text x="60" y="36" text-anchor="middle" font-size="10">Flute <tspan font-weight="700">CS2</tspan></text></svg>';

        self::assertSame($svg, ComponentMarkup::clean($svg));
    }

    public function test_mixed_case_input_comes_out_in_svg_case(): void
    {
        self::assertSame(
            '<svg viewBox="0 0 1 1"><radialGradient id="r-1" gradientTransform="scale(2)"></radialGradient><path d="M0 0"></path></svg>',
            ComponentMarkup::clean(
                '<SVG VIEWBOX="0 0 1 1"><RadialGradient ID="r-1" GradientTransform="scale(2)"/><Path D="M0 0"/></SVG>',
            ),
        );
    }

    public function test_xlink_href_becomes_href_and_only_a_local_id_survives(): void
    {
        self::assertSame('<svg><use href="#a-b"></use><use></use><use></use><use></use><use></use></svg>', ComponentMarkup::clean(
            '<svg><use xlink:href="#a-b"/><use href="https://evil.test/x.svg#a"/><use xlink:href="//evil.test/x#a"/>'
            . '<use href="javascript:alert(1)"/><use href="&#106;avascript:alert(1)"/></svg>',
        ));
    }

    public function test_scripts_and_active_elements_never_pass(): void
    {
        $dropped = [];
        $clean = ComponentMarkup::clean(
            '<svg onload="alert(1)"><script>alert(1)</script><ScRiPt>alert(2)</ScRiPt>'
            . '<foreignObject><div onclick="alert(3)">x</div></foreignObject>'
            . '<animate attributeName="href" to="javascript:alert(4)"></animate><set attributeName="fill" to="red"></set>'
            . '<image href="https://evil.test/t.png"></image><a href="javascript:alert(5)"><path d="M0 0"></path></a>'
            . '<style>@import url(https://evil.test/x.css)</style><circle r="2" style="fill:url(https://evil.test/x)" onclick="x()"></circle></svg>',
            [],
            static function (\DOMElement $el, string $why, ?string $attr) use (&$dropped): void {
                $dropped[] = $why . ':' . strtolower($el->tagName) . ( $attr === null ? '' : '@' . $attr );
            },
        );

        self::assertSame('<svg><circle r="2"></circle></svg>', $clean);
        self::assertContains('script_tag:script', $dropped);
        self::assertContains('scripted_attribute:svg@onload', $dropped);
        self::assertContains('scripted_attribute:circle@onclick', $dropped);
        self::assertContains('tag:foreignobject', $dropped);
        self::assertContains('attribute:circle@style', $dropped);
    }

    public function test_html_inside_a_picture_and_drawing_outside_one_are_dropped(): void
    {
        $clean = ComponentMarkup::clean(
            '<svg><g><div>y</div><p>z</p></g><title>Logo<img src="x" onerror="alert(1)"></title><text>a<b>c</b></text></svg>'
            . '<path d="M0 0"></path><p>after</p>',
        );

        // libxml2 2.14+ reads <title> as RCDATA (it has no foreign-content mode): the <img> there is text, escaped.
        self::assertContains($clean, [
            '<svg><g></g><title>Logo</title><text>a</text></svg><p>after</p>',
            '<svg><g></g><title>Logo&lt;img src="x" onerror="alert(1)"&gt;</title><text>a</text></svg><p>after</p>',
        ]);
    }

    public function test_a_picture_inside_a_picture_is_dropped(): void
    {
        self::assertSame(
            '<svg viewBox="0 0 2 2"><g></g></svg>',
            ComponentMarkup::clean('<svg viewBox="0 0 2 2"><g><svg><script>alert(1)</script></svg></g></svg>'),
        );
    }

    public function test_paint_takes_only_a_local_url(): void
    {
        self::assertSame('<svg><rect fill="url(#g-1)"></rect><rect></rect><rect></rect><rect></rect><rect></rect></svg>', ComponentMarkup::clean(
            '<svg><rect fill="url(#g-1)"/><rect fill="url(https://evil.test/p.svg#g)"/>'
            . '<rect mask="url( //evil.test/m )"/><rect fill="url&#40;https://evil.test/p&#41;"/><rect stroke="\75 rl(https://evil.test/p)"/></svg>',
        ));
    }

    public function test_a_slot_fills_paint_but_never_smuggles_a_url(): void
    {
        $tpl = ComponentMarkup::clean(
            '<svg><circle r="4" fill="{{color}}" stroke="{{line}}"></circle><use href="{{ref}}"></use></svg>',
        );

        self::assertSame('<svg><circle r="4" fill="{{color}}" stroke="{{line}}"></circle><use></use></svg>', $tpl);

        $paint = static fn(array $values): string => ComponentMarkup::safeUrls(ComponentMarkup::fill($tpl, $values));

        self::assertSame('<svg><circle r="4" fill="#ff5500" stroke="currentColor"></circle><use></use></svg>', $paint([
            'color' => '#ff5500',
            'line' => 'currentColor',
        ]));
        self::assertSame('<svg><circle r="4"></circle><use></use></svg>', $paint([
            'color' => 'url(https://evil.test/p.svg#a)',
            'line' => '\\75 rl(https://evil.test/p)',
        ]));
        self::assertSame('<svg><circle r="4" stroke="x"></circle><use></use></svg>', $paint([
            'color' => '"><script>alert(1)</script>',
            'line' => 'x',
        ]));
    }

    public function test_a_section_or_raw_part_in_an_attribute_never_opens_the_tag(): void
    {
        foreach ([
            '<svg aria-label="{{#a}}">{{/a}}" onload="alert(1)" x="</svg>',
            '<svg><g aria-label="{{&part}}" class="{{^b}}"></g></svg>',
            '<svg><text aria-label="x{{/a}}">t</text></svg>',
        ] as $html) {
            $filled = ComponentMarkup::safeUrls(ComponentMarkup::fill(
                ComponentMarkup::clean($html),
                [],
                [
                    'part' => '" onload="alert(2)',
                ],
            ));

            self::assertDoesNotMatchRegularExpression('/<[^>]*\sonload=/', $filled, $html);
            self::assertStringNotContainsString('aria-label', $filled, $html);
        }
    }

    public function test_engine_markup_in_a_filled_part_keeps_its_gradients(): void
    {
        $part = '<svg viewBox="0 0 4 4"><path fill="url(#paint0_linear_1)" d="M0 0"></path></svg>';

        self::assertSame(
            '<div>' . $part . '</div>',
            ComponentMarkup::safeUrls(ComponentMarkup::fill(
                ComponentMarkup::clean('<div>{{&logo}}</div>'),
                [],
                ['logo' => $part],
            )),
        );
    }

    public function test_ids_need_a_hyphen_so_a_picture_never_shadows_a_script_global(): void
    {
        self::assertSame(
            '<svg><g id="hero-mark"></g><g></g><g></g><g></g></svg>',
            ComponentMarkup::clean(
                '<svg><g id="hero-mark"/><g id="FluteComponentBehaviours"/><g id="flute"/><g id="{{slot}}"/></svg>',
            ),
        );
    }

    public function test_unknown_attributes_and_namespaces_are_dropped(): void
    {
        self::assertSame('<svg width="24" height="24" role="img" aria-label="Logo"><path d="M0 0"></path></svg>', ComponentMarkup::clean(
            '<svg xmlns="http://www.w3.org/1999/xhtml" xmlns:xlink="http://www.w3.org/1999/xlink" width="24" height="24" role="img" aria-label="Logo" data-x="1">'
            . '<path d="M0 0" filter="url(#f-1)" values="1;2"/></svg>',
        ));
    }
}
