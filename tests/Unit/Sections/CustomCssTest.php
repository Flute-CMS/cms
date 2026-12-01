<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Document\SectionDocumentException;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Sections\Support\CustomCssSanitizer;
use Flute\Tests\Support\FluteTestCase;

final class CustomCssTest extends FluteTestCase
{
    public function test_sanitizer_refuses_code_and_third_party_fetches(): void
    {
        foreach ([
            '@import url(https://evil.example/x.css);',
            '.a { width: expression(alert(1)); }',
            '.a { behavior: url(x.htc); }',
            '.a { foo-behavior: url(x.htc); }',
            '.a { -moz-binding: url(x.xml#y); }',
            '.a { background: url("https://evil.example/pixel.png"); }',
            '.a { background: url(//evil.example/pixel.png); }',
            '.a { background: url("data:image/svg+xml;base64,PHN2Zz48c2NyaXB0Lz48L3N2Zz4="); }',
            '.a { color: red;',
            '.a { color: red; } }',
        ] as $css) {
            try {
                CustomCssSanitizer::sanitize($css, CustomCssSanitizer::MAX_BLOCK);
                self::fail('должно быть отбито: ' . $css);
            } catch (\InvalidArgumentException $e) {
                self::assertContains($e->getMessage(), [
                    CustomCssSanitizer::REASON_FORBIDDEN,
                    CustomCssSanitizer::REASON_UNBALANCED,
                ]);
            }
        }

        self::assertSame('', CustomCssSanitizer::tolerant('@import "x";', CustomCssSanitizer::MAX_BLOCK));
    }

    public function test_scroll_behaviour_properties_are_not_the_ie_behavior(): void
    {
        $css = '.a { scroll-behavior: smooth; overscroll-behavior-x: contain; overscroll-behavior: none; }';
        self::assertSame($css, CustomCssSanitizer::sanitize($css, CustomCssSanitizer::MAX_BLOCK));
    }

    public function test_sanitized_css_can_never_close_its_style_tag(): void
    {
        $probe = '& { content:"</style><script>alert(1)</script>"; }';

        foreach ([
            CustomCssSanitizer::sanitize($probe, CustomCssSanitizer::MAX_BLOCK),
            CustomCssSanitizer::tolerant($probe, CustomCssSanitizer::MAX_BLOCK),
            CustomCssSanitizer::scope(CustomCssSanitizer::tolerant($probe, CustomCssSanitizer::MAX_BLOCK), '.x'),
        ] as $css) {
            self::assertStringNotContainsString('<', $css);
            self::assertStringContainsString('content:"\3c /style>\3c script>', $css);
        }
    }

    public function test_sanitizer_keeps_local_assets_and_enforces_the_cap(): void
    {
        $local = '.a { background: url(assets/x.png) no-repeat; }';
        self::assertSame($local, CustomCssSanitizer::sanitize($local, CustomCssSanitizer::MAX_BLOCK));

        $inline = '.a { background: url("data:image/png;base64,iVBORw0KGgo="); }';
        self::assertSame($inline, CustomCssSanitizer::sanitize($inline, CustomCssSanitizer::MAX_BLOCK));

        self::assertSame('', CustomCssSanitizer::sanitize('  /* just a comment */  ', 100));

        try {
            CustomCssSanitizer::sanitize(str_repeat('.a{color:red}', 500), 100);
            self::fail('превышение лимита должно быть отбито');
        } catch (\InvalidArgumentException $e) {
            self::assertSame(CustomCssSanitizer::REASON_TOO_LARGE, $e->getMessage());
        }
    }

    public function test_scope_rewrites_every_selector_including_inside_media(): void
    {
        $scope = '[data-fs-id="s_a"]';

        self::assertSame('[data-fs-id="s_a"] .title{color:red}', CustomCssSanitizer::scope(
            '.title{color:red}',
            $scope,
        ));

        // `&` is the node itself, not a descendant
        self::assertSame('[data-fs-id="s_a"]{color:red}', CustomCssSanitizer::scope('&{color:red}', $scope));

        self::assertSame('[data-fs-id="s_a"] .a,[data-fs-id="s_a"] .b{gap:0}', CustomCssSanitizer::scope(
            '.a, .b{gap:0}',
            $scope,
        ));

        // a comma inside :is() is not a selector separator
        self::assertSame('[data-fs-id="s_a"] :is(h2, h3){margin:0}', CustomCssSanitizer::scope(
            ':is(h2, h3){margin:0}',
            $scope,
        ));

        self::assertSame('@media (min-width:40rem){[data-fs-id="s_a"] .a{gap:0}}', CustomCssSanitizer::scope(
            '@media (min-width:40rem){.a{gap:0}}',
            $scope,
        ));

        // @keyframes steps are not selectors and must survive untouched
        self::assertSame('@keyframes fade{from{opacity:0}to{opacity:1}}', CustomCssSanitizer::scope(
            '@keyframes fade{from{opacity:0}to{opacity:1}}',
            $scope,
        ));
    }

    public function test_document_stores_node_and_page_css_and_filters_classes(): void
    {
        $registry = new SectionRegistry();
        $registry->register(HeroSection::class);
        $normalizer = new DocumentNormalizer($registry);

        $clean = $normalizer->normalize($this->doc([
            'classes' => 'promo-hot <script> ok_2 -x',
            'css' => '.fs-hero__title { letter-spacing: .02em }',
        ], '.fs { padding: 0 }'));

        self::assertSame('promo-hot ok_2 -x', $clean['sections'][0]['classes']);
        self::assertSame('.fs-hero__title { letter-spacing: .02em }', $clean['sections'][0]['css']);
        self::assertSame('.fs { padding: 0 }', $clean['meta']['css']);

        try {
            $normalizer->normalize($this->doc(['css' => '@import url(https://evil.example/x.css);']));
            self::fail('CSS блока с @import сохраняться не должен');
        } catch (SectionDocumentException $e) {
            self::assertSame(CustomCssSanitizer::REASON_FORBIDDEN, $e->errors['sections.0.css']);
        }

        try {
            $normalizer->normalize($this->doc([], '.a { color: red;'));
            self::fail('CSS страницы с неполной скобкой сохраняться не должен');
        } catch (SectionDocumentException $e) {
            self::assertSame(CustomCssSanitizer::REASON_UNBALANCED, $e->errors['meta.css']);
        }
    }

    private function doc(array $extra, string $pageCss = ''): array
    {
        $meta = ['title' => 'Т', 'slug' => 'home', 'seo' => ['description' => '']];

        if ($pageCss !== '') {
            $meta['css'] = $pageCss;
        }

        return [
            'version' => DocumentNormalizer::VERSION,
            'meta' => $meta,
            'sections' => [
                $extra
                    + [
                        'id' => 's_hero0001',
                        'type' => 'hero',
                        'variant' => 'default',
                        'settings' => ['title' => 'Заголовок', 'image' => 'assets/x.png'],
                    ],
            ],
        ];
    }

    public function test_a_blocks_own_css_stands_on_the_top_step_of_the_ladder(): void
    {
        // `.fs .fs[data-fs-block]` resets padding and margin with three classes' weight, a look takes one or two
        // id-weight steps: three of them put the block's own rule above all of those.
        self::assertSame('<style data-fs-css="s_a">[data-fs-id="s_a"]:not(#fs-0):not(#fs-0):not(#fs-0){padding-top:24px}</style>', \Flute\Core\Modules\Sections\Renderer\NodeStyle::css(
            ['css' => '&{padding-top:24px}'],
            's_a',
        ));
    }

    public function test_escapes_whitespace_and_url_free_fetches_cannot_reach_another_host(): void
    {
        $bypasses = [
            '@\\69mport "https://evil.example/a.css";',
            '@\\000069mport url(/x.css);',
            '.a{background:u\\72l(https://evil.example/u.png)}',
            '.a{background:url(\\68ttps://evil.example/e.png)}',
            '.a{background:url(\\2f\\2f evil.example/e.png)}',
            '.a{background:image-set("https://evil.example/i.png" 1x)}',
            '.a{background:-webkit-image-set("https://evil.example/i.png" 1x)}',
            '.a{background:image("https://evil.example/i.png")}',
            '.a{background:cross-fade(url(/a.png), "https://evil.example/c.png")}',
            '.a{background:src("https://evil.example/s.png")}',
            ".a{background:url(\"/\t/evil.example/t.png\")}",
            ".a{background:url(\"/\n/evil.example/t.png\")}",
            '.a{background:url("/\\\\evil.example/b.png")}',
            '.a{background:url(https://evil.example/open.png',
            '.a{width:expr\\65ssion(alert(1))}',
            '.a{background:url(java\\73 cript:alert(1))}',
            '.a{background:url("data:text/html,x")}',
        ];

        foreach ($bypasses as $css) {
            self::assertSame('', CustomCssSanitizer::tolerant($css, CustomCssSanitizer::MAX_SITE), $css);
        }

        self::assertSame('.a{content:"\\201C";background:url(/assets/a.png)}', CustomCssSanitizer::sanitize(
            '.a{content:"\\201C";background:url(/assets/a.png)}',
            4096,
        ));
    }

    public function test_braces_inside_strings_cannot_carry_a_rule_out_of_its_block(): void
    {
        $scoped = CustomCssSanitizer::scope(
            CustomCssSanitizer::sanitize("a[x='{']{} *,x[y='}']{outline:3px solid red}", 4096),
            '[data-fs-block="x"]',
        );

        self::assertSame(
            "[data-fs-block=\"x\"] a[x='{']{}[data-fs-block=\"x\"] *,[data-fs-block=\"x\"] x[y='}']{outline:3px solid red}",
            $scoped,
        );
        self::assertSame('[s] .a\\{{color:red}', CustomCssSanitizer::scope('.a\\{{color:red}', '[s]'));
    }

    public function test_rendered_is_tolerant_then_scoped_even_when_the_cache_is_down(): void
    {
        $css = '.a{color:red} @media (min-width:1px){.b{color:blue}}';
        $direct = CustomCssSanitizer::scope(CustomCssSanitizer::tolerant($css, 4096), '[s]');

        self::assertSame($direct, CustomCssSanitizer::rendered($css, 4096, '[s]'));
        self::assertSame($direct, CustomCssSanitizer::rendered($css, 4096, '[s]', memo: true));
        self::assertSame('', CustomCssSanitizer::rendered('.a{color:red', 4096, '[s]', memo: true));
        self::assertSame('.a{color:red}', CustomCssSanitizer::rendered('.a{color:red}', 4096));
    }
}
