<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Debug\Exception;

use Flute\Core\Debug\Exception\FluteExceptionContext;
use Flute\Core\Debug\Exception\FluteExceptionIcons;
use Flute\Core\Debug\Exception\FluteExceptionLang;
use Flute\Core\Debug\Exception\FluteExceptionPage;
use Flute\Core\Debug\Exception\FluteExceptionTabs;
use Flute\Core\Debug\Exception\FluteExceptionView;
use PHPUnit\Framework\TestCase;
use RuntimeException;

final class FluteExceptionPageTest extends TestCase
{
    public function test_hero_shows_the_views_wrappers_and_query_of_the_thrown_error(): void
    {
        $html = $this->render([
            'chain' => [
                $this->link('Boom')
                    + [
                        'views' => ['/site/views/partials/tab-bar.blade.php'],
                        'wrapped_by' => ['ViewException', 'ViewException'],
                        'query' => 'SELECT 1',
                    ],
                $this->link('Disk full') + ['views' => ['/site/views/other.blade.php'], 'query' => 'SELECT 2'],
            ],
        ]);
        $hero = $this->hero($html);

        self::assertStringContainsString('<pre class="fx-sql">SELECT 1</pre>', $hero);
        self::assertStringContainsString(
            '<a class="fx-path" href="vscode://file//site/views/partials/tab-bar.blade.php:1"'
            . ' title="…/views/partials/tab-bar.blade.php">…/views/partials/tab-bar.blade.php</a>',
            $hero,
        );
        self::assertStringContainsString('<span class="fx-wrapped">wrapped in ViewException</span>', $hero);
        self::assertStringNotContainsString('other.blade.php', $hero);
        self::assertStringNotContainsString('SELECT 2', $hero);
    }

    public function test_without_a_trace_the_hero_points_at_the_throw_location(): void
    {
        $hero = $this->hero($this->render([
            'chain' => [],
            'trace' => [],
            'file' => 'app/Thrown.php',
            'line' => 42,
            'file_abs' => '/abs/app/Thrown.php',
        ]));

        self::assertStringContainsString(
            '<a class="fx-path" href="vscode://file//abs/app/Thrown.php:42" title="app/Thrown.php:42">',
            $hero,
        );
    }

    public function test_a_throw_location_without_a_line_shows_no_line(): void
    {
        $ctx = ['chain' => [], 'trace' => [], 'file' => 'app/Thrown.php', 'file_abs' => ''];

        self::assertStringContainsString(
            '<span class="fx-path" title="app/Thrown.php">',
            $this->hero($this->render($ctx, unset: ['line'])),
        );
    }

    public function test_the_active_frame_links_its_own_file_before_the_throw_location(): void
    {
        $frame = $this->frame(0, 'Example->handle()', 'app/Example.php', 7) + ['code' => [['no' => 7]]];

        $hero = $this->hero($this->render(['chain' => [], 'trace' => [$frame], 'file_abs' => '/abs/app/Thrown.php']));

        self::assertStringContainsString(
            '<a class="fx-path" href="vscode://file//abs/app/Example.php:7" title="app/Example.php:7">',
            $hero,
        );
    }

    public function test_an_active_compiled_view_links_its_blade_source_without_a_line(): void
    {
        $frame = $this->frame(0, 'require()', 'storage/app/compiled/abc.php', 9)
        + [
            'view' => 'views/tab-bar.blade.php',
            'view_abs' => '/abs/views/tab-bar.blade.php',
            'code' => [['no' => 9]],
        ];

        $hero = $this->hero($this->render(['chain' => [], 'trace' => [$frame], 'file_abs' => '/abs/app/Thrown.php']));

        self::assertStringContainsString(
            '<a class="fx-path" href="vscode://file//abs/views/tab-bar.blade.php:1" title="views/tab-bar.blade.php">',
            $hero,
        );
    }

    public function test_frames_get_an_icon_for_their_kind_and_reach_the_script(): void
    {
        $trace = [
            $this->frame(0, 'throw new RuntimeException', 'app/Core/Thrower.php', 5),
            $this->frame(1, 'require()', 'storage/app/compiled/abc.php', 9)
                + [
                    'view' => 'views/tab-bar.blade.php',
                    'view_abs' => '/abs/views/tab-bar.blade.php',
                ],
            ['vendor' => true] + $this->frame(2, 'Symfony\Foo->bar()', 'vendor/symfony/foo/Foo.php', 20),
            $this->frame(3, 'Flute\Core\App->run()', 'app/Core/App.php', 30),
            $this->frame(4, 'helper()', 'app/Helpers/helpers.php', 40),
            $this->frame(5, '{closure}()', 'app/Example.php', 50),
            $this->frame(6, 'Example->handle()', 'app/Example.php', 11),
            ['index' => 7, 'call' => 'array_map()', 'file' => null, 'abs' => null, 'line' => null],
        ];

        $html = $this->render(['chain' => [], 'trace' => $trace]);

        self::assertSame(
            [
                'throw new RuntimeException' => 'alert',
                'require()' => 'layout',
                'Foo-&gt;bar()' => 'package',
                'App-&gt;run()' => 'flute',
                'helper()' => 'flute',
                '{closure}()' => 'lambda',
                'Example-&gt;handle()' => 'function',
                'array_map()' => 'function',
            ],
            $this->frameIcons($html),
        );

        $frames = $this->boot($html)['chain'][0]['frames'];
        self::assertSame(range(0, 7), array_column($frames, 'index'));
        self::assertSame(['views/tab-bar.blade.php', 0, '/abs/views/tab-bar.blade.php'], [
            $frames[1]['file'],
            $frames[1]['line'],
            $frames[1]['abs'],
        ]);
        self::assertSame(['app/Example.php', 11, '/abs/app/Example.php'], [
            $frames[6]['file'],
            $frames[6]['line'],
            $frames[6]['abs'],
        ]);
        self::assertSame(['', 0, ''], [$frames[7]['file'], $frames[7]['line'], $frames[7]['abs']]);
    }

    public function test_a_message_with_binary_bytes_still_renders_the_page(): void
    {
        $html = $this->render(['chain' => [$this->link("Bad \xB1 byte")], 'message' => "Bad \xB1 byte"]);

        self::assertSame("Bad \u{FFFD} byte", $this->boot($html)['chain'][0]['message']);
    }

    public function test_the_raw_body_is_not_shown_next_to_the_redacted_form_fields(): void
    {
        $request = [
            'post' => ['login' => 'admin', 'password' => '[REDACTED]'],
            'json' => null,
            'raw_body' => 'login=admin&password=hunter2',
        ];
        $tabs = new FluteExceptionTabs(new FluteExceptionView(new FluteExceptionLang('en')), ['request' => $request]);
        $body = $tabs->all()['body']['html'];

        self::assertStringContainsString('[REDACTED]', $body);
        self::assertStringNotContainsString('hunter2', $body);
    }

    /**
     * @param array<string, mixed> $overrides
     * @param list<string> $unset
     */
    private function render(array $overrides, array $unset = []): string
    {
        $ctx = $overrides + FluteExceptionContext::fromThrowable(new RuntimeException('Boom'));
        foreach ($unset as $key) {
            unset($ctx[$key]);
        }

        return ( new FluteExceptionPage(new FluteExceptionLang('en')) )->render($ctx);
    }

    private function hero(string $html): string
    {
        self::assertSame(1, preg_match('~<section class="fx-hero".*?</section>~s', $html, $m));

        return $m[0];
    }

    /**
     * @return array<string, mixed>
     */
    private function boot(string $html): array
    {
        self::assertSame(1, preg_match('~var boot = (.*?);\n~', $html, $m));

        return json_decode($m[1], true, 512, JSON_THROW_ON_ERROR);
    }

    /**
     * @return array<string, string> shown call => icon name
     */
    private function frameIcons(string $html): array
    {
        $names = ['alert', 'layout', 'package', 'flute', 'lambda', 'function'];
        $byMarkup = array_combine(array_map(static fn(string $n): string => FluteExceptionIcons::svg(
            $n,
            14,
        ), $names), $names);

        preg_match_all(
            '~fx-frame-kind" aria-hidden="true">(<svg.*?</svg>)</span>\s*<span class="fx-frame-call">(.*?)</span>~s',
            $html,
            $m,
            PREG_SET_ORDER,
        );

        $icons = [];
        foreach ($m as [, $svg, $call]) {
            $icons[$call] = $byMarkup[$svg] ?? 'unknown';
        }

        return $icons;
    }

    /**
     * @return array<string, mixed>
     */
    private function link(string $message): array
    {
        return ['class' => RuntimeException::class, 'message' => $message, 'file' => 'app/Example.php', 'line' => 3];
    }

    /**
     * @return array<string, mixed>
     */
    private function frame(int $index, string $call, string $file, int $line): array
    {
        return [
            'index' => $index,
            'call' => $call,
            'file' => $file,
            'abs' => '/abs/' . $file,
            'line' => $line,
            'vendor' => false,
        ];
    }
}
