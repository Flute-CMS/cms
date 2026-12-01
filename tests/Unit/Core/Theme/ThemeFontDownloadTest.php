<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Theme;

use Flute\Core\Modules\Studio\Fonts\FontRegistry;
use Flute\Core\Theme\Authoring\ThemeFontDownload;
use Flute\Tests\Support\FluteTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Handler\MockHandler;
use GuzzleHttp\HandlerStack;
use GuzzleHttp\Middleware;
use GuzzleHttp\Psr7\Response;

final class ThemeFontDownloadTest extends FluteTestCase
{
    private const BASE = 'app/Themes/neon/';

    private string $root;

    protected function setUp(): void
    {
        $this->root = sys_get_temp_dir() . '/flute-font-download-' . bin2hex(random_bytes(4));
        mkdir($this->root . '/core/geist', 0o775, true);
        file_put_contents($this->root . '/core/geist/geist.css', "@font-face{font-family:'Geist'}");
    }

    protected function tearDown(): void
    {
        exec('rm -rf ' . escapeshellarg($this->root));
    }

    public function test_a_variable_family_keeps_the_four_subsets_with_their_range(): void
    {
        $sent = [];
        [$entries, $files] = $this->download([
            new Response(200, [], self::css('Inter', '400 800', ['latin', 'cyrillic', 'greek'])),
            new Response(200, [], 'wOF2-latin'),
            new Response(200, [], 'wOF2-cyrillic'),
        ], $sent)->entries(self::BASE, ['Inter']);

        self::assertSame(
            [
                [
                    'family' => 'Inter',
                    'weight' => '400 800',
                    'style' => 'normal',
                    'unicode-range' => 'U+0000-00FF',
                    'files' => ['inter-400-latin.woff2'],
                ],
                [
                    'family' => 'Inter',
                    'weight' => '400 800',
                    'style' => 'normal',
                    'unicode-range' => 'U+0000-00FF',
                    'files' => ['inter-400-cyrillic.woff2'],
                ],
            ],
            $entries,
        );
        self::assertSame(
            [
                self::BASE . 'assets/fonts/inter-400-latin.woff2' => 'wOF2-latin',
                self::BASE . 'assets/fonts/inter-400-cyrillic.woff2' => 'wOF2-cyrillic',
            ],
            $files,
        );
        self::assertStringContainsString('family=Inter:wght@400..800', (string) $sent[0]['request']->getUri());
        self::assertStringContainsString('Chrome', $sent[0]['request']->getHeaderLine('User-Agent'));
    }

    public function test_a_static_family_is_asked_weight_by_weight_and_one_file_for_several_is_one_face(): void
    {
        [$entries] = $this->download([
            new Response(400),
            new Response(200, [], self::css('Rajdhani', '400', ['latin'], 'shared')),
            new Response(200, [], self::css('Rajdhani', '500', ['latin'], 'shared')),
            new Response(400),
            new Response(200, [], self::css('Rajdhani', '700', ['latin'], 'bold')),
            new Response(400),
            new Response(200, [], 'wOF2'),
            new Response(200, [], 'wOF2'),
        ])->entries(self::BASE, ['Rajdhani']);

        self::assertSame(['400 500', '700'], array_column($entries, 'weight'));
        self::assertSame(
            [
                ['rajdhani-400-latin.woff2'],
                ['rajdhani-700-latin.woff2'],
            ],
            array_column($entries, 'files'),
        );
    }

    public function test_a_family_the_site_has_is_used_without_a_request(): void
    {
        $sent = [];
        [$entries, $files] = $this->download([], $sent)->entries(self::BASE, ['geist']);

        self::assertSame([['family' => 'Geist']], $entries);
        self::assertSame([], $files);
        self::assertSame([], $sent);
    }

    public function test_an_unknown_family_names_the_sites_own_ones(): void
    {
        $this->expectExceptionObject(new \InvalidArgumentException(
            "font 'Nope Sans' could not be downloaded (Google Fonts has no such family with Latin or Cyrillic between "
            . "weights 400 and 800) — name one of the site's own families instead: Geist",
        ));

        $this->download(array_fill(0, 6, new Response(400)))->entries(self::BASE, ['Nope Sans']);
    }

    public function test_a_file_on_another_host_is_never_fetched(): void
    {
        $sent = [];

        try {
            $this->download([
                new Response(
                    200,
                    [],
                    str_replace(
                        'https://fonts.gstatic.com',
                        'https://evil.example',
                        self::css('Inter', '400 800', ['latin']),
                    ),
                ),
            ], $sent)->entries(self::BASE, ['Inter']);
            self::fail('a foreign host was accepted');
        } catch (\InvalidArgumentException $e) {
            self::assertStringContainsString('another host', $e->getMessage());
        }

        self::assertCount(1, $sent);
    }

    public function test_an_oversized_file_and_a_body_that_is_no_font_are_refused(): void
    {
        $answers = [
            'larger than' => str_repeat('wOF2', (int) ( ThemeFontDownload::MAX_FILE_BYTES / 4 ) + 1),
            'not a woff2' => '<html>quota</html>',
        ];

        foreach ($answers as $why => $body) {
            try {
                $this->download([
                    new Response(200, [], self::css('Inter', '400 800', ['latin'])),
                    new Response(200, [], $body),
                ])->entries(self::BASE, ['Inter']);
                self::fail("{$why} was accepted");
            } catch (\InvalidArgumentException $e) {
                self::assertStringContainsString($why, $e->getMessage());
            }
        }
    }

    /**
     * @param list<Response> $responses
     * @param array<int, mixed> $sent
     */
    private function download(array $responses, array &$sent = []): ThemeFontDownload
    {
        $stack = HandlerStack::create(new MockHandler($responses));
        $stack->push(Middleware::history($sent));

        return new ThemeFontDownload(
            new Client(['handler' => $stack]),
            new FontRegistry($this->root . '/core', $this->root . '/user', $this->root . '/public', []),
        );
    }

    /** @param list<string> $subsets */
    private static function css(string $family, string $weight, array $subsets, string $file = ''): string
    {
        $css = '';

        foreach ($subsets as $subset) {
            $name = $file === '' ? $subset : $file;
            $css .=
                "/* {$subset} */\n@font-face {\n  font-family: '{$family}';\n  font-style: normal;\n"
                . "  font-weight: {$weight};\n  font-display: swap;\n"
                . "  src: url(https://fonts.gstatic.com/s/x/v1/{$name}.woff2) format('woff2');\n"
                . "  unicode-range: U+0000-00FF;\n}\n";
        }

        return $css;
    }
}
