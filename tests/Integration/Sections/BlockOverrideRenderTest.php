<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Modules\Sections\Document\DocumentNormalizer;
use Flute\Core\Modules\Sections\Renderer\BlockOverrides;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\BlockContract;
use Flute\Core\Modules\Sections\Sections\Catalog\LayoutSection;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;
use Flute\Core\Template\Template;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Sections\TemplateProbeSection;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class BlockOverrideRenderTest extends IntegrationTestCase
{
    public function test_override_replaces_view_inside_the_same_wrapper(): void
    {
        $html = $this->renderWith(new class implements BlockOverrides {
            public function covers(string $type, string $variant): bool
            {
                return true;
            }

            public function render(
                string $type,
                string $variant,
                array $model,
                array $parts,
                BlockContract $contract,
            ): ?string {
                return '<p class="mine">' . $model['title'] . '</p>';
            }

            public function styles(string $type): string
            {
                return '<style data-fs-override="' . $type . '">.mine{}</style>';
            }

            public function knows(string $type, string $variant): bool
            {
                return false;
            }

            public function variants(string $type): array
            {
                return [];
            }
        });

        self::assertStringContainsString('data-fs-block="probe.tpl"', $html);
        self::assertStringContainsString('<p class="mine">Hello</p>', $html);
        self::assertStringNotContainsString('probe[title=', $html);
        // two nodes of the same type, styles emitted once
        self::assertSame(2, substr_count($html, '<p class="mine">'));
        self::assertSame(1, substr_count($html, 'data-fs-override="probe.tpl"'));
    }

    public function test_null_override_renders_view(): void
    {
        $html = $this->renderWith(null);

        self::assertStringNotContainsString('class="mine"', $html);
        self::assertStringContainsString('probe[title=Hello]', $html);
    }

    public function test_throwing_override_falls_back_to_view(): void
    {
        $html = $this->renderWith(new class implements BlockOverrides {
            public function covers(string $type, string $variant): bool
            {
                return true;
            }

            public function render(
                string $type,
                string $variant,
                array $model,
                array $parts,
                BlockContract $contract,
            ): ?string {
                throw new \RuntimeException('boom');
            }

            public function styles(string $type): string
            {
                return '';
            }

            public function knows(string $type, string $variant): bool
            {
                return false;
            }

            public function variants(string $type): array
            {
                return [];
            }
        });

        self::assertStringContainsString('probe[title=Hello]', $html);
        self::assertStringContainsString('data-fs-block="probe.tpl"', $html);
        self::assertStringNotContainsString('boom', $html);
    }

    public function test_forked_variant_is_kept_only_when_overrides_know_it(): void
    {
        $app = $this->bootApp('/');
        $registry = new SectionRegistry();
        $registry->register(TemplateProbeSection::class);
        $doc = static fn(string $variant): array => [
            'version' => 3,
            'sections' => [[
                'id' => 's_1',
                'type' => 'probe.tpl',
                'variant' => $variant,
                'settings' => [],
            ]],
        ];

        // Unknown to the overrides: falls back to the built-in look instead of refusing the page.
        self::assertSame(
            'default',
            ( new DocumentNormalizer($registry) )->normalize($doc('mine'))['sections'][0]['variant'],
        );

        $app->bind(BlockOverrides::class, new class implements BlockOverrides {
            public function covers(string $type, string $variant): bool
            {
                return true;
            }

            public function render(
                string $type,
                string $variant,
                array $model,
                array $parts,
                BlockContract $contract,
            ): ?string {
                return null;
            }

            public function styles(string $type): string
            {
                return '';
            }

            public function knows(string $type, string $variant): bool
            {
                return $type === 'probe.tpl' && $variant === 'mine';
            }

            public function variants(string $type): array
            {
                return ['mine' => 'Mine'];
            }
        });

        $normalized = ( new DocumentNormalizer($registry) )->normalize($doc('mine'));
        self::assertSame('mine', $normalized['sections'][0]['variant']);
    }

    public function test_throwing_styles_falls_back_to_view(): void
    {
        $html = $this->renderWith(self::fake(
            static fn(): string => '<p class="mine">x</p>',
            static fn(): string => throw new \RuntimeException('styles boom'),
        ));

        self::assertSame(2, substr_count($html, 'probe[title=Hello]'));
        self::assertStringNotContainsString('class="mine"', $html);
        self::assertStringNotContainsString('styles boom', $html);
    }

    public function test_container_children_arrive_as_parts(): void
    {
        $html = $this->renderWith(
            self::fake(static fn(string $type, array $parts): ?string => $type === 'layout.section'
                ? '<div class="wrap">' . $parts['children'] . '</div>'
                : null),
            [['id' => 's_l', 'type' => 'layout.section', 'settings' => [], 'children' => [self::probe('s_c')]]],
        );

        self::assertMatchesRegularExpression(
            '~<div class="wrap">.*data-fs-block="probe\.tpl".*probe\[title=Hello\].*</div>~s',
            $html,
        );
    }

    public function test_model_is_not_built_when_nothing_covers_the_block(): void
    {
        $html = $this->renderWith(new class implements BlockOverrides {
            public function covers(string $type, string $variant): bool
            {
                return false;
            }

            public function render(
                string $type,
                string $variant,
                array $model,
                array $parts,
                BlockContract $contract,
            ): ?string {
                throw new \LogicException('render called without cover');
            }

            public function styles(string $type): string
            {
                return '';
            }

            public function knows(string $type, string $variant): bool
            {
                return false;
            }

            public function variants(string $type): array
            {
                return [];
            }
        });

        self::assertStringContainsString('probe[title=Hello]', $html);
        self::assertSame(0, TemplateProbeSection::$modelCalls);
    }

    public function test_renderer_adds_variant_keys_to_the_model(): void
    {
        $html = $this->renderWith(self::fake(
            static fn(string $type, array $parts, array $model): ?string => (
                '<p class="v">' . $model['variant'] . '|' . ( $model['variant_default'] ?? '' ) . '</p>'
            ),
        ));

        self::assertStringContainsString('<p class="v">default|1</p>', $html);
        self::assertGreaterThan(0, TemplateProbeSection::$modelCalls);
    }

    public function test_a_behaviour_hook_attaches_the_script_once(): void
    {
        $html = $this->renderWith(new BlockOverrideRenderer(static fn(): array => [
            'probe.tpl' => [
                'template' => '<div data-lx-carousel data-probe><div data-lx-track><p>{{title}}</p></div></div>',
                'css' => '',
                'label' => '',
            ],
        ]));

        self::assertSame(2, substr_count($html, 'data-lx-carousel'));
        // The script and sheet URLs are hashed asset-cache paths: each is there, and none of them twice.
        preg_match_all('/<(?:script|link)\b[^>]*\b(?:src|href)="([^"]+)"/', $html, $tags);
        self::assertNotSame([], preg_grep('/\.js(?:\?|$)/', $tags[1]));
        self::assertNotSame([], preg_grep('/\.css(?:\?|$)/', $tags[1]));
        self::assertSame(array_unique($tags[1]), $tags[1]);
        self::assertStringNotContainsString('[data-studio-component] [data-lx-panel]', $html);
    }

    public function test_section_views_receive_the_block_type(): void
    {
        $html = $this->renderWith(null);

        self::assertStringContainsString('probe[type=probe.tpl]', $html);
    }

    private function renderWith(?BlockOverrides $overrides, ?array $sections = null): string
    {
        $app = $this->bootApp('/');
        $app->get(Template::class)->addNamespace('sectest', self::projectPath('tests/Support/views'));

        if ($overrides !== null) {
            $app->bind(BlockOverrides::class, $overrides);
        }

        $registry = new SectionRegistry();
        $registry->register(TemplateProbeSection::class);
        $registry->register(LayoutSection::class);

        return ( new SectionRenderer($registry) )->render([
            'version' => 3,
            'sections' => $sections ?? [self::probe('s_1'), self::probe('s_2')],
        ], new SectionContext());
    }

    private static function probe(string $id): array
    {
        return ['id' => $id, 'type' => 'probe.tpl', 'variant' => 'default', 'settings' => ['title' => 'Hello']];
    }

    /** @param \Closure(string, array, array): ?string $render */
    private static function fake(\Closure $render, ?\Closure $styles = null): BlockOverrides
    {
        return new class($render, $styles) implements BlockOverrides {
            public function __construct(
                private readonly \Closure $render,
                private readonly ?\Closure $styles,
            ) {
            }

            public function covers(string $type, string $variant): bool
            {
                return true;
            }

            public function render(
                string $type,
                string $variant,
                array $model,
                array $parts,
                BlockContract $contract,
            ): ?string {
                return ( $this->render )($type, $parts, $model);
            }

            public function styles(string $type): string
            {
                return $this->styles === null ? '' : ( $this->styles )($type);
            }

            public function knows(string $type, string $variant): bool
            {
                return false;
            }

            public function variants(string $type): array
            {
                return [];
            }
        };
    }
}
