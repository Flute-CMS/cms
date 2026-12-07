<?php

declare(strict_types = 1);

namespace Flute\Core\Theme\Authoring {
    use Flute\Tests\Support\ProjectFiles;
    use Flute\Tests\Unit\Core\Theme\ThemeAuthoringWorld as W;

    // Namespace-local stand-ins: a temp site root and a real Blade compiler, no container.
    if (!function_exists(__NAMESPACE__ . '\\path')) {
        function path(string $path = ''): string
        {
            return rtrim(W::$root . '/' . ltrim($path, '/'), '/');
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\template')) {
        function template(): object
        {
            return new class {
                public function getTemplateAssets(): object
                {
                    return new class {
                        public function sharedScssPartials(): array
                        {
                            return [];
                        }
                    };
                }

                public function getBlade(): object
                {
                    return new class {
                        public function compiler(): \Illuminate\View\Compilers\BladeCompiler
                        {
                            return new \Illuminate\View\Compilers\BladeCompiler(
                                new \Illuminate\Filesystem\Filesystem(),
                                sys_get_temp_dir(),
                            );
                        }
                    };
                }

                /** @return list<string> */
                public function getBladeFiles(string $dir): array
                {
                    return ProjectFiles::under($dir, '.blade.php');
                }
            };
        }
    }
}

namespace Flute\Core\Theme\Authoring {
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key): mixed
        {
            return $key === 'app.url' ? 'http://site.test' : null;
        }
    }
}

namespace Flute\Core\Theme {
    // Signing key stub; guarded so whichever test loads first wins.
    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key): mixed
        {
            return match ($key) {
                'app.key' => 'unit-test-key',
                'app.demo' => \Flute\Tests\Unit\Core\Theme\ThemePreviewWorld::$demo,
                default => null,
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Theme {
    use Flute\Core\Modules\Studio\Fonts\FontRegistry;
    use Flute\Core\Theme\Authoring\ThemeCheck;
    use Flute\Core\Theme\Authoring\ThemeFontDownload;
    use Flute\Core\Theme\Authoring\ThemeLint;
    use Flute\Core\Theme\Authoring\ThemeScaffold;
    use Flute\Core\Theme\ThemePreview;
    use Flute\Tests\Support\FluteTestCase;
    use GuzzleHttp\Client;
    use GuzzleHttp\Handler\MockHandler;
    use GuzzleHttp\HandlerStack;
    use GuzzleHttp\Middleware;
    use GuzzleHttp\Psr7\Response;

    /** A generated theme: a thin child of standard, checked before anyone sees it. */
    final class ThemeAuthoringTest extends FluteTestCase
    {
        protected function setUp(): void
        {
            ThemeAuthoringWorld::$root = sys_get_temp_dir() . '/flute-theme-' . bin2hex(random_bytes(4));
            mkdir(ThemeAuthoringWorld::$root . '/app/Themes/standard/assets/sass', 0o775, true);
            file_put_contents(
                ThemeAuthoringWorld::$root . '/app/Themes/standard/assets/sass/app.scss',
                ".std { color: red; }\n",
            );
            file_put_contents(ThemeAuthoringWorld::$root . '/app/Themes/standard/theme.json', '{"name":"Standard"}');
        }

        protected function tearDown(): void
        {
            exec('rm -rf ' . escapeshellarg(ThemeAuthoringWorld::$root));
        }

        public function test_the_scaffold_is_a_child_of_standard_that_imports_its_bundle(): void
        {
            $files = ThemeScaffold::files('neon-arena', 'Neon Arena', 'Dark, cyan accent');
            $manifest = json_decode($files['app/Themes/neon-arena/theme.json'], true);

            $this->assertSame(
                ['name' => 'Neon Arena', 'extends' => 'standard'],
                array_intersect_key($manifest, ['name' => 1, 'extends' => 1]),
            );
            $this->assertStringStartsWith(
                "@import 'Themes/standard/assets/sass/app';",
                $files['app/Themes/neon-arena/assets/sass/app.scss'],
            );
            $this->assertArrayHasKey('app/Themes/neon-arena/assets/sass/theme/_tokens.scss', $files);
        }

        public function test_the_scaffold_writes_a_first_look_in_one_go(): void
        {
            $files = ThemeScaffold::files(
                'neon-arena',
                'Neon Arena',
                '',
                [
                    'tokens' => ['dark' => ['--accent' => '#ff2bd6', 'background' => '#07060f;}body{x:y']],
                    'fonts' => ['Russo One'],
                    'styles' => '.button--primary { box-shadow: 0 0 18px var(--accent); }',
                ],
                $this->download([
                    new Response(
                        200,
                        [],
                        "/* latin */\n@font-face {\n  font-family: 'Russo One';\n  font-style: normal;\n"
                        . "  font-weight: 400;\n  src: url(https://fonts.gstatic.com/s/r/1.woff2) format('woff2');\n"
                        . "  unicode-range: U+0000-00FF;\n}\n",
                    ),
                    new Response(200, [], 'wOF2-latin'),
                ]),
            );
            $tokens = $files['app/Themes/neon-arena/assets/sass/theme/_tokens.scss'];

            $this->assertStringContainsString(
                "html:root[data-theme='dark'] {\n    --accent: #ff2bd6 !important;",
                $tokens,
            );
            $this->assertStringContainsString('--background: #07060fbodyx:y !important;', $tokens);
            $this->assertSame(
                [[
                    'family' => 'Russo One',
                    'weight' => '400',
                    'style' => 'normal',
                    'unicode-range' => 'U+0000-00FF',
                    'files' => ['russo-one-400-latin.woff2'],
                ]],
                json_decode($files['app/Themes/neon-arena/theme.json'], true)['fonts'],
            );
            $this->assertSame('wOF2-latin', $files['app/Themes/neon-arena/assets/fonts/russo-one-400-latin.woff2']);
            $this->assertArrayNotHasKey('app/Themes/neon-arena/views/partials/theme-head.blade.php', $files);
            $this->assertStringContainsString(
                '.button--primary',
                $files['app/Themes/neon-arena/assets/sass/theme/_overrides.scss'],
            );

            $this->expectException(\InvalidArgumentException::class);
            ThemeScaffold::files('neon-arena', 'Neon', '', ['fonts' => ['x"><script>']]);
        }

        public function test_the_scaffold_refuses_taken_reserved_and_bad_keys(): void
        {
            foreach (['standard', 'Neon', '../x', 'a', 'x y'] as $key) {
                try {
                    ThemeScaffold::files($key, 'X');
                    $this->fail("'{$key}' was accepted");
                } catch (\InvalidArgumentException) {
                    $this->addToAssertionCount(1);
                }
            }
        }

        public function test_the_lint_rejects_code_a_theme_view_must_not_run(): void
        {
            $rejected = [
                '@php echo 1; @endphp' => 'raw PHP',
                '@php if ($x) { $y = 1; } @endphp' => 'raw PHP',
                '@php $x = 1; @endphp @php' => 'raw PHP',
                '@php $x = file_get_contents("/etc/passwd"); @endphp' => 'file_get_contents',
                '<?php echo 1; ?>' => 'raw PHP',
                '{{ file_get_contents("/etc/passwd") }}' => 'file_get_contents',
                '@if (exec("id")) x @endif' => 'exec',
                '{!! request()->input("q") !!}' => 'request data',
                '{!! $_GET["q"] !!}' => 'request data',
                '<script src="https://evil.example/x.js"></script>' => 'another site',
                '<link rel="stylesheet" href="https://cdn.example/x.css">' => 'theme.json "fonts"',
                '<link rel="stylesheet" href="https://fonts.googleapis.com/css2?family=Orbitron&display=swap">' => 'theme.json "fonts"',
                '<link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>' => 'another site',
                '<style>@import url("https://fonts.googleapis.com/css2?family=Inter");</style>' => 'theme.json "fonts"',
                '<b style="background: url(\'//t.example/p.gif\')">x</b>' => 'another site',
                '<style>@import"//t.example/a.css";' => 'another site',
                '<style>@import/**/url(https://t.example/a.css);</style>' => 'another site',
                '<b style="background:url(&#x2f;&#x2f;t.example/p.gif)">x</b>' => 'another site',
                '<style>b{background:u\72l(//t.example/p.gif)}</style>' => 'another site',
                '<style>b{background:url(/\\\\t.example/p.gif)}</style>' => 'another site',
                '<style>b{background:image-set("https://t.example/p.png" 1x)}</style>' => 'another site',
                '<style>b{background:{{ \'url(//t.example/p.gif)\' }}}</style>' => 'another site',
                '<style>b{background:image-set("/a.png" 1x, "https://t.example/b.png" 2x)}</style>' => 'another site',
                '<style>a{background:url("/*")}@import/**/"//t.example/a.css";b{background:url("*/")}</style>' => 'another site',
                '<style>b{background:url(\\2f\\2f t.example/p.gif)}</style>' => 'another site',
                '<style>b{background:\\75\\72\\6c(\\/\\/t.example/p.gif)}</style>' => 'another site',
                "<style>b{background:url(ht\ntps://t.example/p.gif)}</style>" => 'another site',
                '{{ ("sys" . "tem")("id") }}' => 'dynamic calls',
            ];

            foreach ($rejected as $source => $why) {
                $issues = ThemeLint::issuesOf('views/partials/x.blade.php', $source);
                $this->assertNotSame([], $issues, $source);
                $this->assertStringContainsString($why, implode(' ', $issues), $source);
            }
        }

        public function test_the_lint_accepts_a_plain_view_fonts_and_styles(): void
        {
            $view =
                '<link rel="stylesheet" href="@asset(\'assets/fonts/onest/onest.css\')">'
                . "\n@include('Themes.standard.views.layouts.header')\n{{ __('def.home') }} {!! \$sections['head'] !!}"
                . "\n@if (\$user) <x-icon path=\"sl.linear.star\" /> @endif"
                . "\n<a href=\"{{ url('https://flute-cms.com/market') }}\">x</a>"
                . "\n<style>b{background:url(/assets/img/a.png)}</style>";

            $this->assertSame([], ThemeLint::issuesOf('views/layouts/header.blade.php', $view));
            $this->assertSame(
                [],
                ThemeLint::issuesOf('assets/sass/_x.scss', '.a { background: url("/assets/img/x.png"); }'),
            );
            $this->assertNotSame(
                [],
                ThemeLint::issuesOf('assets/sass/_x.scss', '.a { background: url(https://t.example/p.gif); }'),
            );
            $this->assertStringContainsString('theme.json "fonts"', implode(' ', ThemeLint::issuesOf(
                'assets/sass/_x.scss',
                "@import url('https://fonts.googleapis.com/css2?family=Inter');",
            )));
            $this->assertNotSame([], ThemeLint::issuesOf('assets/scripts/x.js', 'fetch("/api/x")'));
            $this->assertNotSame([], ThemeLint::issuesOf('Helper.php', '<?php class Helper {}'));
        }

        public function test_the_check_reports_an_scss_error_with_file_and_line(): void
        {
            $this->theme('neon-arena', ['assets/sass/app.scss' => ".a { color: \$nope; }\n"]);

            $report = ( new ThemeCheck() )->run('neon-arena', render: false);

            $this->assertFalse($report['ok']);
            $this->assertStringContainsString('SCSS: Undefined variable `$nope`', implode("\n", $report['lines']));
            $this->assertStringContainsString('app.scss on line 2', implode("\n", $report['lines']));
        }

        public function test_the_check_reports_a_blade_error_with_the_view(): void
        {
            $this->theme('neon-arena', [
                'assets/sass/app.scss' => ".a { color: red; }\n",
                'views/layouts/header.blade.php' => "@if (true)\n<b>open</b>\n",
            ]);

            $report = ( new ThemeCheck() )->run('neon-arena', render: false);

            $this->assertFalse($report['ok']);
            $this->assertStringContainsString('views/layouts/header.blade.php', implode("\n", $report['lines']));
        }

        public function test_the_check_stops_at_the_lint_and_passes_a_clean_theme(): void
        {
            $this->theme('neon-arena', ['views/partials/theme-head.blade.php' => '@php echo 1; @endphp']);
            $this->assertFalse(( new ThemeCheck() )->run('neon-arena', render: false)['ok']);

            $this->theme('neon-arena', [
                'views/partials/theme-head.blade.php' => '<meta name="x" content="{{ __("a") }}">',
                'assets/sass/app.scss' => "html:root { --accent: #0ff; }\n",
            ]);
            $report = ( new ThemeCheck() )->run('neon-arena', render: false);

            $this->assertTrue($report['ok'], implode("\n", $report['lines']));
        }

        /**
         * @param array<string, string> $files
         * @param list<mixed> $paths
         */
        private function theme(string $key, array $files, array $paths = []): void
        {
            $root = ThemeAuthoringWorld::$root . '/app/Themes/' . $key;
            @mkdir($root, 0o775, true);
            file_put_contents($root . '/theme.json', json_encode([
                'name' => 'Neon',
                'extends' => 'standard',
                ThemeCheck::PATHS_KEY => $paths,
            ]));

            foreach ($files as $path => $content) {
                if ($path === 'assets/sass/app.scss' && !str_contains($content, '@import')) {
                    $content = "@import 'Themes/standard/assets/sass/app';\n" . $content;
                }

                @mkdir(dirname($root . '/' . $path), 0o775, true);
                file_put_contents($root . '/' . $path, $content);
            }
        }

        public function test_the_check_renders_the_themes_own_paths_and_drops_bad_ones(): void
        {
            $this->theme(
                'neon-arena',
                [],
                [
                    '/shop',
                    '/profile/settings',
                    '//evil.test/x',
                    'https://evil.test',
                    '/a/../b',
                    '/shop?x=1',
                    7,
                    '/',
                ],
            );
            $this->assertSame(['/shop', '/profile/settings'], ThemeCheck::paths('neon-arena'));

            $sent = [];
            $report = $this->rendered('neon-arena', $sent, [
                self::page(200),
                self::page(200),
                self::page(404),
                self::page(200),
                new Response(302, ['Location' => '/login']),
            ]);

            $this->assertTrue($report['ok'], implode("\n", $report['lines']));
            $this->assertSame(['/', '/privacy', '/flute-theme-check-404', '/shop', '/profile/settings'], $sent);
            $this->assertContains('GET /profile/settings: 302.', $report['lines']);
        }

        public function test_the_check_caps_the_paths(): void
        {
            $this->theme('neon-arena', [], array_map(static fn(int $i): string => "/p{$i}", range(1, 20)));

            $this->assertCount(ThemeCheck::PATHS_MAX, ThemeCheck::paths('neon-arena'));
        }

        public function test_a_path_that_fails_or_reports_a_theme_error_fails_the_check(): void
        {
            $this->theme('neon-arena', [], ['/shop', '/bans', '/stats']);
            $sent = [];
            $report = $this->rendered('neon-arena', $sent, [
                self::page(200),
                self::page(200),
                self::page(404),
                new Response(500),
                new Response(403, [ThemePreview::ERROR_HEADER => 'Undefined variable $x (View: /shop.blade.php)']),
                new Response(200),
            ]);
            $lines = implode("\n", $report['lines']);

            $this->assertFalse($report['ok']);
            $this->assertStringContainsString('ERROR GET /shop rendered 500', $lines);
            $this->assertStringContainsString('ERROR GET /bans rendered 403: Undefined variable $x', $lines);
            $this->assertStringContainsString("ERROR GET /stats was not rendered with 'neon-arena'", $lines);
        }

        private static function page(int $status): Response
        {
            return new Response($status, [ThemePreview::THEME_HEADER => 'neon-arena']);
        }

        public function test_fonts_of_an_existing_theme_keep_what_is_already_downloaded(): void
        {
            $this->theme('neon-arena', [
                'theme.json' => (string) json_encode([
                    'name' => 'Neon',
                    'extends' => 'standard',
                    'fonts' => [['family' => 'Inter', 'weight' => '400 800', 'files' => ['inter-400-latin.woff2']]],
                ]),
                'assets/fonts/inter-400-latin.woff2' => 'wOF2',
            ]);

            $files = ThemeScaffold::fonts('app/Themes/neon-arena/', ['Inter'], $this->download([]));

            $this->assertSame(['app/Themes/neon-arena/theme.json'], array_keys($files));
            $this->assertSame(
                [['family' => 'Inter', 'weight' => '400 800', 'files' => ['inter-400-latin.woff2']]],
                json_decode($files['app/Themes/neon-arena/theme.json'], true)['fonts'],
            );
            $this->assertSame('Neon', json_decode($files['app/Themes/neon-arena/theme.json'], true)['name']);
        }

        /** @param list<Response> $responses */
        private function download(array $responses): ThemeFontDownload
        {
            return new ThemeFontDownload(
                new Client(['handler' => HandlerStack::create(new MockHandler($responses))]),
                new FontRegistry(ThemeAuthoringWorld::$root . '/fonts', ThemeAuthoringWorld::$root . '/user', null, []),
            );
        }

        /**
         * @param list<string> $sent
         * @param list<Response> $responses
         * @return array{ok: bool, lines: list<string>}
         */
        private function rendered(string $key, array &$sent, array $responses): array
        {
            $history = [];
            $stack = HandlerStack::create(new MockHandler($responses));
            $stack->push(Middleware::history($history));
            $report = ( new ThemeCheck(new Client(['handler' => $stack])) )->run($key);

            foreach ($history as $call) {
                $this->assertSame(
                    $key,
                    ThemePreview::fromCheck($call['request']->getHeaderLine(ThemePreview::CHECK_HEADER)),
                );
                $sent[] = $call['request']->getUri()->getPath();
            }

            return $report;
        }

        public function test_the_check_refuses_an_entry_that_dropped_the_parent_bundle(): void
        {
            $this->theme('neon-arena', ['assets/sass/app.scss' => "@import 'theme/tokens';\n"]);
            file_put_contents(ThemeAuthoringWorld::$root . '/app/Themes/neon-arena/assets/sass/_tokens.scss', '');

            $report = ( new ThemeCheck() )->run('neon-arena', render: false);

            $this->assertFalse($report['ok']);
            $this->assertStringContainsString("must keep @import 'Themes/standard/assets/sass/app'", implode(
                "\n",
                $report['lines'],
            ));
        }
    }
}
