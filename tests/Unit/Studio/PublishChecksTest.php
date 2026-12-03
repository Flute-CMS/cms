<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Studio;

use Flute\Core\Modules\Sections\Sections\Catalog\ButtonGroupSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeadingSection;
use Flute\Core\Modules\Sections\Sections\Catalog\HeroSection;
use Flute\Core\Modules\Sections\Sections\Catalog\ImageSection;
use Flute\Core\Modules\Sections\Sections\Catalog\RowSection;
use Flute\Core\Modules\Sections\Sections\Catalog\TextSection;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Modules\Studio\Checks\CheckContext;
use Flute\Core\Modules\Studio\Checks\CheckIssue;
use Flute\Core\Modules\Studio\Checks\Core\ContrastCheck;
use Flute\Core\Modules\Studio\Checks\Core\ImagesCheck;
use Flute\Core\Modules\Studio\Checks\Core\LinksCheck;
use Flute\Core\Modules\Studio\Checks\Core\TextCheck;
use Flute\Core\Modules\Studio\Checks\PublishCheck;
use Flute\Core\Modules\Studio\Checks\PublishChecks;
use Flute\Core\Modules\Studio\Checks\SitePaths;
use Flute\Tests\Support\FluteTestCase;
use Symfony\Component\Routing\Route;
use Symfony\Component\Routing\RouteCollection;

final class PublishChecksTest extends FluteTestCase
{
    private string $public = '';

    protected function setUp(): void
    {
        parent::setUp();

        $this->public = sys_get_temp_dir() . '/flute-checks-' . bin2hex(random_bytes(4));
        mkdir($this->public . '/uploads', 0o777, true);
    }

    protected function tearDown(): void
    {
        array_map('unlink', glob($this->public . '/uploads/*') ?: []);
        rmdir($this->public . '/uploads');
        rmdir($this->public);

        parent::tearDown();
    }

    public function test_links_that_lead_nowhere_are_errors_and_others_are_left_alone(): void
    {
        $issues = $this->issues(new LinksCheck(), [
            self::block('hero', 'h1', ['title' => 'Hi', 'cta_label' => 'Go', 'cta_url' => '/nowhere']),
            self::block('hero', 'h2', ['title' => 'Hi', 'cta_label' => 'Go', 'cta_url' => '/servers?x=1']),
            self::block('hero', 'h3', ['title' => 'Hi', 'cta_label' => 'Go', 'cta_url' => 'https://example.com/x']),
            self::block('ui.text', 't1', [
                'body' => '<p><a href="/rules">ok</a> <a href="/gone#a">no</a> <a href="#top">x</a></p>',
            ]),
        ]);

        self::assertSame(
            [
                ['error', 'h1', '/nowhere'],
                ['error', 't1', '/gone#a'],
            ],
            array_map(static fn(array $issue): array => [
                $issue['severity'],
                $issue['block'],
                $issue['message'],
            ], $issues),
        );
    }

    public function test_routes_match_real_paths_and_the_slug_fallback_only_known_slugs(): void
    {
        $routes = new RouteCollection();
        $routes->add('servers', new Route('/servers'));
        $routes->add('profile', new Route('/profile/{id}', requirements: ['id' => '\d+']));
        $routes->add(SitePaths::FALLBACK, new Route('/{slug}', requirements: ['slug' => '[^/]+']));
        file_put_contents($this->public . '/uploads/file.pdf', 'x');
        $leads = SitePaths::routes($routes, ['rules'], $this->public);

        self::assertTrue($leads('/servers'));
        self::assertTrue($leads('/profile/12'));
        self::assertTrue($leads('/rules'));
        self::assertTrue($leads('/uploads/file.pdf'));
        self::assertFalse($leads('/profile/abc'));
        self::assertFalse($leads('/no-such-page'));

        $outside = $this->public . '-outside.txt';
        file_put_contents($outside, 'x');

        try {
            self::assertFalse($leads('/../' . basename($outside)), 'a file outside public/ is no link target');
        } finally {
            unlink($outside);
        }
    }

    public function test_images_without_alt_heavy_and_oversized_files(): void
    {
        file_put_contents($this->public . '/uploads/big.png', self::png(3000, 10) . str_repeat("\0", 600 * 1024));
        file_put_contents($this->public . '/uploads/small.png', self::png(800, 10));

        $issues = $this->issues(new ImagesCheck(), [
            self::block('ui.image', 'i1', ['image' => '/uploads/big.png', 'alt' => '']),
            self::block('ui.image', 'i2', ['image' => '/uploads/small.png', 'alt' => 'A cat']),
            self::block('hero', 'h1', ['title' => 'Hi', 'image' => '/uploads/small.png']),
            self::block('ui.image', 'i3', ['image' => 'https://cdn.example/x.png', 'alt' => 'x']),
        ]);

        self::assertSame(
            [
                ['warning', 'studio-versions.check.image_alt'],
                ['warning', 'studio-versions.check.image_heavy'],
                ['notice',  'studio-versions.check.image_wide'],
            ],
            array_map(static fn(array $issue): array => [$issue['severity'], $issue['key']], $issues),
        );
        self::assertSame(['i1', 'i1', 'i1'], array_column($issues, 'block'));
    }

    public function test_empty_headings_buttons_and_page_meta(): void
    {
        $issues = $this->issues(
            new TextCheck(),
            [
                self::block('ui.heading', 'hd', ['text' => '  ', 'level' => 'h2']),
                self::block('ui.button-group', 'bt', [
                    'buttons' => [
                        ['label' => '', 'href' => '/a'],
                        ['label' => 'Shop', 'href' => ''],
                    ],
                ]),
                self::block('hero', 'h1', ['title' => 'Hi', 'cta_label' => 'Join', 'cta_url' => '/join']),
            ],
            ['title' => '', 'seo' => ['description' => '']],
        );

        self::assertSame(
            [
                'studio-versions.check.page_title',
                'studio-versions.check.page_description',
                'studio-versions.check.heading_empty',
                'studio-versions.check.button_no_label',
                'studio-versions.check.button_no_link',
            ],
            array_column($issues, 'key'),
        );
        self::assertSame('Shop', $issues[4]['params']['label']);
    }

    public function test_low_contrast_is_found_per_scheme_and_a_failing_accent_gets_a_fix(): void
    {
        $theme = [
            'background' => '#ffffff',
            'foreground' => '#bbbbbb',
            'muted' => '#555555',
            'accent' => '#ffee00',
            'accent.foreground' => '#ffffff',
        ];

        $issues = ( new ContrastCheck() )->run($this->context([], [], $theme));
        $inks = array_map(static fn(CheckIssue $issue): string => (string) $issue->params['ink'], $issues);

        self::assertContains('@studio-versions.check.token.foreground', $inks);
        self::assertContains('@studio-versions.check.token.accent_foreground', $inks);
        self::assertNotContains('@studio-versions.check.token.muted', $inks);

        $accent = array_values(array_filter($issues, static fn(CheckIssue $issue): bool => $issue->fix !== null));
        self::assertNotEmpty($accent);
        self::assertContains($accent[0]->fix['scheme'], ['light', 'dark']);
        self::assertSame([], ( new ContrastCheck() )->run($this->context([], [], [])), 'no theme, nothing to measure');
    }

    public function test_a_broken_check_is_skipped_and_issues_come_errors_first(): void
    {
        $checks = new PublishChecks();
        $checks->add(new class implements PublishCheck {
            public function key(): string
            {
                return 'boom';
            }

            public function run(CheckContext $context): array
            {
                throw new \RuntimeException('broken module check');
            }
        });
        $checks->add(new TextCheck());
        $checks->add(new LinksCheck());

        $issues = $checks->run($this->context([self::block('hero', 'h1', [
            'title' => 'Hi',
            'cta_label' => 'Go',
            'cta_url' => '/nowhere',
        ])], ['title' => 'T']), static fn(string $key, array $params): string => $key);

        self::assertSame(['error', 'notice'], array_column($issues, 'severity'));
        self::assertSame(['links', 'text'], array_column($issues, 'check'));
    }

    public function test_only_the_asked_checks_run(): void
    {
        $checks = new PublishChecks();
        $checks->add(new TextCheck());
        $checks->add(new LinksCheck());
        $context = $this->context([self::block('hero', 'h1', [
            'title' => 'Hi',
            'cta_label' => 'Go',
            'cta_url' => '/nowhere',
        ])], ['title' => 'T']);
        $t = static fn(string $key, array $params): string => $key;

        self::assertSame(['links', 'text'], array_column($checks->run($context, $t), 'check'));
        self::assertSame(['links'], array_column($checks->run($context, $t, ['links', 'unknown']), 'check'));
        self::assertSame([], $checks->run($context, $t, ['skeleton']), 'a key nobody registered runs nothing');
    }

    /** @return list<array{severity: string, block: string, key: string, message: string, params: array}> */
    private function issues(
        PublishCheck $check,
        array $blocks,
        array $meta = ['title' => 'T', 'seo' => ['description' => 'D']],
    ): array {
        return array_map(static fn(CheckIssue $issue): array => [
            'severity' => $issue->severity,
            'block' => $issue->block,
            'key' => $issue->message,
            'message' => (string) ( $issue->params['url'] ?? $issue->message ),
            'params' => $issue->params,
        ], $check->run($this->context($blocks, $meta)));
    }

    private function context(array $blocks, array $meta, array $theme = []): CheckContext
    {
        $registry = new SectionRegistry();

        foreach ([
            HeroSection::class,
            ImageSection::class,
            HeadingSection::class,
            ButtonGroupSection::class,
            TextSection::class,
            RowSection::class,
        ] as $class) {
            $registry->register($class);
        }

        $known = ['/servers', '/rules', '/join', '/a'];

        return new CheckContext(
            [['id' => 3, 'name' => 'Home', 'doc' => ['meta' => $meta, 'sections' => $blocks]]],
            $theme,
            $registry,
            static fn(string $path): bool => in_array($path, $known, true),
            SitePaths::files($this->public, 'site.test'),
        );
    }

    private static function block(string $type, string $id, array $settings): array
    {
        return ['id' => $id, 'type' => $type, 'settings' => $settings];
    }

    /** A PNG header that getimagesize() reads (no GD in this environment). */
    private static function png(int $width, int $height): string
    {
        return (
            "\x89PNG\r\n\x1a\n"
            . pack('N', 13)
            . 'IHDR'
            . pack('NN', $width, $height)
            . "\x08\x06\x00\x00\x00"
            . pack('N', 0)
        );
    }
}
