<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire {
    // Namespace-local stand-ins: the unit bootstrap does not load app/Helpers.
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replacements = []): string
        {
            return $replacements === [] ? $key : $key . ' ' . implode(',', array_map('strval', $replacements));
        }

        // StudioSiteSurfaceTest guards on `__` too: whichever file loads first defines both.
        function trans_choice(string $key, int $count): string
        {
            return $key . '#' . $count;
        }
    }
}

namespace Flute\Core\Modules\Studio\Overrides {
    // BlockOverrideStore::sheet translates field labels.
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replacements = []): string
        {
            return $key;
        }
    }
}

namespace Flute\Tests\Unit\Studio {
    use Flute\Admin\UI\Action\ActionResult;
    use Flute\Admin\UI\PageContext;
    use Flute\Core\Modules\Sections\Sections\SectionRegistry;
    use Flute\Core\Modules\Studio\Overrides\BlockOverrideLint;
    use Flute\Core\Modules\Studio\Overrides\BlockOverrideRefused;
    use Flute\Core\Modules\Studio\Overrides\BlockOverrideRenderer;
    use Flute\Core\Modules\Studio\Overrides\BlockOverrideStore;
    use Flute\Core\Modules\Studio\Overrides\VariantUsage;
    use Flute\Core\Modules\Studio\Site\LayerJournal;
    use Flute\Core\Modules\Studio\Site\SiteLayers;
    use Flute\Core\Modules\Studio\Wire\StudioBlocksSurface;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Support\Sections\TemplateProbeSection;
    use Flute\Tests\Unit\Studio\Site\SiteDatabase;

    final class StudioBlocksSurfaceTest extends FluteTestCase
    {
        private StudioBlocksSurface $surface;

        protected function setUp(): void
        {
            parent::setUp();

            $db = SiteDatabase::make();
            $layers = new SiteLayers($db, new LayerJournal(false));
            $registry = new SectionRegistry();
            $registry->register(TemplateProbeSection::class);
            $draft = static fn(): array => (array) $layers->get('blocks')['draft'];
            $unused = new class($db) extends VariantUsage {
                public function pages(string $type, string $variant): array
                {
                    return [];
                }
            };

            $this->surface = new StudioBlocksSurface(
                new BlockOverrideStore($layers, $registry, $unused),
                new BlockOverrideRenderer($draft),
                new BlockOverrideLint($registry),
            );
        }

        public function test_surface_needs_the_css_right(): void
        {
            self::assertFalse($this->surface->authorize($this->ctx([], ['sections.edit'])));
            self::assertTrue($this->surface->authorize($this->ctx([], ['sections.css'])));
        }

        public function test_read_describes_the_block(): void
        {
            $state = $this->state($this->act('read', ['type' => 'probe.tpl']));

            self::assertSame('ok', $state['status']);
            self::assertSame(['data-probe'], $state['contract']['hooks']);
            self::assertSame(['title'], $state['model']);
            self::assertSame('title', $state['fields'][0]['key']);
            self::assertSame([], $state['override']);
        }

        public function test_save_without_the_hook_is_invalid(): void
        {
            $state = $this->state($this->act('save', [
                'key' => 'probe.tpl',
                'template' => '<p>{{title}}</p>',
                'revision' => 0,
            ]));

            self::assertSame('invalid', $state['status']);
            self::assertStringContainsString('[data-probe]', $state['reason']);
            self::assertSame('studio.blocks.refused.missing_hooks [data-probe]', $state['message']);
        }

        public function test_reset_of_a_used_fork_is_refused_in_the_admins_words(): void
        {
            $db = SiteDatabase::make();
            $layers = new SiteLayers($db, new LayerJournal(false));
            $registry = new SectionRegistry();
            $registry->register(TemplateProbeSection::class);
            $used = new class($db) extends VariantUsage {
                public function pages(string $type, string $variant): array
                {
                    return ['Главная', 'Магазин'];
                }
            };
            $this->surface = new StudioBlocksSurface(
                new BlockOverrideStore($layers, $registry, $used),
                new BlockOverrideRenderer(static fn(): array => (array) $layers->get('blocks')['draft']),
                new BlockOverrideLint($registry),
            );
            $this->act('save', [
                'key' => 'probe.tpl@neo',
                'template' => '<p data-probe>{{title}}</p>',
                'revision' => 0,
            ]);

            $result = $this->act('reset', ['key' => 'probe.tpl@neo', 'revision' => 1]);
            $state = $this->state($result);

            self::assertSame('invalid', $state['status']);
            self::assertStringContainsString('variant is used on: Главная, Магазин', $state['reason']);
            self::assertSame('studio.blocks.refused.used_by Главная, Магазин', $state['message']);
            self::assertContains(
                [
                    'event' => 'flute:toast',
                    'payload' => ['message' => 'studio.blocks.reset_refused', 'type' => 'error'],
                ],
                $result->operations(),
            );
        }

        /** @return iterable<string, array{0: \InvalidArgumentException, 1: string}> */
        public static function refusals(): iterable
        {
            yield 'coded' => [new BlockOverrideRefused('x', 'too_large', [
                    'max' => 10,
                ]), 'studio.blocks.refused.too_large 10'];
            yield 'builtin' => [
                new BlockOverrideRefused('x', 'builtin_variant', ['variant' => 'split', 'type' => 'hero']),
                'studio.blocks.refused.builtin_variant split,hero',
            ];
            yield 'uncoded' => [new \InvalidArgumentException('odd'), 'studio.blocks.refused.other odd'];
        }

        #[\PHPUnit\Framework\Attributes\DataProvider('refusals')]
        public function test_refusal_message_maps_the_reason_code(\InvalidArgumentException $e, string $expected): void
        {
            self::assertSame($expected, StudioBlocksSurface::message($e));
        }

        public function test_store_refusals_carry_a_code(): void
        {
            $state = $this->state($this->act('save', [
                'key' => 'Bad Key',
                'template' => '<p data-probe>x</p>',
                'revision' => 0,
            ]));

            self::assertSame('studio.blocks.refused.bad_key', $state['message']);
        }

        public function test_a_fresh_save_stores_the_look_with_the_blocks_classes_renamed(): void
        {
            $saved = $this->state($this->act('save', [
                'key' => 'probe.tpl@neo',
                'template' => '<p data-probe class="fs-probe__text">{{title}}</p>',
                'css' => '.fs-probe__text { margin: 0; }',
                'fresh' => '1',
                'revision' => 0,
            ]));

            self::assertSame('saved', $saved['status']);
            self::assertStringContainsString('own-probe__text', $saved['override']['probe.tpl@neo']['template']);
            self::assertStringContainsString('.own-probe__text', $saved['override']['probe.tpl@neo']['css']);
        }

        public function test_save_then_reset_round_trip(): void
        {
            $saved = $this->state($this->act('save', [
                'key' => 'probe.tpl@neo',
                'template' => '<p data-probe>{{title}}</p>',
                'label' => 'Neo',
                'revision' => 0,
            ]));

            self::assertSame('saved', $saved['status']);
            self::assertSame(1, $saved['revision']);

            $read = $this->state($this->act('read', ['type' => 'probe.tpl']));
            self::assertArrayHasKey('probe.tpl@neo', $read['override']);
            self::assertSame(['neo' => 'Neo'], $read['variants']);

            $stale = $this->state($this->act('reset', ['key' => 'probe.tpl@neo', 'revision' => 0]));
            self::assertSame('stale', $stale['status']);

            $reset = $this->state($this->act('reset', ['key' => 'probe.tpl@neo', 'revision' => 1]));
            self::assertSame('saved', $reset['status']);
            self::assertSame([], $reset['override']);
        }

        /** @return iterable<string, array{0: string, 1: string, 2: string, 3: int, 4: int}> template, code, severity, line, col */
        public static function lintedTemplates(): iterable
        {
            yield 'dropped tag' => ["<p data-probe>x</p>\n<script>x</script>", 'script_tag', 'warning', 2, 1];
            yield 'dropped attribute' => [
                '<p data-probe>x</p><div onclick="x">y</div>',
                'scripted_attribute',
                'warning',
                1,
                25,
            ];
            yield 'same tag twice, second one' => [
                "<p data-probe>a</p>\n<p>b</p><p title=\"{{&x}}\">c</p>",
                'section_in_attribute',
                'warning',
                2,
                12,
            ];
            yield 'attribute value shape' => ['<p data-probe tabindex="abc">x</p>', 'value', 'warning', 1, 15];
            yield 'template too large' => [str_repeat('x', 20_001), 'too_large', 'error', 1, 1];
            yield 'literal url' => ['<p data-probe><a href="javascript:x">y</a></p>', 'url', 'warning', 1, 18];
            yield 'class characters' => ['<p data-probe class="a!b">x</p>', 'class', 'warning', 1, 15];
            yield 'unknown part' => ["<p data-probe>\n  ё {{&children}}</p>", 'unknown_part', 'warning', 2, 5];
            yield 'unclosed section' => ['<p data-probe>{{#title}}x</p>', 'unclosed_section', 'warning', 1, 15];
            yield 'missing hook' => ['<p>{{title}}</p>', 'missing_hook', 'error', 1, 1];
            yield 'empty after cleaning' => ['<script>x</script>', 'empty', 'error', 1, 1];
        }

        #[\PHPUnit\Framework\Attributes\DataProvider('lintedTemplates')]
        public function test_lint_positions_each_template_rule(
            string $template,
            string $code,
            string $severity,
            int $line,
            int $col,
        ): void {
            $found = $this->lint(['key' => 'probe.tpl@neo', 'template' => $template])['template'];
            $hit = array_values(array_filter($found, static fn(array $d): bool => $d['code'] === $code));

            self::assertNotEmpty($hit, $code . ' in ' . json_encode($found));
            self::assertSame([$severity, $line, $col], [$hit[0]['severity'], $hit[0]['line'], $hit[0]['col']]);
            self::assertSame('studio.blocks.lint.' . $code, $hit[0]['message']);
        }

        /** @return iterable<string, array{0: string, 1: string, 2: int, 3: int}> css, code, line, col */
        public static function lintedCss(): iterable
        {
            yield 'forbidden rule' => ["& { color: red }\n/* ok */ @import 'x';", 'css_forbidden', 2, 10];
            yield 'remote url' => ['& { background: url(https://x.test/a.png) }', 'css_url', 1, 17];
            yield 'stray brace' => ['& { color: red } }', 'css_unbalanced', 1, 18];
            yield 'unclosed block' => ["& { color: red }\n.a { x: y", 'css_unbalanced', 2, 4];
            yield 'too large' => [str_repeat('a', BlockOverrideStore::MAX_CSS + 1), 'css_too_large', 1, 1];
        }

        #[\PHPUnit\Framework\Attributes\DataProvider('lintedCss')]
        public function test_lint_positions_each_css_rule(string $css, string $code, int $line, int $col): void
        {
            $found = $this->lint(['key' => 'probe.tpl', 'css' => $css])['css'];

            self::assertCount(1, $found);
            self::assertSame([$code, 'error', $line, $col], [
                $found[0]['code'],
                $found[0]['severity'],
                $found[0]['line'],
                $found[0]['col'],
            ]);
        }

        public function test_block_scope_lints_css_against_the_block_cap_only(): void
        {
            $out = $this->lint(['scope' => 'block', 'template' => '<p>x</p>', 'css' => str_repeat('a', 5000)]);

            self::assertArrayNotHasKey('template', $out);
            self::assertSame('css_too_large', $out['css'][0]['code']);
        }

        /** The lint runs the checks save runs: no error ⇔ the save goes through. */
        public function test_lint_errors_match_what_save_refuses(): void
        {
            $cases = [
                ['<p data-probe onclick="x">{{title}}</p>', ''],
                ['<p>{{title}}</p>',                        ''],
                ['<p data-probe>x</p>',                     '& { color: red'],
                ['<script>x</script>',                      ''],
                ['<p data-probe>{{&children}}</p>',         '& { background: url(/a.png) }'],
            ];

            foreach ($cases as $i => [$template, $css]) {
                $lint = $this->lint(['key' => 'probe.tpl', 'template' => $template, 'css' => $css]);
                $errors = array_filter(
                    [...$lint['template'], ...$lint['css']],
                    static fn(array $d): bool => $d['severity'] === 'error',
                );
                $saved = $this->state($this->act('save', [
                    'key' => 'probe.tpl',
                    'template' => $template,
                    'css' => $css,
                    'revision' => $i === 0 ? 0 : $this->state($this->act('read', ['type' => 'probe.tpl']))['revision'],
                ]));

                self::assertSame($errors === [], $saved['status'] === 'saved', $template . ' / ' . $css);
            }
        }

        public function test_lint_of_an_unknown_type_is_an_error(): void
        {
            $found = $this->lint(['key' => 'nope.block', 'template' => '<p>x</p>'])['template'];

            self::assertSame(['unknown_type', 'error', 1, 1], [
                $found[0]['code'],
                $found[0]['severity'],
                $found[0]['line'],
                $found[0]['col'],
            ]);
        }

        public function test_lint_writes_nothing(): void
        {
            $this->lint(['key' => 'probe.tpl', 'template' => '<p data-probe>x</p>', 'css' => '']);

            self::assertSame(0, $this->state($this->act('read', ['type' => 'probe.tpl']))['revision']);
        }

        private function lint(array $input): array
        {
            foreach ($this->act('lint', $input)->operations() as $operation) {
                if ($operation['event'] === StudioBlocksSurface::EVENT_LINT) {
                    return (array) $operation['payload'];
                }
            }

            self::fail('no lint event');
        }

        private function act(string $action, array $input): ActionResult
        {
            $ctx = $this->ctx($input, ['sections.css']);
            $descriptor = $this->surface->actions($ctx)->get($action);

            self::assertNotNull($descriptor, $action);
            self::assertTrue($descriptor->isAuthorized($ctx), $action . ' not authorized');

            return $descriptor->run($ctx, static fn(): never => throw new \LogicException());
        }

        private function state(ActionResult $result): array
        {
            foreach ($result->operations() as $operation) {
                if ($operation['event'] === StudioBlocksSurface::EVENT_STATE) {
                    return (array) $operation['payload'];
                }
            }

            self::fail('no state event');
        }

        /** @param list<string> $rights */
        private function ctx(array $input, array $rights): PageContext
        {
            return new PageContext($input, [], static fn(array $asked): bool => array_diff($asked, $rights) === []);
        }
    }
}
