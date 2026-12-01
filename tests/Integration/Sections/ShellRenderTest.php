<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Template\Template;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Sections\ShellProbeSection;
use Flute\Tests\Support\Sections\TemplateProbeSection;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class ShellRenderTest extends IntegrationTestCase
{
    private function renderer(): SectionRenderer
    {
        $app = $this->bootApp('/');
        $app->get(Template::class)->addNamespace('sectest', self::projectPath('tests/Support/views'));
        $registry = new SectionRegistry();
        $registry->register(ShellProbeSection::class);
        $registry->register(TemplateProbeSection::class);

        return new SectionRenderer($registry);
    }

    private static function doc(array ...$nodes): array
    {
        return ['version' => 3, 'sections' => $nodes];
    }

    private static function shell(string $id, string $title = 'Hello'): array
    {
        return ['id' => $id, 'type' => 'probe.shell', 'variant' => 'default', 'settings' => ['title' => $title]];
    }

    public function test_shell_block_gets_the_light_wrapper(): void
    {
        $html = $this->renderer()->render(self::doc(self::shell('s_1')), new SectionContext());

        self::assertStringStartsWith(
            '<div class="fs-shell fs-v-default" id="s_1" data-fs-id="s_1" data-fs-block="probe.shell" style="display:contents">',
            $html,
        );
        self::assertStringNotContainsString('<section', $html);
        self::assertStringNotContainsString('data-fs-', substr($html, (int) strpos($html, '>')));
    }

    public function test_not_shown_renders_nothing(): void
    {
        self::assertSame('', $this->renderer()->render(self::doc(self::shell('s_1', 'hide')), new SectionContext()));
    }

    public function test_shell_only_render_leaves_section_styles_for_the_page(): void
    {
        $renderer = $this->renderer();

        $frame = $renderer->render(self::doc(self::shell('s_1')), new SectionContext());
        self::assertStringNotContainsString('rel="stylesheet"', $frame);
        self::assertNotTrue(request()->attributes->get(SectionRenderer::STYLES_ATTRIBUTE));

        $page = $renderer->render(self::doc([
            'id' => 's_2',
            'type' => 'probe.tpl',
            'variant' => 'default',
            'settings' => ['title' => 'x'],
        ]), new SectionContext());
        self::assertStringContainsString('rel="stylesheet"', $page);
    }
}
