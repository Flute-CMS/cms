<?php

declare(strict_types = 1);

namespace Flute\Tests\Support\Sections;

use Flute\Core\App;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Sections\Renderer\BlockOverrides;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;

/** A shell block's Blade view vs its default template, through the real renderer. */
trait ShellParity
{
    /** @var list<User> */
    private array $shellUsers = [];

    /**
     * @param class-string<Section> $class
     * @return array{0: string, 1: string} [blade, template]
     */
    private function renderBoth(App $app, string $class, string $variant = 'default', array $settings = []): array
    {
        $registry = new SectionRegistry();
        $registry->register($class);
        $doc = [
            'version' => 3,
            'sections' => [[
                'id' => 'sp-1',
                'type' => $class::key(),
                'variant' => $variant,
                'settings' => $settings + $class::defaultSettings(),
            ]],
        ];

        $blade = ( new SectionRenderer($registry) )->render($doc, new SectionContext());
        $app->bind(BlockOverrides::class, new TemplateOverrides($registry));
        request()->attributes->remove(SectionRenderer::OVERRIDE_STYLES_ATTRIBUTE);
        $template = ( new SectionRenderer($registry) )->render($doc, new SectionContext());

        return [$blade, $template];
    }

    private static function assertShellParity(string $blade, string $template, string $class): void
    {
        self::assertNotSame('', trim($blade), 'the Blade view rendered nothing');
        self::assertSame(self::shellText($blade), self::shellText($template), 'text differs');

        self::assertLessThanOrEqual(
            substr_count($blade, 'href="#"'),
            substr_count($template, 'href="#"'),
            'a template link lost its URL (filled hrefs must be http(s) or a path)',
        );

        foreach (self::frameClasses($blade) as $token) {
            self::assertContains($token, self::frameClasses($template), 'template lacks class ' . $token);
        }

        // Only hooks the view printed for this visitor (a guest's profile has no menu toggle).
        $contract = $class::contract();
        self::assertSame(
            [],
            array_values(array_diff($contract->missing($template), $contract->missing($blade))),
            'template output lacks a contract hook',
        );
    }

    private static function shellText(string $html): string
    {
        $html = (string) preg_replace('~<(style|script|template)\b.*?</\1>~si', '', $html);

        return trim((string) preg_replace(
            '/\s+/u',
            ' ',
            html_entity_decode(strip_tags($html), ENT_QUOTES | ENT_HTML5),
        ));
    }

    /** @return list<string> theme frame classes (kit/icon classes are not the block's) */
    private static function frameClasses(string $html): array
    {
        preg_match_all('/\sclass="([^"]*)"/', $html, $m);
        $tokens = preg_split('/\s+/', implode(' ', $m[1])) ?: [];

        return array_values(array_unique(array_filter(
            $tokens,
            static fn(string $t): bool => (bool) preg_match(
                '/^(navbar|sidebar-nav|footer|breadcrumb|global-search|profile-dropdown|notification|lk-|active$|is-open$|has-active$)/',
                $t,
            ),
        )));
    }

    private function actAsUser(): User
    {
        $user = new User();
        $user->name = 'PHPUnit Shell';
        $user->email = 'phpunit_shell_' . bin2hex(random_bytes(3)) . '@example.test';
        $user->verified = true;
        $user->approved = true;
        $user->save();
        user()->clearCurrentUser();
        user()->setCurrentUser($user);
        $this->shellUsers[] = $user;

        return $user;
    }

    private function forgetUsers(): void
    {
        user()->clearCurrentUser();

        foreach ($this->shellUsers as $user) {
            User::query()->where('id', $user->id)->fetchOne()?->delete();
        }
    }
}
