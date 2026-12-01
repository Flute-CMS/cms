<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Studio\Components\ComponentMarkup;
use Flute\Core\Modules\Studio\Components\ComponentStore;
use Flute\Core\Modules\Studio\Components\Data\ComponentSource;
use Flute\Core\Modules\Studio\Components\Data\ComponentSources;
use Flute\Core\Modules\Studio\Components\Data\CoreSources;
use Flute\Core\Modules\Studio\Site\LayerJournal;
use Flute\Core\Modules\Studio\Site\SiteLayers;
use Flute\Core\Surfaces\SurfaceKeys;
use Flute\Core\Surfaces\SurfaceRegistry;
use Flute\Tests\Unit\Studio\Site\SiteDatabase;
use PHPUnit\Framework\TestCase;

final class ComponentSourcesTest extends TestCase
{
    private const POOL = [
        'srv' => [
            'label' => 'Servers',
            'html' => '<ul>{{#items}}<li><a href="{{link}}">{{title}}</a> {{players}}</li>{{/items}}</ul>',
            'css' => '',
            'fields' => [],
        ],
    ];

    private const STATIC = ['component' => 'srv', 'items' => [['title' => 'Static', 'link' => '/s']]];

    public function test_core_and_module_sources_resolve_through_the_surface_registry(): void
    {
        $registry = new SurfaceRegistry();
        CoreSources::register($registry);
        $registry->add(SurfaceKeys::STUDIO_COMPONENT_SOURCE, self::fake('bans', []));
        $sources = new ComponentSources($registry);

        self::assertContains('servers', array_keys($sources->all()));
        self::assertContains('bans', array_keys($sources->all()));
        self::assertNull($sources->get('nope'));
        self::assertContains(
            'bans — test rows · row fields: title · params: game: game id; limit: 1-12',
            $sources->brief(),
        );
    }

    public function test_rows_swallow_a_failing_source_and_keep_only_declared_params_and_scalars(): void
    {
        $seen = [];
        $sources = self::sources(
            self::fake('boom', static fn(): array => throw new \RuntimeException('db down')),
            self::fake('ok', static function (array $params, int $limit) use (&$seen): array {
                $seen = [$params, $limit];

                return [['title' => 'A', 'bad' => ['x'], 'Bad-Key' => 1], ['title' => 'B'], ['title' => 'C']];
            }),
        );

        self::assertSame([], $sources->rows('boom'));
        self::assertSame([], $sources->rows('missing'));
        self::assertSame([['title' => 'A'], ['title' => 'B']], $sources->bound('ok game=730 junk=1 limit=2'));
        self::assertSame([['game' => '730'], 2], $seen);
        self::assertSame([], $sources->bound(''));
    }

    public function test_a_bound_component_fills_the_loop_with_escaped_live_rows(): void
    {
        $store = self::store(self::sources(self::fake('live', [
            ['title' => '<b>Arena</b>', 'players' => 12, 'link' => 'javascript:alert(1)'],
            ['title' => 'Two', 'players' => 3, 'link' => 'steam://connect/1.2.3.4:27015'],
        ])));
        $html = $store->render(['source' => 'live'] + self::STATIC, self::POOL);

        self::assertStringContainsString('<a href="#">&lt;b&gt;Arena&lt;/b&gt;</a> 12', $html);
        self::assertStringContainsString('<a href="steam://connect/1.2.3.4:27015">Two</a> 3', $html);
        self::assertStringNotContainsString('Static', $html);
        self::assertStringNotContainsString('javascript', $html);
    }

    public function test_fill_keeps_the_static_cards_past_the_live_rows_so_a_row_is_never_thinner_than_drawn(): void
    {
        $store = self::store(self::sources(self::fake('live', [[
            'title' => 'Arena',
            'players' => 12,
            'link' => '/a',
        ]])));
        $static =
            [
                'items' => [
                    ['title' => 'One', 'link' => '/1'],
                    ['title' => 'Two', 'link' => '/2'],
                    ['title' => 'Three', 'link' => '/3'],
                ],
            ] + self::STATIC;

        $filled = $store->render(['source' => 'live fill=1'] + $static, self::POOL);
        self::assertStringContainsString('Arena', $filled);
        self::assertStringNotContainsString('One', $filled);
        self::assertStringContainsString('<a href="/2">Two</a>', $filled);
        self::assertStringContainsString('<a href="/3">Three</a>', $filled);
        self::assertStringNotContainsString('Two', $store->render(['source' => 'live'] + $static, self::POOL));
    }

    public function test_static_items_are_the_fallback_when_the_source_is_missing_empty_or_failing(): void
    {
        $store = self::store(self::sources(
            self::fake('empty', []),
            self::fake('boom', static fn(): array => throw new \RuntimeException('x')),
        ));

        foreach (['', 'unknown', 'empty', 'boom limit=3'] as $binding) {
            self::assertStringContainsString(
                '<a href="/s">Static</a>',
                $store->render(['source' => $binding] + self::STATIC, self::POOL),
                $binding,
            );
        }
    }

    public function test_markup_keeps_behaviour_hooks_and_buttons_and_still_strips_scripts(): void
    {
        $clean = ComponentMarkup::clean(
            '<div data-lx-tabs data-foo="1" onclick="x()"><button data-lx-tab="{{title}}" type="submit" onmouseover="x()">A</button>'
            . '<div data-lx-panel="ranked">p</div><div data-lx-panel="a b">bad</div><script>alert(1)</script>'
            . '<div data-lx-carousel><div data-lx-track><img src="/x.png" alt=""></div><button data-lx-prev>‹</button><button data-lx-next>›</button></div></div>',
        );

        foreach ([
            'data-lx-tabs',
            'data-lx-tab="{{title}}"',
            'type="button"',
            'data-lx-panel="ranked"',
            'data-lx-carousel',
            'data-lx-track',
            'data-lx-prev',
            'data-lx-next',
        ] as $kept) {
            self::assertStringContainsString($kept, $clean);
        }

        foreach (['data-foo', 'onclick', 'onmouseover', 'submit', '<script', 'alert', 'data-lx-panel="a b"'] as $gone) {
            self::assertStringNotContainsString($gone, $clean);
        }
    }

    public function test_the_behaviour_allow_list_is_exact(): void
    {
        self::assertSame(
            [
                'data-lx-live',
                'data-lx-toggle',
                'data-lx-target',
                'data-lx-dialog',
                'data-lx-count',
                'data-copy',
                'data-copy-label',
                'data-lx-tabs',
                'data-lx-tab',
                'data-lx-panel',
                'data-lx-carousel',
                'data-lx-track',
                'data-lx-prev',
                'data-lx-next',
                'data-lx-embed',
                'data-lx-video',
                'data-lx-play',
                'data-lx-marquee',
                'data-lx-enter',
                'data-fs-until',
                'data-fs-unit',
                'data-fs-after',
                'data-lightbox',
            ],
            ComponentMarkup::BEHAVIOURS,
        );
    }

    public function test_markup_keeps_the_declarative_hooks_and_strips_author_htmx_and_code(): void
    {
        $dropped = [];
        $clean = ComponentMarkup::clean(
            '<div data-lx-live="30s" hx-get="/admin/api/users" hx-trigger="load" hx-post="/x" hx-on:click="alert(1)">'
            . '<button data-lx-toggle="menu" onclick="x()" data-copy="{{title}}"><span data-copy-label>IP</span></button>'
            . '<div data-lx-target="menu" data-lx-dialog>m</div><strong data-lx-count>1 234</strong>'
            . '<a href="javascript:alert(1)">x</a><script>fetch("/x")</script>'
            . '<p data-lx-live="1s">fast</p><p data-lx-live="{{meta}}">slot</p><p data-lx-live="">empty</p><p data-lx-nope="1">n</p></div>',
            [],
            static function (\DOMElement $el, string $why, ?string $attr) use (&$dropped): void {
                $dropped[] = $why . ':' . ( $attr ?? $el->tagName );
            },
        );

        foreach ([
            'data-lx-live="30s"',
            'data-lx-toggle="menu"',
            'data-copy="{{title}}"',
            'data-copy-label',
            'data-lx-target="menu"',
            'data-lx-dialog',
            'data-lx-count',
            'data-lx-live="{{meta}}"',
        ] as $kept) {
            self::assertStringContainsString($kept, $clean);
        }

        foreach ([
            'hx-',
            'onclick',
            'javascript:',
            '<script',
            'fetch',
            '"1s"',
            'data-lx-live=""',
            'data-lx-nope',
        ] as $gone) {
            self::assertStringNotContainsString($gone, $clean);
        }

        self::assertContains('scripted_attribute:hx-get', $dropped);
        self::assertContains('scripted_attribute:onclick', $dropped);
        self::assertContains('script_tag:script', $dropped);
        self::assertContains('live_interval:data-lx-live', $dropped);
    }

    public function test_a_component_without_a_source_never_asks_for_live_refresh(): void
    {
        $pool = [
            'srv' =>
                ['html' => '<ul data-lx-live="30s">{{#items}}<li>{{title}}</li>{{/items}}</ul>'] + self::POOL['srv'],
        ];
        $store = self::store(self::sources(self::fake('servers', static fn(): array => [['title' => 'Live']])));

        self::assertStringContainsString('data-lx-live="30s"', $store->render(
            self::STATIC + ['source' => 'servers'],
            $pool,
        ));
        self::assertStringNotContainsString('data-lx-live', $store->render(self::STATIC, $pool));
    }

    private static function store(ComponentSources $sources): ComponentStore
    {
        return new ComponentStore(new SiteLayers(SiteDatabase::make(), new LayerJournal(false)), $sources);
    }

    private static function sources(ComponentSource ...$sources): ComponentSources
    {
        $registry = new SurfaceRegistry();

        foreach ($sources as $source) {
            $registry->add(SurfaceKeys::STUDIO_COMPONENT_SOURCE, $source);
        }

        return new ComponentSources($registry);
    }

    /** @param list<array<string, scalar>>|\Closure $rows */
    private static function fake(string $key, array|\Closure $rows): ComponentSource
    {
        return new class($key, $rows) implements ComponentSource {
            public function __construct(
                private readonly string $key,
                private readonly array|\Closure $rows,
            ) {
            }

            public function key(): string
            {
                return $this->key;
            }

            public function label(): string
            {
                return $this->key;
            }

            public function description(): string
            {
                return 'test rows';
            }

            public function params(): array
            {
                return ['game' => 'game id'];
            }

            public function fields(): array
            {
                return ['title'];
            }

            public function rows(array $params, int $limit): array
            {
                return $this->rows instanceof \Closure ? ( $this->rows )($params, $limit) : $this->rows;
            }
        };
    }
}
