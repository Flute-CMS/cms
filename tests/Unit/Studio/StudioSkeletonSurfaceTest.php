<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire {
    // Namespace-local stand-ins: the unit bootstrap does not load app/Helpers.
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replacements = []): string
        {
            return $replacements === [] ? $key : $key . ' ' . implode(',', array_map('strval', $replacements));
        }

        function trans_choice(string $key, int $count): string
        {
            return $key . '#' . $count;
        }
    }
}

namespace Flute\Core\Modules\Studio\Overrides {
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
    use Flute\Core\Modules\Studio\Site\LayerJournal;
    use Flute\Core\Modules\Studio\Site\SiteLayers;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonLint;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonRenderer;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
    use Flute\Core\Modules\Studio\Wire\StudioSkeletonSurface;
    use Flute\Core\Theme\ThemeManager;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Studio\Site\SiteDatabase;
    use Flute\Tests\Unit\Studio\Skeleton\SkeletonRendererTest;
    use Flute\Tests\Unit\Studio\Skeleton\SkeletonThemes;

    final class StudioSkeletonSurfaceTest extends FluteTestCase
    {
        private const BOTH = ['sections.css', 'sections.theme'];

        private const OWN = '<div class="ly">{{&header}}<div class="body">{{&main}}</div>{{&footer}}</div>';

        private SkeletonThemes $themes;

        private StudioSkeletonSurface $surface;

        protected function setUp(): void
        {
            parent::setUp();
            // Loads the renderer's namespace stand-ins (user, frame, site_brand, url) its model() calls.
            class_exists(SkeletonRendererTest::class);
            SkeletonRendererTest::$rights = null;

            $this->themes = new SkeletonThemes(self::createStub(ThemeManager::class));
            $layers = new SiteLayers(SiteDatabase::make(), new LayerJournal(false));
            $frame = $this->themes->frame;

            $this->surface = new StudioSkeletonSurface(
                new SkeletonStore($layers, $frame),
                new SkeletonLint($frame),
                new SkeletonRenderer($frame, static fn(): ?array => null),
                $frame,
                $layers,
            );
        }

        protected function tearDown(): void
        {
            $this->themes->cleanup();
            parent::tearDown();
        }

        public function test_authorize_needs_both_rights(): void
        {
            self::assertFalse($this->surface->authorize($this->ctx([], ['sections.css'])));
            self::assertFalse($this->surface->authorize($this->ctx([], ['sections.theme'])));
            self::assertTrue($this->surface->authorize($this->ctx([], self::BOTH)));

            foreach (['read', 'lint', 'save', 'reset'] as $action) {
                foreach ([['sections.css'], ['sections.theme']] as $rights) {
                    $ctx = $this->ctx(['template' => self::OWN, 'revision' => 0], $rights);
                    $descriptor = $this->surface->actions($ctx)->get($action);

                    self::assertNotNull($descriptor, $action);
                    self::assertFalse($descriptor->isAuthorized($ctx), $action . ' with ' . $rights[0]);
                }
            }

            self::assertNull($this->surface->renderFragment('sheet', $this->ctx([], ['sections.css'])));
        }

        public function test_read_unavailable_without_contract(): void
        {
            $this->themes->current = $this->themes->plain;

            self::assertSame(['available' => false], $this->surface->sheet());
            self::assertSame(['status' => 'ok', 'available' => false], $this->state($this->act('read', [])));
            self::assertSame('{"available":false}', $this->surface->renderFragment('sheet', $this->ctx(
                [],
                self::BOTH,
            )));
        }

        public function test_read_describes_the_contract(): void
        {
            $state = $this->state($this->act('read', []));

            self::assertSame(
                ['status' => 'ok', 'available' => true, 'theme' => $this->themes->base, 'revision' => 0],
                $state,
            );

            $sheet = json_decode((string) $this->surface->renderFragment('sheet', $this->ctx([], self::BOTH)), true);

            self::assertTrue($sheet['available']);
            self::assertSame($this->themes->base, $sheet['theme']);
            self::assertSame(['sidebar', 'header', 'main', 'footer'], array_column($sheet['parts'], 'name'));
            self::assertSame(
                ['name' => 'sidebar', 'about' => '', 'zones' => ['shell.sidebar'], 'keep' => true, 'required' => false],
                $sheet['parts'][0],
            );
            self::assertTrue($sheet['parts'][2]['required']);
            self::assertContains(
                ['key' => 'shell.header', 'regions' => ['start', 'center', 'end', 'controls']],
                $sheet['zones'],
            );
            self::assertSame('Acme', $sheet['model']['site_name']);
            self::assertSame(['sidebar-nav', 'sidebar-overlay'], $sheet['ids']);
            self::assertSame(['data-sidebar'], $sheet['hooks']);
            self::assertSame([['main'], ['sidebar', '#sidebar-nav']], $sheet['requires']);
            self::assertSame([], $sheet['layout']);
            self::assertSame(SkeletonThemes::TEMPLATE, $sheet['template']);
            self::assertNull($sheet['draft']);
            self::assertSame(0, $sheet['revision']);
        }

        public function test_save_then_reset_round_trip(): void
        {
            $saved = $this->state($this->act('save', [
                'template' => self::OWN,
                'css' => '& { gap: 1rem }',
                'label' => 'Neo',
                'revision' => 0,
            ]));

            self::assertSame(
                [
                    'status' => 'saved',
                    'available' => true,
                    'theme' => $this->themes->base,
                    'revision' => 1,
                    'before' => 0,
                ],
                $saved,
            );
            self::assertSame(
                ['template' => self::OWN, 'css' => '& { gap: 1rem }', 'label' => 'Neo'],
                $this->surface->sheet()['draft'],
            );

            // A half write keeps the other half.
            $this->act('save', ['css' => '& { gap: 2rem }', 'revision' => 1]);
            self::assertSame(self::OWN, $this->surface->sheet()['draft']['template']);

            $reset = $this->state($this->act('reset', ['revision' => 2]));
            self::assertSame('saved', $reset['status']);
            self::assertSame(3, $reset['revision']);
            self::assertNull($this->surface->sheet()['draft']);
        }

        public function test_save_refusal_carries_reason(): void
        {
            $result = $this->act('save', ['template' => '{{&header}}{{&footer}}', 'revision' => 0]);
            $state = $this->state($result);

            self::assertSame('invalid', $state['status']);
            self::assertSame('requires', $state['reason']);
            self::assertArrayHasKey('group', $state['params']);
            self::assertStringStartsWith('studio.skeleton.refused.requires ', $state['message']);
            self::assertSame(0, $state['revision']);
            self::assertNull($this->surface->sheet()['draft']);
            self::assertContains(
                ['event' => 'flute:toast', 'payload' => ['message' => 'studio.skeleton.invalid', 'type' => 'error']],
                $result->operations(),
            );
        }

        public function test_stale_revision(): void
        {
            $this->act('save', ['template' => self::OWN, 'revision' => 0]);

            $stale = $this->state($this->act('save', ['template' => SkeletonThemes::TEMPLATE, 'revision' => 0]));
            self::assertSame('stale', $stale['status']);
            self::assertSame(1, $stale['revision']);
            self::assertSame(self::OWN, $this->surface->sheet()['draft']['template']);

            // No revision sent is a stale write, never an unchecked one.
            self::assertSame('stale', $this->state($this->act('reset', []))['status']);
        }

        public function test_lint_errors_match_what_save_refuses(): void
        {
            $corpus = [
                ['{{&header}}{{&main}}{{&footer}}',                                   ''],
                ['{{&header}}{{&footer}}',                                            ''],
                ['{{&main}}{{&main}}',                                                ''],
                ['{{&sidebar}}{{&main}}{{&zone:shell.sidebar}}',                      ''],
                ['{{&main}}{{&zone:shell.header}}{{&zone:shell.header:end}}',         ''],
                ['<i id="sidebar-overlay"></i>{{&main}}<b id="sidebar-overlay"></b>', ''],
                ['{{&main}}{{&zone:shell.sidebar}}',                                  ''],
                ['<aside id="sidebar-nav">{{&zone:shell.sidebar}}</aside>{{&main}}',  ''],
                [str_repeat('<p>x</p>', 2000),                                     ''],
                ['{{&main}}<script>x()</script>',                                     '& { gap: 1rem }'],
                ['{{&main}}',                                                         '@import url(x.css);'],
                ['{{&main}}',                                                         '.a { color: red'],
                ['{{&main}}',                                                         'a { background: url(https://evil.example/x.png) }'],
                ['{{&main}}',                                                         '#main{display:none}'],
                ['{{&main}}',                                                         '@media (max-width:600px){ #main { opacity: 0 } }'],
                ['{{&main}}',                                                         '#main{opacity:.5}'],
                ['{{&main}}',                                                         'main{display:none}'],
                ['<div id="main"></div>{{&main}}',                                    ''],
                ['{{&main}}',                                                         'body{background:red}'],
                ['{{&main}}{{&nope}}',                                                ''],
            ];
            $revision = 0;

            foreach ($corpus as [$template, $css]) {
                $rows = $this->event($this->act('lint', [
                    'template' => $template,
                    'css' => $css,
                ]), StudioSkeletonSurface::EVENT_LINT)['diagnostics'];
                $errors = array_filter(
                    [...$rows['template'], ...$rows['css']],
                    static fn(array $d): bool => $d['severity'] === 'error',
                );
                $state = $this->state($this->act('save', [
                    'template' => $template,
                    'css' => $css,
                    'revision' => $revision,
                ]));
                $revision = $state['revision'];

                self::assertContains($state['status'], ['saved', 'invalid']);
                self::assertSame(
                    $state['status'] === 'invalid',
                    $errors !== [],
                    $template . ' / ' . $css . ' → ' . ( $state['reason'] ?? 'saved' ),
                );
            }
        }

        public function test_lint_splits_rows_by_field_and_skips_an_unsent_half(): void
        {
            $rows = $this->event($this->act('lint', [
                'css' => "& { gap: 1rem }\n#main{display:none}",
            ]), StudioSkeletonSurface::EVENT_LINT)['diagnostics'];

            self::assertArrayNotHasKey('template', $rows);
            self::assertSame(['hides_main', 2], [$rows['css'][0]['code'], $rows['css'][0]['line']]);

            $rows = $this->event($this->act('lint', [
                'template' => "<div>\n{{&header}}</div>",
                'css' => '',
            ]), StudioSkeletonSurface::EVENT_LINT)['diagnostics'];

            self::assertSame('requires', $rows['template'][0]['code']);
            self::assertSame([], $rows['css']);
        }

        private function act(string $action, array $input): ActionResult
        {
            $ctx = $this->ctx($input, self::BOTH);
            $descriptor = $this->surface->actions($ctx)->get($action);

            self::assertNotNull($descriptor, $action);
            self::assertTrue($descriptor->isAuthorized($ctx), $action . ' not authorized');

            return $descriptor->run($ctx, static fn(): never => throw new \LogicException());
        }

        private function state(ActionResult $result): array
        {
            return $this->event($result, StudioSkeletonSurface::EVENT_STATE);
        }

        private function event(ActionResult $result, string $name): array
        {
            foreach ($result->operations() as $operation) {
                if ($operation['event'] === $name) {
                    return (array) $operation['payload'];
                }
            }

            self::fail('no ' . $name . ' event');
        }

        /** @param list<string> $rights */
        private function ctx(array $input, array $rights): PageContext
        {
            return new PageContext($input, [], static fn(array $asked): bool => array_diff($asked, $rights) === []);
        }
    }
}
