<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Permission;
use Flute\Core\Database\Entities\Role;
use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Studio\Frame\FrameEditor;
use Flute\Core\Modules\Studio\Frame\FrameSchema;
use Flute\Core\Modules\Studio\Skeleton\SkeletonRenderer;
use Flute\Core\Router\Contracts\RouterInterface;
use Flute\Core\Support\FluteRequest;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Sections\ShellParity;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/** The theme's default site template paints the same <body> as its Blade layout. */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SkeletonParityTest extends IntegrationTestCase
{
    use ShellParity;

    private string $layout = 'top';

    /** @return iterable<string, array{0: string, 1: bool}> */
    public static function cases(): iterable
    {
        foreach (['top', 'side'] as $layout) {
            yield $layout . ' guest' => [$layout, false];
            yield $layout . ' admin' => [$layout, true];
        }
    }

    #[DataProvider('cases')]
    public function test_default_template_matches_the_blade_layout(string $layout, bool $admin): void
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        $frame = $app->get(FrameSchema::class);
        $spec = $frame->skeleton();
        $role = null;

        self::assertNotNull($spec, 'the theme declares no skeleton contract');

        $this->layout = $layout;
        $entry = ['template' => $spec->template, 'css' => '', 'label' => ''];

        try {
            if ($admin) {
                $role = $this->boss($this->actAsUser());
            }

            $app->bind(SkeletonRenderer::class, new SkeletonRenderer($frame, static fn(): array => $entry));
            $template = $this->body($app);
            self::assertStringContainsString('data-fs-skeleton', $template, 'the stored template did not render');
            self::assertStringContainsString(
                'data-nav-style="' . ( $layout === 'side' ? 'sidebar' : 'default' ) . '"',
                $template,
            );

            $app->bind(SkeletonRenderer::class, new SkeletonRenderer($frame, static fn(): ?array => null));
            $blade = $this->body($app);
            self::assertStringNotContainsString('data-fs-skeleton', $blade);

            self::assertSame(self::dom($blade), self::dom($template));
        } finally {
            $this->forgetUsers();
            $role?->delete();
        }
    }

    private function boss(User $user): Role
    {
        $permission = Permission::query()->where(['name' => 'admin.boss'])->fetchOne();

        if (!$permission instanceof Permission) {
            $permission = new Permission();
            $permission->name = 'admin.boss';
            $permission->desc = 'admin.boss';
            $permission->save();
        }

        $role = new Role();
        $role->name = 'phpunit_skeleton_' . bin2hex(random_bytes(3));
        $role->priority = 5;
        $role->save();
        $role->addPermission($permission);
        $role->save();
        $user->addRole($role);
        $user->save();
        user()->clearCurrentUser();
        user()->setCurrentUser($user);

        return $role;
    }

    private function body(App $app): string
    {
        $request = FluteRequest::create('/', 'GET');
        $app->bind(FluteRequest::class, $request);
        // The shared editor resolves per request; set its values for this one only.
        $editor = $app->get(FrameEditor::class);
        $editor->get('header.layout');
        ( new \ReflectionProperty(FrameEditor::class, 'values') )->setValue($editor, FrameEditor::resolve(
            $app->get(FrameSchema::class)->current(),
            ['header.layout' => $this->layout],
        ));
        $response = $app->get(RouterInterface::class)->dispatch($request);

        self::assertSame(200, $response->getStatusCode());

        return (string) $response->getContent();
    }

    /** <html> attributes and <body>, without what differs per request or only marks the override. */
    private static function dom(string $html): string
    {
        $html = (string) preg_replace('~<head\b.*?</head>~s', '', $html);
        // Inline script bodies differ per request; which files the body loads, and in what order, must not.
        preg_match_all('~<script\b[^>]*\bsrc="([^"?]+)~', $html, $scripts);
        $html = strtr($html, ['<style data-fs-skeleton-css></style>' => '']);
        $html = (string) preg_replace(
            // The kit ends a field's error and description ids with a random number per render: not a difference.
            [
                '~\sdata-fs-skeleton(?=[\s>])~',
                "~hx-headers='[^']*'~",
                '~<script\b.*?</script>~s',
                '~(field-(?:error|description)-[\w-]*)-\d+\b~',
                '~\s+~',
                '~>\s+<~',
            ],
            ['', '', '', '$1', ' ', '><'],
            $html,
        );

        return trim((string) preg_replace('~\s*(<|>)\s*~', '$1', $html)) . "\n" . implode("\n", $scripts[1]);
    }
}
