<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Overrides {
    if (!function_exists(__NAMESPACE__ . '\\__')) {
        function __(string $key, array $replacements = []): string
        {
            return $key;
        }
    }
}

namespace Flute\Tests\Unit\Studio\Skeleton {
    use Flute\Core\Modules\Sections\Sections\SectionRegistry;
    use Flute\Core\Modules\Studio\Checks\CheckContext;
    use Flute\Core\Modules\Studio\Checks\CheckIssue;
    use Flute\Core\Modules\Studio\Checks\Core\SkeletonCheck;
    use Flute\Core\Modules\Studio\Site\LayerJournal;
    use Flute\Core\Modules\Studio\Site\SiteLayers;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonLint;
    use Flute\Core\Modules\Studio\Skeleton\SkeletonStore;
    use Flute\Core\Theme\ThemeManager;
    use Flute\Tests\Support\FluteTestCase;
    use Flute\Tests\Unit\Studio\Site\SiteDatabase;

    final class SkeletonCheckTest extends FluteTestCase
    {
        public function test_check_warns_no_navigation(): void
        {
            self::assertSame([], $this->skeleton('<div>{{&main}}</div>'), 'the kept sidebar is navigation');
            self::assertSame(
                [],
                $this->skeleton('<div>{{&zone:shell.header:center}}{{&main}}</div><aside id="sidebar-nav"></aside>'),
            );
            self::assertSame([], $this->skeleton(null), 'no draft entry, nothing to check');

            self::assertSame(
                ['studio.checks.skeleton.no_navigation'],
                $this->skeleton('<aside id="sidebar-nav"></aside>{{&main}}{{&footer}}', frame: [
                    'mobile.nav' => 'tabbar',
                ]),
            );
        }

        public function test_check_warns_no_phone_menu(): void
        {
            $own = '<aside id="sidebar-nav"></aside>{{&zone:shell.header}}{{&main}}';

            self::assertSame(
                ['studio.checks.skeleton.no_phone_menu'],
                $this->skeleton($own, frame: ['mobile.nav' => 'drawer']),
            );
            self::assertSame([], $this->skeleton($own, frame: ['mobile.nav' => 'tabbar']));
            self::assertSame([], $this->skeleton('{{&header}}{{&main}}', frame: ['mobile.nav' => 'drawer']));
            self::assertSame(
                [],
                $this->skeleton(
                    '<aside id="sidebar-nav"><button id="mobile-sidebar-toggle">m</button></aside>{{&zone:shell.header}}{{&main}}',
                    frame: ['mobile.nav' => 'drawer'],
                    ids: ['mobile-sidebar-toggle'],
                ),
            );
        }

        public function test_check_warns_side_styles_and_missing_media(): void
        {
            self::assertSame(
                ['studio.checks.skeleton.side_styles_on'],
                $this->skeleton('<aside id="sidebar-nav"></aside>{{&header}}{{&main}}', frame: [
                    'header.layout' => 'side',
                ]),
            );
            self::assertSame([], $this->skeleton('{{&sidebar}}{{&main}}', frame: ['header.layout' => 'side']));
            self::assertSame(
                ['studio.checks.skeleton.no_media'],
                $this->skeleton('<div class="ly">{{&header}}{{&main}}</div>', '& .ly { display: grid; }'),
            );
            self::assertSame(
                [],
                $this->skeleton(
                    '<div class="ly">{{&header}}{{&main}}</div>',
                    '& .ly { display: grid; } @media (max-width: 700px) { & .ly { display: block; } }',
                ),
            );
        }

        public function test_only_rules_the_theme_declares_are_checked(): void
        {
            self::assertSame(
                ['no_navigation', 'no_phone_menu', 'side_styles_on'],
                array_keys(SkeletonThemes::spec()->checks),
                'an unknown code and a rule nothing can satisfy are dropped',
            );
            self::assertSame(
                [],
                $this->skeleton(
                    '<aside id="sidebar-nav"></aside>{{&main}}',
                    frame: ['mobile.nav' => 'drawer', 'header.layout' => 'side'],
                    checks: false,
                ),
            );
        }

        /**
         * @param array<string, string> $frame
         * @param list<string> $ids extra ids the theme allows
         * @return list<string> issue keys, all of them warnings
         */
        private function skeleton(
            ?string $template,
            string $css = '',
            array $frame = [],
            array $ids = [],
            bool $checks = true,
        ): array {
            $themes = new SkeletonThemes(self::createStub(ThemeManager::class), $ids, $checks);

            try {
                $layers = new SiteLayers(SiteDatabase::make(), new LayerJournal(false));

                if ($template !== null) {
                    $layers->write(
                        SkeletonStore::LAYER,
                        [
                            $themes->base => ['template' => $template, 'css' => $css, 'label' => ''],
                        ],
                        0,
                    );
                }

                $check = new SkeletonCheck(
                    new SkeletonStore($layers, $themes->frame),
                    $themes->frame,
                    new SkeletonLint($themes->frame),
                    static fn(string $key): mixed => $frame[$key] ?? null,
                );
                $issues = $check->run(
                    new CheckContext(
                        [],
                        [],
                        new SectionRegistry(),
                        static fn(): bool => true,
                        static fn(): ?string => null,
                    ),
                );

                foreach ($issues as $issue) {
                    self::assertSame(CheckIssue::WARNING, $issue->severity);
                }

                return array_map(static fn(CheckIssue $issue): string => $issue->message, $issues);
            } finally {
                $themes->cleanup();
            }
        }
    }
}
