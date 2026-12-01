<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Skeleton {
    use Flute\Tests\Unit\Studio\Skeleton\SkeletonRendererTest as T;

    // Namespace-local stand-ins: unqualified calls in SkeletonRenderer resolve here first.
    if (!function_exists(__NAMESPACE__ . '\\user')) {
        function user(): object
        {
            return new class {
                public function isLoggedIn(): bool
                {
                    return T::$rights !== null;
                }

                public function can(string $permission): bool
                {
                    return in_array($permission, T::$rights ?? [], true);
                }
            };
        }

        function request(): \Flute\Core\Support\FluteRequest
        {
            return T::$request;
        }

        function logs(string $name = 'flute'): object
        {
            return new class {
                public function warning(string $message): void
                {
                    T::$logged[] = $message;
                }
            };
        }

        /** @return array<string, string> */
        function section_zone_regions(string $key, array $boosted = []): array
        {
            T::$zoneCalls[] = [$key, $boosted];
            $out = [];

            foreach (['start', 'center', 'end', 'controls'] as $region) {
                $out[$region] =
                    '<div class="fs-region" data-fs-zone="'
                    . $key
                    . '" data-fs-region="'
                    . $region
                    . '"'
                    . ( in_array($region, $boosted, true) ? ' hx-boost="true"' : '' )
                    . '>'
                    . $region
                    . '</div>';
            }

            return $out;
        }

        /** @return array{name: string} */
        function site_brand(): array
        {
            return ['name' => 'Acme'];
        }

        function url(string $path): string
        {
            return 'https://acme.test' . $path;
        }

        function frame(string $key): mixed
        {
            return $key === 'header.sticky' ? true : 'top';
        }
    }
}

namespace Flute\Tests\Unit\Studio\Skeleton {
    use Flute\Core\Modules\Studio\Frame\FrameSchema;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonHealth;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonRenderer;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonSpec;
    use Flute\Core\Support\FluteRequest;
    use Flute\Core\Theme\ThemeManager;
    use Illuminate\Contracts\View\Factory;
    use Illuminate\Contracts\View\View;
    use PHPUnit\Framework\TestCase;

    final class SkeletonRendererTest extends TestCase
    {
        /** @var list<string>|null null = guest */
        public static ?array $rights = null;

        public static FluteRequest $request;

        /** @var list<string> */
        public static array $logged = [];

        /** @var list<array{0: string, 1: list<string>}> */
        public static array $zoneCalls = [];

        /** @var list<string> */
        private array $made = [];

        private bool $throws = false;

        protected function setUp(): void
        {
            self::$rights = null;
            self::$request = FluteRequest::create('/');
            self::$logged = [];
            self::$zoneCalls = [];
        }

        public function test_returns_null_without_contract(): void
        {
            self::assertNull(self::renderer(null, self::entry('{{&main}}'))->render($this->env(), []));
        }

        public function test_returns_null_without_entry(): void
        {
            self::assertNull(self::renderer(self::spec(), static fn(): ?array => null)->render($this->env(), []));
        }

        public function test_entry_of_another_theme_is_ignored(): void
        {
            $layer = ['other' => ['template' => '<div>{{&main}}</div>', 'css' => '', 'label' => '']];
            $entry = static fn(string $theme): ?array => $layer[$theme] ?? null;

            self::assertNull(self::renderer(self::spec(), $entry)->render($this->env(), []));
        }

        public function test_a_child_theme_renders_the_entry_of_the_theme_it_inherits_the_contract_from(): void
        {
            $base = self::spec();
            $child = new SkeletonSpec(
                'child',
                $base->parts,
                $base->ids,
                $base->hooks,
                $base->requires,
                $base->zones,
                $base->template,
                owner: 'standard',
            );
            $own = static fn(string $theme): ?array => [
                'template' => '<i class="of-' . $theme . '">{{&main}}</i>',
                'css' => '',
                'label' => '',
            ];

            self::assertStringContainsString(
                'class="of-standard"',
                (string) self::renderer($child, self::entry('<i class="of-standard">{{&main}}</i>'))
                    ->render($this->env(), []),
            );
            self::assertStringContainsString(
                'class="of-child"',
                (string) self::renderer($child, $own)->render($this->env(), []),
                'its own entry wins',
            );
        }

        public function test_partial_request_returns_null(): void
        {
            self::$request = FluteRequest::create('/', server: [
                'HTTP_HX_REQUEST' => 'true',
                'HTTP_HX_TARGET' => 'main',
            ]);

            self::assertNull(self::renderer(self::spec(), self::entry('{{&main}}'))->render($this->env(), []));
        }

        public function test_bypass_param_for_theme_editors_only(): void
        {
            self::$request = FluteRequest::create('/?studio_skeleton=off');
            self::$rights = ['sections.theme'];
            self::assertNull(self::renderer(self::spec(), self::entry('{{&main}}'))->render($this->env(), []));

            self::$rights = null;
            self::assertNotNull(self::renderer(self::spec(), self::entry('{{&main}}'))->render($this->env(), []));
        }

        public function test_auth_pages_bypass(): void
        {
            foreach ([
                '/login',
                '/register',
                '/forgot-password',
                '/reset/abc123',
                '/confirm/abc123',
                '/confirm-email/abc123',
                '/social/supplement',
                '/login/',
            ] as $path) {
                self::$request = FluteRequest::create($path);
                self::assertNull(
                    self::renderer(self::spec(), self::entry('{{&main}}'))->render($this->env(), []),
                    $path,
                );
            }
        }

        public function test_pages_that_only_start_like_an_auth_page_are_not_bypassed(): void
        {
            foreach ([
                '/registration-rules',
                '/confirmed',
                '/resetting',
                '/login-help',
                '/social/steam',
                '/forgot',
            ] as $path) {
                self::$request = FluteRequest::create($path);
                self::assertNotNull(
                    self::renderer(self::spec(), self::entry('{{&main}}'))->render($this->env(), []),
                    $path,
                );
            }
        }

        public function test_renders_only_placed_parts(): void
        {
            $html = self::renderer(self::spec(), self::entry('<div class="ly">{{&main}}{{&header}}</div>'))
                ->render($this->env(), ['__env' => 'x', 'title' => 'T']);

            self::assertSame(['main', 'header', 'sidebar'], $this->made);
            self::assertStringContainsString(
                '<div class="ly"><x-part main></x-part><x-part header></x-part></div>',
                (string) $html,
            );
            self::assertSame([], self::$zoneCalls);
        }

        public function test_keep_part_appended_after_skeleton(): void
        {
            $html = (string) self::renderer(self::spec(), self::entry('<div class="ly">{{&main}}</div>'))
                ->render($this->env(), []);

            self::assertStringEndsWith('</div><x-part sidebar></x-part>', $html);
        }

        public function test_keep_part_not_appended_when_its_zone_is_raw(): void
        {
            $template = '<aside id="sidebar-nav">{{&zone:shell.sidebar}}</aside>{{&main}}';
            $html = (string) self::renderer(self::spec(), self::entry($template))->render($this->env(), []);

            self::assertSame(['main'], $this->made);
            self::assertStringNotContainsString('<x-part sidebar>', $html);
            self::assertStringContainsString('data-fs-zone="shell.sidebar"', $html);
        }

        public function test_zone_part_keeps_boost(): void
        {
            $html = (string) self::renderer(self::spec(), self::entry('{{&zone:shell.header}}{{&main}}'))
                ->render($this->env(), []);

            self::assertSame([['shell.header', ['start', 'center', 'end', 'controls']]], self::$zoneCalls);
            self::assertStringContainsString(
                'data-fs-zone="shell.header" data-fs-region="start" hx-boost="true"',
                $html,
            );

            self::$zoneCalls = [];
            $html = (string) self::renderer(self::spec(), self::entry('{{&zone:shell.header:center}}{{&main}}'))
                ->render($this->env(), []);
            self::assertStringContainsString('data-fs-region="center"', $html);
            self::assertStringNotContainsString('data-fs-region="start"', $html);
        }

        public function test_css_scoped_and_media_kept(): void
        {
            $css = '& {background:var(--background)} .ly{display:grid} @media (max-width:768px){.ly{display:block}}';
            $html = (string) self::renderer(self::spec(), self::entry('{{&main}}', $css))->render($this->env(), []);

            self::assertSame(1, preg_match('#^<style data-fs-skeleton-css>(.*?)</style>#s', $html, $m));
            self::assertStringContainsString(':root body[data-fs-skeleton]', $m[1]);
            self::assertStringContainsString(':root body[data-fs-skeleton] .ly', $m[1]);
            self::assertSame(1, preg_match('/@media[^{]*\{\s*:root body\[data-fs-skeleton\] \.ly/', $m[1]));
        }

        public function test_model_fills_template_values(): void
        {
            self::$rights = ['admin'];
            $template =
                '<a href="{{home_url}}">{{site_name}}</a>{{#is_admin}}<b>A</b>{{/is_admin}}'
                . '{{#is_guest}}<i>G</i>{{/is_guest}}<p>{{frame_header_layout}}|{{frame_header_sticky}}</p>{{&main}}';
            $html = (string) self::renderer(self::spec(), self::entry($template))->render($this->env(), []);

            self::assertStringContainsString('<a href="https://acme.test/">Acme</a><b>A</b><p>top|on</p>', $html);
            self::assertStringNotContainsString('<i>G</i>', $html);
        }

        public function test_model_prints_the_frame_values_it_is_given(): void
        {
            $model = self::renderer(self::spec(), self::entry('{{&main}}'))
                ->model([
                    'header.layout' => 'side',
                    'header.sticky' => false,
                ]);

            self::assertSame('side', $model['frame_header_layout']);
            self::assertSame('', $model['frame_header_sticky']);
        }

        public function test_stored_template_missing_main_falls_back(): void
        {
            $health = $this->createMock(SkeletonHealth::class);
            $health->expects(self::once())->method('fallback')->with('contract');

            self::assertNull(
                self::renderer(self::spec(), self::entry('<div>{{&header}}</div>'), $health)->render($this->env(), []),
            );
            self::assertSame([], $this->made);
        }

        public function test_any_failure_returns_null(): void
        {
            $this->throws = true;
            $health = $this->createMock(SkeletonHealth::class);
            $health->expects(self::once())->method('fallback')->with('throw');
            $health->expects(self::never())->method('ok');

            self::assertNull(self::renderer(self::spec(), self::entry('{{&main}}'), $health)->render($this->env(), []));
            self::assertCount(1, self::$logged);
        }

        public function test_slot_wrappers_only_on_canvas(): void
        {
            $plain = (string) self::renderer(self::spec(), self::entry('{{&main}}'))->render($this->env(), []);
            self::assertStringNotContainsString('data-fs-slot', $plain);

            self::$rights = ['sections.edit'];
            self::$request = FluteRequest::create('/?studio=canvas');
            $canvas = (string) self::renderer(self::spec(), self::entry('{{&main}}'))->render($this->env(), []);

            self::assertStringContainsString(
                '<div data-fs-slot="main" style="display:contents"><x-part main></x-part></div>',
                $canvas,
            );
            self::assertStringContainsString('<div data-fs-slot="sidebar" style="display:contents">', $canvas);

            self::$request = FluteRequest::create('/?studio=1');
            self::assertStringNotContainsString(
                'data-fs-slot',
                (string) self::renderer(self::spec(), self::entry('{{&main}}'))->render($this->env(), []),
            );
        }

        private function env(): Factory
        {
            $env = $this->createMock(Factory::class);
            $env->method('make')->willReturnCallback(function (string $view, array $data): View {
                self::assertArrayNotHasKey('__env', $data);
                $name = substr($view, strrpos($view, '.') + 1);
                $this->made[] = $name;

                if ($this->throws) {
                    throw new \RuntimeException('part failed');
                }

                $stub = $this->createStub(View::class);
                $stub->method('render')->willReturn('<x-part ' . $name . '></x-part>');

                return $stub;
            });

            return $env;
        }

        /** @return \Closure(string): ?array{template: string, css: string, label: string} */
        private static function entry(string $template, string $css = ''): \Closure
        {
            return static fn(string $theme): ?array => (
                $theme === 'standard' ? ['template' => $template, 'css' => $css, 'label' => ''] : null
            );
        }

        private static function renderer(
            ?SkeletonSpec $spec,
            \Closure $entry,
            ?SkeletonHealth $health = null,
        ): SkeletonRenderer {
            $themes = self::createStub(ThemeManager::class);
            $themes->method('getCurrentTheme')->willReturn('standard');
            $themes
                ->method('getThemeData')
                ->willReturn([
                    'frame' => [
                        'header.layout' => ['type' => 'choice', 'options' => ['top', 'side'], 'default' => 'top'],
                        'header.sticky' => ['type' => 'toggle', 'default' => true],
                    ],
                ]);
            $frame = new FrameSchema($themes);
            ( new \ReflectionProperty(FrameSchema::class, 'skeletons') )->setValue($frame, ['standard' => $spec]);

            return new SkeletonRenderer($frame, $entry, $health);
        }

        private static function spec(): SkeletonSpec
        {
            return new SkeletonSpec(
                'standard',
                [
                    'sidebar' => [
                        'view' => 'flute::components.sidebar',
                        'zones' => ['shell.sidebar'],
                        'keep' => true,
                        'about' => '',
                    ],
                    'header' => [
                        'view' => 'flute::layouts.header',
                        'zones' => ['shell.header'],
                        'keep' => false,
                        'about' => '',
                    ],
                    'main' => ['view' => 'flute::layouts.main', 'zones' => [], 'keep' => false, 'about' => ''],
                ],
                ['sidebar-nav'],
                [],
                [['main'], ['sidebar', '#sidebar-nav']],
                ['shell.header', 'shell.sidebar'],
                '{{&main}}',
            );
        }
    }
}
