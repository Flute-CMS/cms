<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Icons\Services {
    function storage_path(string $path = ''): string
    {
        $base = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-icon-sprites';

        return $path === ''
            ? $base
            : $base . DIRECTORY_SEPARATOR . str_replace(['/', '\\'], DIRECTORY_SEPARATOR, $path);
    }
}

namespace Flute\Tests\Unit\CoreModules\Icons {
    use Flute\Core\Modules\Icons\Controllers\IconController;
    use Flute\Core\Modules\Icons\Services\IconFinder;
    use Flute\Core\Modules\Studio\Decor\SvgSanitizer;
    use Flute\Core\Support\FluteRequest;
    use Flute\Tests\Support\FluteTestCase;

    final class IconFinderSecurityTest extends FluteTestCase
    {
        public function test_inline_svg_rejects_scriptable_payloads(): void
        {
            $finder = new IconFinder();

            self::assertNull($finder->loadFile('<svg><script>alert(1)</script></svg>'));
            self::assertNull($finder->loadFile('<svg onload="alert(1)"></svg>'));
            self::assertNull($finder->loadFile('<svg><a href="javascript:alert(1)">x</a></svg>'));
            self::assertNull($finder->loadFile('<svg><a href="javas&amp;#99;ript:alert(1)">x</a></svg>'));
            self::assertNull($finder->loadFile('<svg><a href="java&amp;Tab;script:alert(1)">x</a></svg>'));
        }

        public function test_inline_svg_rejects_namespaced_script_and_handlers(): void
        {
            $finder = new IconFinder();
            $ns = 'xmlns="http://www.w3.org/2000/svg"';

            self::assertNull($finder->loadFile(
                "<svg {$ns}><x:script xmlns:x=\"http://www.w3.org/2000/svg\">alert(1)</x:script></svg>",
            ));
            self::assertNull($finder->loadFile(
                "<svg {$ns} xmlns:e=\"urn:e\"><path e:onload=\"alert(1)\" d=\"M0 0\"/></svg>",
            ));
            self::assertNull($finder->loadFile(
                "<svg {$ns} xmlns:l=\"http://www.w3.org/1999/xlink\"><use l:href=\"data:image/svg+xml,x\"/></svg>",
            ));
            self::assertNull($finder->loadFile("<svg {$ns}><foreignObject><div/></foreignObject></svg>"));
            self::assertSame(
                "<svg fill=\"currentColor\" {$ns}><path d=\"M0 0\"/></svg>",
                $finder->loadFile("<svg {$ns}><path d=\"M0 0\"/></svg>"),
            );
        }

        public function test_rendered_icon_cannot_run_or_be_sniffed(): void
        {
            $response = ( new IconController(new IconFinder()) )->renderIcon(FluteRequest::create('/', 'GET', [
                'path' => '<svg xmlns="http://www.w3.org/2000/svg"><path d="M0 0"/></svg>',
            ]));

            self::assertSame(200, $response->getStatusCode());
            self::assertSame(
                "default-src 'none'; style-src 'unsafe-inline'",
                $response->headers->get('Content-Security-Policy'),
            );
            self::assertSame('nosniff', $response->headers->get('X-Content-Type-Options'));
        }

        public function test_every_shipped_sprite_passes_the_svg_whitelist(): void
        {
            $sprites = dirname(__DIR__, 4) . '/storage/app/icons/sprites';

            foreach (glob($sprites . '/*.php') ?: [] as $index) {
                $data = (string) file_get_contents(substr($index, 0, -4) . '.dat');
                foreach (require $index as $name => [$offset, $length]) {
                    self::assertSame(
                        0,
                        SvgSanitizer::sanitize(substr($data, $offset, $length))['removed'],
                        basename($index) . ':' . $name,
                    );
                }
            }
        }

        public function test_registered_svg_file_is_sanitized_before_returning(): void
        {
            $base = $this->tempDir();
            file_put_contents($base . '/safe.svg', '<svg><path d="M0 0"/></svg>');
            file_put_contents(
                $base . '/evil.svg',
                '<svg><foreignObject><iframe src="x"></iframe></foreignObject></svg>',
            );

            $finder = ( new IconFinder() )->registerIconDirectory('pkg', $base);

            // Unpainted icons draw in currentColor (SvgShape).
            self::assertSame('<svg fill="currentColor"><path d="M0 0"/></svg>', $finder->loadFile('pkg.safe'));
            self::assertNull($finder->loadFile('pkg.evil'));
        }

        public function test_icon_name_cannot_escape_registered_directory(): void
        {
            $base = $this->tempDir();
            $outside = dirname($base) . '/secret.svg';
            file_put_contents($outside, '<svg><path d="M1 1"/></svg>');

            $finder = ( new IconFinder() )->registerIconDirectory('pkg', $base);

            self::assertNull($finder->loadFile('pkg...secret'));
            self::assertNull($finder->loadFile('pkg../secret'));
            self::assertNull($finder->loadFile('pkg..\\secret'));
        }

        public function test_category_cannot_point_the_sprite_index_outside_the_sprites(): void
        {
            $base = $this->tempDir();
            $sprites = \Flute\Core\Modules\Icons\Services\storage_path('app/icons/sprites');
            $hop = $sprites . '/' . basename($base) . '-x';
            @mkdir($hop, 0o777, true);
            $outside = dirname($sprites) . '/' . basename($base) . '-evil';
            file_put_contents($outside . '.php', "<?php return ['pwned' => [0, 1]];");
            file_put_contents($outside . '.dat', 'x');

            $finder = ( new IconFinder() )->registerIconDirectory('pkg', $base);

            try {
                self::assertSame([], $finder->getIconsInPackage('pkg', 'x/../../' . basename($outside)));
            } finally {
                @unlink($outside . '.php');
                @unlink($outside . '.dat');
                @rmdir($hop);
            }
        }

        private function tempDir(): string
        {
            $dir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'flute-icons-' . bin2hex(random_bytes(6));
            mkdir($dir, 0o777, true);

            return str_replace('\\', '/', $dir);
        }
    }
}
