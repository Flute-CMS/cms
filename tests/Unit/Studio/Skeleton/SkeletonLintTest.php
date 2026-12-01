<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Overrides {
    // Namespace-local stand-in: the unit bootstrap does not load app/Helpers.
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replacements = []): string
        {
            return $key;
        }
    }
}

namespace Flute\Tests\Unit\Studio\Skeleton {
    use Flute\Core\Modules\Studio\Site\LayerJournal;
    use Flute\Core\Modules\Studio\Site\SiteLayers;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonLint;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonRefused;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
    use Flute\Core\Theme\ThemeManager;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Studio\Site\SiteDatabase;

    final class SkeletonLintTest extends FluteTestCase
    {
        private SkeletonThemes $themes;
        private SkeletonLint $lint;

        protected function setUp(): void
        {
            parent::setUp();
            $this->themes = new SkeletonThemes(self::createStub(ThemeManager::class));
            $this->lint = new SkeletonLint($this->themes->frame);
        }

        protected function tearDown(): void
        {
            $this->themes->cleanup();
            parent::tearDown();
        }

        public function test_lint_errors_match_save_refusals(): void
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

            foreach ($corpus as [$template, $css]) {
                $errors = array_filter(
                    $this->lint->run($template, $css),
                    static fn(array $d): bool => $d['severity'] === 'error',
                );
                $store = new SkeletonStore(
                    new SiteLayers(SiteDatabase::make(), new LayerJournal(false)),
                    $this->themes->frame,
                );

                try {
                    $store->save($template, $css);
                    $refused = null;
                } catch (SkeletonRefused $e) {
                    $refused = $e->reason;
                }

                self::assertSame(
                    $refused !== null,
                    $errors !== [],
                    $template . ' / ' . $css . ' → ' . ( $refused ?? 'saved' ),
                );
            }
        }

        public function test_error_points_at_the_offending_part(): void
        {
            $diagnostics = $this->lint->run("{{&main}}\n  {{&main}}", null);

            self::assertSame('twice', $diagnostics[0]['code']);
            self::assertSame([2, 3, 9], [$diagnostics[0]['line'], $diagnostics[0]['col'], $diagnostics[0]['len']]);

            $diagnostics = $this->lint->run(null, "a{}\n#main { display: none }");
            self::assertSame('hides_main', $diagnostics[0]['code']);
            self::assertSame([2, 1], [$diagnostics[0]['line'], $diagnostics[0]['col']]);
        }

        public function test_bare_root_selector_warns(): void
        {
            foreach (['body{background:red}', 'html{--x:1}', '.a, :root .b {color:red}'] as $css) {
                self::assertSame(['bare_root'], self::codes($this->lint->run(null, $css)), $css);
            }

            self::assertSame([], $this->lint->run(null, '& { background: red } .body { color: red }'));
        }

        public function test_missing_media_rule_warns_when_parts_side_by_side(): void
        {
            $template = '<div class="ly">{{&sidebar}}{{&main}}</div>';

            self::assertSame(
                ['no_media'],
                self::codes($this->lint->run($template, '.ly { display: grid; grid-template-columns: 16rem 1fr }')),
            );
            self::assertSame(
                [],
                $this->lint->run($template, '.ly{display:grid} @media (max-width: 768px) { .ly { display: block } }'),
            );
            self::assertSame([], $this->lint->run('{{&main}}', '.ly { display: grid }'));
            self::assertSame([], $this->lint->run($template, '.ly { display: flex; flex-direction: column }'));
        }

        public function test_unknown_part_warns(): void
        {
            $diagnostics = $this->lint->run('{{&main}}{{&nope}}', null);

            self::assertSame(['unknown_part'], self::codes($diagnostics));
            self::assertSame('warning', $diagnostics[0]['severity']);
            self::assertSame([1, 10, 9], [$diagnostics[0]['line'], $diagnostics[0]['col'], $diagnostics[0]['len']]);
        }

        public function test_without_contract_is_one_error(): void
        {
            $this->themes->current = $this->themes->plain;

            self::assertSame(['no_contract'], self::codes($this->lint->run('{{&main}}', '')));
        }

        /** @return list<string> */
        private static function codes(array $diagnostics): array
        {
            return array_column($diagnostics, 'code');
        }
    }
}
