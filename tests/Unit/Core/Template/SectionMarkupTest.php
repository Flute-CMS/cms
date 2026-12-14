<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Template;

use Flute\Core\Template\Concerns\TemplateCore\HandlesSections;
use Illuminate\Events\Dispatcher;
use Illuminate\Filesystem\Filesystem;
use Illuminate\View\Engines\EngineResolver;
use Illuminate\View\Engines\PhpEngine;
use Illuminate\View\Factory;
use Illuminate\View\FileViewFinder;
use PHPUnit\Framework\TestCase;

final class SectionMarkupTest extends TestCase
{
    public function test_nested_views_see_resolved_pushes_and_later_views_see_new_pushes(): void
    {
        $template = new class {
            use HandlesSections;

            private array $sectionPushes = [];

            private bool $resolvingSections = false;

            private ?bool $partialAnswer = null;

            private array $assetUrls = [];

            private array $loadedStyles = [];

            private array $loadedScripts = [];

            public function markup(): array
            {
                return $this->sectionMarkup();
            }
        };

        self::assertSame([], $template->markup());
        $template->prependToSection('head', 'first');
        $template->prependToSectionDeferred('head', static function () use ($template): string {
            self::assertSame(['head' => 'first'], $template->markup());
            $template->prependToSection('other', 'nested');

            return ' second';
        });

        $resolved = ['head' => 'first second', 'other' => 'nested'];
        self::assertSame($resolved, $template->markup());
        self::assertSame($resolved, $template->markup());

        $template->prependToSection('head', ' third');
        self::assertSame(['head' => 'first second third', 'other' => 'nested'], $template->markup());

        $template->clearSectionPushes();
        self::assertSame([], $template->markup());
    }

    public function test_a_view_failing_inside_a_deferred_item_leaves_the_pages_render_state_alone(): void
    {
        $dir = sys_get_temp_dir() . '/flute-deferred-' . bin2hex(random_bytes(4));
        mkdir($dir);
        file_put_contents($dir . '/broken.php', '<?php throw new \RuntimeException("no such route");');
        file_put_contents(
            $dir . '/page.php',
            '<?php $__env->startPush("scripts"); ?>a<?php echo implode("", $template->markup()); ?>b<?php $__env->stopPush(); ?>'
            . 'page[<?php echo $__env->yieldPushContent("scripts"); ?>]',
        );
        $resolver = new EngineResolver();
        $resolver->register('php', static fn(): PhpEngine => new PhpEngine(new Filesystem()));
        $factory = new Factory($resolver, new FileViewFinder(new Filesystem(), [$dir]), new Dispatcher());

        $template = new class($factory) {
            use HandlesSections;

            private array $sectionPushes = [];

            private bool $resolvingSections = false;

            private ?bool $partialAnswer = null;

            private array $assetUrls = [];

            private array $loadedStyles = [];

            private array $loadedScripts = [];

            public function __construct(
                protected Factory $viewFactory,
            ) {
            }

            public function markup(): array
            {
                return $this->sectionMarkup();
            }
        };
        // The template helpers swallow a failed view and answer with nothing.
        $template->prependToSectionDeferred('footer-a', static function () use ($factory): string {
            try {
                return $factory->make('broken')->render();
            } catch (\Throwable) {
                return '';
            }
        });
        $template->prependToSection('footer-c', '-kept-');

        try {
            self::assertSame('page[a-kept-b]', $factory->make('page', ['template' => $template])->render());
        } finally {
            unlink($dir . '/broken.php');
            unlink($dir . '/page.php');
            rmdir($dir);
        }
    }
}
