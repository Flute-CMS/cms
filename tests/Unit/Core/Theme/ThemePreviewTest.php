<?php

declare(strict_types = 1);

namespace Flute\Core\Theme {
    use Flute\Tests\Unit\Core\Theme\ThemePreviewWorld as W;

    // Namespace-local stand-ins: the unit bootstrap has no container or request.
    if (!function_exists(__NAMESPACE__ . '\\is_cli')) {
        function is_cli(): bool
        {
            return false;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\is_admin_path')) {
        function is_admin_path(): bool
        {
            return W::$admin;
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\request')) {
        function request(): object
        {
            return new class {
                public object $headers;

                public object $query;

                public object $cookies;

                public function __construct()
                {
                    $this->headers = new \Symfony\Component\HttpFoundation\HeaderBag(W::$headers);
                    $this->query = new \Symfony\Component\HttpFoundation\InputBag(W::$query);
                    $this->cookies = new \Symfony\Component\HttpFoundation\InputBag(W::$cookies);
                }

                public function getHost(): string
                {
                    return 'site.test';
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\user')) {
        function user(): object
        {
            return new class {
                public function getCurrentUser(): ?object
                {
                    return W::$user === null ? null : (object) ['id' => W::$user];
                }

                public function can(string $right): bool
                {
                    return in_array($right, W::$rights, true);
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\cache')) {
        function cache(): object
        {
            return new class {
                public function get(string $key): mixed
                {
                    return W::$cache[$key] ?? null;
                }

                public function set(string $key, mixed $value, int $ttl): void
                {
                    W::$cache[$key] = $value;
                }

                public function delete(string $key): void
                {
                    unset(W::$cache[$key]);
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\events')) {
        function events(): object
        {
            return new class {
                public function addListener(string $name, mixed $listener): void
                {
                }
            };
        }
    }

    if (!function_exists(__NAMESPACE__ . '\\config')) {
        function config(string $key): mixed
        {
            return match ($key) {
                'app.key' => 'unit-test-key',
                'app.demo' => W::$demo,
                default => null,
            };
        }
    }
}

namespace Flute\Tests\Unit\Core\Theme {
    use Flute\Core\Template\TemplateRenderTiming;
    use Flute\Core\Theme\ThemePreview;
    use Flute\Tests\Support\FluteTestCase;

    /** A non-active theme is rendered for an editor inside Studio, for the server's own check, and on a demonstration site for a visitor's own pick. */
    final class ThemePreviewTest extends FluteTestCase
    {
        private bool $studio = true;

        protected function setUp(): void
        {
            ThemePreviewWorld::$admin = false;
            ThemePreviewWorld::$headers = [];
            ThemePreviewWorld::$query = [ThemePreview::PARAM => 'neon-arena'];
            ThemePreviewWorld::$user = 7;
            ThemePreviewWorld::$rights = [ThemePreview::RIGHT];
            ThemePreviewWorld::$cache = [];
            ThemePreviewWorld::$cookies = [];
            ThemePreviewWorld::$demo = false;
            $this->studio = true;
            ThemePreview::scopeTo(fn(): bool => $this->studio);
            ThemePreview::store(7, 'neon-arena');
        }

        public function test_the_canvas_that_asked_for_a_theme_renders_it(): void
        {
            $this->assertSame('neon-arena', $this->resolve());
            $this->assertFalse(ThemePreview::checking());
        }

        public function test_another_tab_or_page_of_the_same_editor_keeps_the_active_theme(): void
        {
            // A hand-off stored per user must render nowhere by itself.
            ThemePreviewWorld::$query = [];

            $this->assertSame('neon-arena', ThemePreview::stored(7));
            $this->assertNull($this->resolve());
        }

        public function test_a_canvas_re_render_follows_the_page_it_came_from(): void
        {
            ThemePreviewWorld::$query = [];
            ThemePreviewWorld::$headers = ['Referer' => 'http://site.test/news?studio=canvas&studio_theme=neon-arena'];

            $this->assertSame('neon-arena', $this->resolve());

            ThemePreviewWorld::$headers = ['Referer' => 'http://evil.test/?studio_theme=neon-arena'];

            $this->assertNull($this->resolve());
        }

        public function test_an_anonymous_visitor_never_gets_a_preview(): void
        {
            ThemePreviewWorld::$user = null;
            ThemePreviewWorld::$rights = [];

            $this->assertNull($this->resolve());
            $this->assertNull(ThemePreview::applied());
        }

        public function test_a_user_without_the_theme_right_gets_the_active_theme(): void
        {
            ThemePreviewWorld::$rights = ['sections.edit'];

            $this->assertNull($this->resolve());
        }

        public function test_the_editor_outside_studio_sees_the_live_site(): void
        {
            $this->studio = false;

            $this->assertNull($this->resolve());
        }

        public function test_admin_pages_always_use_the_active_theme(): void
        {
            ThemePreviewWorld::$admin = true;

            $this->assertNull($this->resolve());
        }

        public function test_a_missing_or_active_theme_is_not_previewed(): void
        {
            $this->assertNull($this->resolve(active: 'neon-arena'));
            $this->assertNull($this->resolve(exists: false));
        }

        public function test_the_server_check_token_renders_the_theme_without_a_user(): void
        {
            ThemePreviewWorld::$user = null;
            ThemePreviewWorld::$rights = [];
            ThemePreviewWorld::$headers = [ThemePreview::CHECK_HEADER => ThemePreview::checkToken('neon-arena')];

            $this->assertSame('neon-arena', $this->resolve());
            $this->assertTrue(ThemePreview::checking());
        }

        public function test_the_check_token_marks_the_active_theme_without_switching_it(): void
        {
            ThemePreviewWorld::$headers = [ThemePreview::CHECK_HEADER => ThemePreview::checkToken('standard')];

            $this->assertNull($this->resolve(active: 'standard'), 'the active theme renders as it is');
            $this->assertTrue(ThemePreview::checking());
            $this->assertSame('standard', ThemePreview::applied());
        }

        public function test_the_rendered_views_are_reported_only_to_a_valid_check(): void
        {
            TemplateRenderTiming::add('shop::index', 0.01);
            TemplateRenderTiming::add("bad\nname", 0.01);

            $this->resolve();
            $editor = $this->respond();
            $this->assertSame('neon-arena', $editor->headers->get(ThemePreview::THEME_HEADER));
            $this->assertFalse($editor->headers->has(ThemePreview::VIEWS_HEADER), 'an editor preview is not a check');

            ThemePreviewWorld::$headers = [ThemePreview::CHECK_HEADER => 'neon-arena.1.forged'];
            ThemePreviewWorld::$query = [];
            $this->resolve();
            $this->assertFalse($this->respond()->headers->has(ThemePreview::VIEWS_HEADER));

            ThemePreviewWorld::$headers = [ThemePreview::CHECK_HEADER => ThemePreview::checkToken('neon-arena')];
            $this->resolve();
            $views = explode(',', (string) $this->respond()->headers->get(ThemePreview::VIEWS_HEADER));
            $this->assertContains('shop::index', $views);
            $this->assertNotContains("bad\nname", $views);
        }

        private function respond(): \Symfony\Component\HttpFoundation\Response
        {
            $event = new \Flute\Core\Events\ResponseEvent(new \Symfony\Component\HttpFoundation\Response('ok'));
            ThemePreview::onResponse($event);

            return $event->getResponse();
        }

        public function test_a_forged_or_expired_check_token_is_ignored(): void
        {
            $token = ThemePreview::checkToken('neon-arena');

            $this->assertNull(ThemePreview::fromCheck(str_replace('neon-arena.', 'other.', $token)));
            $this->assertNull(ThemePreview::fromCheck($token . '0'));
            $this->assertNull(ThemePreview::fromCheck(ThemePreview::checkToken('neon-arena', time() - 600)));
            $this->assertNull(ThemePreview::fromCheck(ThemePreview::checkToken('neon-arena', time() + 3600)));
            $this->assertSame('neon-arena', ThemePreview::fromCheck($token));
        }

        public function test_frame_settings_follow_the_same_per_view_gate(): void
        {
            ThemePreviewWorld::$query = [
                ThemePreview::FRAME_PARAM => 'header.layout:side;bad key:x;content.width:wide',
            ];

            $this->assertSame(['header.layout' => 'side', 'content.width' => 'wide'], ThemePreview::frame());

            $this->studio = false;
            $this->assertSame([], ThemePreview::frame());

            $this->studio = true;
            ThemePreviewWorld::$user = null;
            $this->assertSame([], ThemePreview::frame());
        }

        public function test_the_frame_hand_off_travels_with_the_theme(): void
        {
            ThemePreview::store(7, 'neon-arena', ['header.layout' => 'side', 'header.sticky' => false]);

            $this->assertSame('neon-arena', ThemePreview::stored(7));
            $this->assertSame('header.layout:side;header.sticky:false', ThemePreview::storedFrame(7));
        }

        public function test_a_malformed_key_in_the_url_is_ignored(): void
        {
            ThemePreviewWorld::$query = [ThemePreview::PARAM => '../standard'];

            $this->assertNull($this->resolve());
        }

        public function test_clearing_the_hand_off_forgets_it(): void
        {
            ThemePreview::store(7, null);

            $this->assertNull(ThemePreview::stored(7));
        }

        public function test_a_visitor_on_a_demonstration_site_gets_the_installed_theme_they_picked(): void
        {
            $this->asVisitor('arena');

            $this->assertSame('arena', $this->resolve(installed: ['standard', 'arena']));
            $this->assertSame(
                'arena',
                ThemePreview::applied(),
                'a visitor\'s pick is no-store and spares theme health',
            );
            $this->assertFalse(ThemePreview::checking());
        }

        public function test_a_visitor_pick_is_ignored_off_a_demonstration_site(): void
        {
            $this->asVisitor('arena');
            ThemePreviewWorld::$demo = false;

            $this->assertNull($this->resolve(installed: ['standard', 'arena']));
        }

        public function test_a_visitor_cannot_pick_a_theme_that_is_not_installed(): void
        {
            $this->asVisitor('draft');

            $this->assertNull($this->resolve(installed: ['standard', 'arena']));
            $this->assertNull(ThemePreview::applied());
        }

        public function test_a_malformed_visitor_cookie_never_reaches_the_installed_check(): void
        {
            $asked = [];
            foreach (['../standard', 'arena/../x', '', str_repeat('a', 65), '-arena', "arena\n"] as $bad) {
                $this->asVisitor($bad);
                $this->assertNull(ThemePreview::resolve('standard', static fn(): bool => true, static function (
                    string $key,
                ) use (&$asked): bool {
                    $asked[] = $key;

                    return true;
                }));
            }

            $this->assertSame([], $asked);
        }

        public function test_the_visitor_pick_of_the_active_theme_renders_as_usual(): void
        {
            $this->asVisitor('standard');

            $this->assertNull($this->resolve(installed: ['standard']));
            $this->assertNull(ThemePreview::applied());
        }

        public function test_admin_pages_ignore_the_visitor_pick(): void
        {
            $this->asVisitor('arena');
            ThemePreviewWorld::$admin = true;

            $this->assertNull($this->resolve(installed: ['standard', 'arena']));
        }

        public function test_the_editor_preview_wins_over_the_visitor_pick(): void
        {
            $this->asVisitor('arena');
            ThemePreviewWorld::$user = 7;
            ThemePreviewWorld::$rights = [ThemePreview::RIGHT];
            ThemePreviewWorld::$query = [ThemePreview::PARAM => 'neon-arena'];

            $this->assertSame('neon-arena', $this->resolve(installed: ['arena']));
        }

        private function asVisitor(string $pick): void
        {
            ThemePreviewWorld::$demo = true;
            ThemePreviewWorld::$cookies = [ThemePreview::VISITOR_COOKIE => $pick];
            ThemePreviewWorld::$query = [];
            ThemePreviewWorld::$user = null;
            ThemePreviewWorld::$rights = [];
        }

        /** @param null|list<string> $installed */
        private function resolve(string $active = 'standard', bool $exists = true, ?array $installed = null): ?string
        {
            return ThemePreview::resolve(
                $active,
                static fn(string $key): bool => $exists,
                $installed === null ? null : static fn(string $key): bool => in_array($key, $installed, true),
            );
        }
    }
}
