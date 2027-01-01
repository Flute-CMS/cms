<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Modules\Sections\Renderer\BlockOverrides;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Catalog\ButtonGroupSection;
use Flute\Core\Modules\Sections\Sections\Catalog\CtaBannerSection;
use Flute\Core\Modules\Sections\Sections\Catalog\DefaultTemplate;
use Flute\Core\Modules\Sections\Sections\Catalog\DividerSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FaqSection;
use Flute\Core\Modules\Sections\Sections\Catalog\FeatureCardsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeadingSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\Catalog\ImageSection;
use Flute\Core\Modules\Sections\Sections\Catalog\RichTextSection;
use Flute\Core\Modules\Sections\Sections\Catalog\SocialsSection;
use Flute\Core\Modules\Sections\Sections\Catalog\StatSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TextSection;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;
use Flute\Tests\Support\IntegrationTestCase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class DefaultTemplateParityTest extends IntegrationTestCase
{
    private const CLASSES = [
        HeroSection::class,
        RichTextSection::class,
        FeatureCardsSection::class,
        CtaBannerSection::class,
        FaqSection::class,
        SocialsSection::class,
        HeadingSection::class,
        TextSection::class,
        ImageSection::class,
        ButtonGroupSection::class,
        StatSection::class,
        DividerSection::class,
    ];

    /** Through the renderer: Blade first, then the same document with the template bound as override. */
    #[DataProvider('documents')]
    public function test_template_matches_view_through_renderer(
        string $type,
        array $settings,
        string $mode,
        string $variant = 'default',
    ): void {
        $app = $this->bootApp('/');
        $registry = new SectionRegistry();

        foreach (self::CLASSES as $class) {
            $registry->register($class);
        }

        $class = $registry->get($type);
        self::assertNotNull($class);
        self::assertNotNull($class::template(), $type . ' has no default template');

        $doc = [
            'version' => 3,
            'sections' => [[
                'id' => 's_1',
                'type' => $type,
                'variant' => $variant,
                'settings' => array_replace($class::defaultSettings(), $settings),
            ]],
        ];
        $ctx = new SectionContext($mode);
        $blade = ( new SectionRenderer($registry) )->render($doc, $ctx);

        $app->bind(BlockOverrides::class, self::templateOverrides());
        $template = ( new SectionRenderer($registry) )->render($doc, $ctx);

        self::assertNotSame($blade, $template, 'override did not apply');
        self::assertParity($blade, $template);

        if ($type === 'faq') {
            foreach ([$blade, $template] as $html) {
                $dom = new \DOMDocument();
                @$dom->loadHTML($html, LIBXML_NONET);
                $xpath = new \DOMXPath($dom);
                $questions = $xpath->query('//*[@itemscope and @itemtype="https://schema.org/Question"]');
                self::assertNotFalse($questions);
                self::assertCount(count($settings['items']), $questions);
                foreach ($questions as $i => $question) {
                    self::assertInstanceOf(\DOMElement::class, $question);
                    self::assertSame($settings['items'][$i]['question'], $xpath->evaluate(
                        'string(.//*[@itemprop="name"])',
                        $question,
                    ));
                    self::assertSame($settings['items'][$i]['answer'], $xpath->evaluate(
                        'string(.//*[@itemprop="acceptedAnswer" and @itemscope and @itemtype="https://schema.org/Answer"]//*[@itemprop="text"])',
                        $question,
                    ));
                }
            }
        }
    }

    /** Data branches a fresh install cannot reach through the renderer (live rows): view vs template directly. */
    #[DataProvider('dataBranches')]
    public function test_template_matches_view_with_data(string $class, array $settings, array $data): void
    {
        $this->bootApp('/');
        /** @var class-string<Section> $class */
        $settings = array_replace($class::defaultSettings(), $settings);
        $blade = (string) view($class::view(), [
            'settings' => $settings,
            'data' => $data,
            'variant' => 'default',
            'children' => [],
        ])->render();

        self::assertParity($blade, self::fill($class, $settings, $data));
    }

    public function test_focus_point_becomes_snapped_classes(): void
    {
        $probe = new class {
            use DefaultTemplate;

            public static function key(): string
            {
                return 'probe';
            }

            public static function snap(string $focus): string
            {
                return self::snapFocus($focus);
            }
        };

        self::assertSame('fs-fx-30 fs-fy-80', $probe::snap('33.3% 76%'));
        self::assertSame('fs-fx-0 fs-fy-100', $probe::snap('0% 100%'));
        self::assertSame('', $probe::snap(''));
        self::assertSame('', $probe::snap('center'));
    }

    public function test_missing_local_image_yields_no_url(): void
    {
        $this->bootApp('/');
        $probe = new class {
            use DefaultTemplate;

            public static function key(): string
            {
                return 'probe';
            }

            public static function url(string $path): string
            {
                return self::imageUrl($path);
            }
        };

        self::assertSame('', $probe::url('assets/img/missing-on-purpose.png'));
        self::assertStringContainsString('assets/img/auth-modal.jpg', $probe::url('assets/img/auth-modal.jpg'));
        self::assertNotSame('', $probe::url('https://cdn.example.com/x.png'));
    }

    public static function documents(): iterable
    {
        $head = ['eyebrow' => 'Season 4', 'title' => 'Welcome home', 'subtitle' => 'Play with friends & rivals'];

        yield 'hero' => [
            'hero',
            $head + ['cta_label' => 'Join', 'cta_url' => '/join', 'image' => 'assets/img/auth-modal.jpg'],
            'public',
        ];
        yield 'hero bare' => ['hero', ['title' => 'Only a title'], 'public'];
        yield 'rich-text' => [
            'rich-text',
            ['content' => '<p>Hello <strong>world</strong></p><ul><li>One</li></ul>'],
            'public',
        ];
        yield 'feature-cards' => [
            'feature-cards',
            $head
                + [
                    'columns' => '4',
                    'cards' => [
                        ['title' => 'Fast', 'text' => 'No lag', 'icon' => 'sl.linear.lightning'],
                        ['title' => 'Linked', 'text' => '', 'link' => '/about'],
                    ],
                ],
            'public',
        ];
        yield 'feature-cards carousel' => [
            'feature-cards',
            [
                'title' => 'Modes',
                'cards' => [
                    ['title' => 'Arena', 'text' => '1v1', 'link' => '/arena'],
                    ['title' => 'Duel', 'text' => '2v2', 'icon' => 'tb.outline.sword'],
                ],
            ],
            'public',
            'carousel',
        ];
        yield 'faq' => [
            'faq',
            $head
                + [
                    'items' => [
                        ['question' => 'How to join?', 'answer' => 'Press Play.'],
                        ['question' => 'Is it free?', 'answer' => 'Yes & always.'],
                    ],
                ],
            'public',
        ];
        yield 'faq closed' => [
            'faq',
            ['open_first' => '', 'items' => [['question' => 'Q', 'answer' => 'A']]],
            'public',
        ];
        yield 'cta-banner' => [
            'cta-banner',
            $head + ['cta_label' => 'Discord', 'cta_url' => 'https://discord.gg/x'],
            'public',
        ];
        yield 'cta-banner plain' => ['cta-banner', ['accent' => ''], 'public'];
        yield 'socials' => ['socials', $head, 'public'];
        yield 'ui.heading' => ['ui.heading', ['text' => 'Rules', 'level' => 'h3'], 'public'];
        yield 'ui.text' => ['ui.text', ['body' => '<p>Body <em>text</em></p>'], 'public'];
        yield 'ui.image' => [
            'ui.image',
            ['image' => 'assets/img/social-image.png', 'alt' => 'Map', 'ratio' => '16-9'],
            'public',
        ];
        yield 'ui.image empty' => ['ui.image', [], 'public'];
        yield 'ui.button-group' => [
            'ui.button-group',
            [
                'buttons' => [
                    ['label' => 'Play', 'href' => '/play', 'style' => 'primary', 'icon' => 'sl.linear.play'],
                    ['label' => 'Rules', 'href' => '/rules', 'style' => 'ghost'],
                ],
            ],
            'public',
        ];
        yield 'ui.button-group empty' => ['ui.button-group', [], 'public'];
        yield 'ui.stat' => [
            'ui.stat',
            ['value' => '128', 'label' => 'Players online', 'icon' => 'sl.linear.users-group-rounded'],
            'public',
        ];
        yield 'ui.divider' => ['ui.divider', [], 'public'];
    }

    public static function dataBranches(): iterable
    {
        $head = ['title' => 'Our servers'];

        yield 'hero with a server' => [
            HeroSection::class,
            ['title' => 'Play now'],
            [
                'server' => [
                    'name' => 'Retake',
                    'address' => '1.2.3.4:27017',
                    'connect' => [
                        'id' => 3,
                        'steam' => true,
                        'addresses' => [
                            ['address' => '1.2.3.4:27017', 'label' => '', 'primary' => true],
                            ['address' => '5.6.7.8:27017', 'label' => 'Moscow', 'countries' => ['RU'], 'check' => ''],
                        ],
                    ],
                    'link' => 'steam://connect/1.2.3.4:27017',
                    'online' => true,
                    'players' => 3,
                    'max_players' => 10,
                ],
            ],
        ];
        yield 'hero with an offline server' => [
            HeroSection::class,
            ['title' => 'Play now'],
            ['server' => [
                'name' => 'Arena',
                'address' => '1.2.3.4:27016',
                'online' => false,
                'players' => 0,
                'max_players' => 10,
            ]],
        ];
        yield 'socials rows' => [
            SocialsSection::class,
            $head + ['show_labels' => '1'],
            [
                'socials' => [
                    ['name' => 'Discord', 'url' => 'https://discord.gg/x', 'icon' => 'si.brands.discord'],
                    ['name' => 'Telegram', 'url' => 'https://t.me/x', 'icon' => ''],
                ],
            ],
        ];
        yield 'socials icons only' => [
            SocialsSection::class,
            $head,
            [
                'socials' => [
                    ['name' => 'Discord', 'url' => 'https://discord.gg/x', 'icon' => 'si.brands.discord'],
                ],
            ],
        ];
        yield 'feature-cards art' => [
            FeatureCardsSection::class,
            [
                'title' => 'Modes',
                'cards' => [
                    [
                        'title' => 'Arena',
                        'text' => '1v1',
                        'image' => 'assets/img/auth-modal.jpg',
                        'icon' => 'tb.outline.sword',
                        'link' => '/arena',
                    ],
                ],
            ],
            [],
        ];
        yield 'ui.image linked' => [
            ImageSection::class,
            ['image' => 'assets/img/social-image.png', 'href' => '/gallery', 'fit' => 'contain'],
            [],
        ];
    }

    /** @param class-string<Section> $class */
    private static function fill(string $class, array $settings, array $data): string
    {
        return (string) self::templateOverrides()
            ->render(
                $class::key(),
                'default',
                $class::model($settings, $data),
                $class::parts($settings, $data, []),
                $class::contract(),
            );
    }

    private static function assertParity(string $blade, string $template): void
    {
        self::assertSame(self::text($blade), self::text($template), 'text differs');

        $have = self::classes($template);

        foreach (self::classes($blade) as $token) {
            self::assertContains($token, $have, 'template output lacks class ' . $token);
        }

        $have = self::attributes($template);

        foreach (self::attributes($blade) as $pair) {
            self::assertContains($pair, $have, 'template output lacks ' . $pair);
        }

        self::assertSame(substr_count($blade, '<svg'), substr_count($template, '<svg'), 'icon count differs');

        // valueless hooks the CSS and layout.js key on
        foreach (['open', 'data-fs-scroller', 'data-fs-track', 'data-fs-arrows'] as $name) {
            $count = static fn(string $html): int => (int) preg_match_all('/<[^>]*\s' . $name . '(?=[\s=>])/', $html);
            self::assertSame($count($blade), $count($template), 'count of [' . $name . '] differs');
        }
    }

    /** @return list<string> name="value" pairs of the attributes CSS, Studio and assistive tech read */
    private static function attributes(string $html): array
    {
        $html = (string) preg_replace('~<link\b[^>]*>|<script\b.*?</script>|<svg\b.*?</svg>~is', '', $html); // assets go out with the first render only; icon SVG is counted apart
        preg_match_all(
            '/\s(href|src|alt|role|aria-value[a-z]+|data-fs-scroll|data-fs-slot|data-fs-ratio|data-fs-fit|data-fs-style|aria-label)="([^"]*)"/',
            $html,
            $m,
            PREG_SET_ORDER,
        );

        return array_values(array_unique(array_map(
            static fn(array $a): string => $a[1] . '="' . html_entity_decode($a[2], ENT_QUOTES | ENT_HTML5) . '"',
            $m,
        )));
    }

    private static function text(string $html): string
    {
        $html = (string) preg_replace('~<(style|script)\b.*?</\1>~si', '', $html);

        return trim((string) preg_replace(
            '/\s+/u',
            ' ',
            html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5),
        ));
    }

    /** @return list<string> fs-* and is-* state tokens (icon SVG classes are the icon set's, not the block's) */
    private static function classes(string $html): array
    {
        preg_match_all('/\sclass="([^"]*)"/', $html, $m);
        $tokens = preg_split('/\s+/', implode(' ', $m[1])) ?: [];

        return array_values(array_unique(array_filter(
            $tokens,
            static fn(string $t): bool => str_starts_with($t, 'fs-') || str_starts_with($t, 'is-'),
        )));
    }

    private static function templateOverrides(): BlockOverrideRenderer
    {
        $layer = [];

        foreach (self::CLASSES as $class) {
            $layer[$class::key()] = ['template' => (string) $class::template()];
        }

        return new BlockOverrideRenderer(static fn(): array => $layer);
    }
}
