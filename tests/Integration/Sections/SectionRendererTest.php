<?php

namespace Flute\Tests\Integration\Sections;

use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Sections\Renderer\SectionRenderer;
use Flute\Core\Modules\Sections\Sections\Section;
use Flute\Core\Modules\Sections\Sections\SectionContext;
use Flute\Core\Modules\Sections\Sections\SectionRegistry;
use Flute\Core\Template\Template;
use Flute\Tests\Support\IntegrationTestCase;
use Flute\Tests\Support\Sections\DisabledProbeSection;
use Flute\Tests\Support\Sections\EmptyLiveProbeSection;
use Flute\Tests\Support\Sections\LiveProbeSection;
use Flute\Tests\Support\Sections\PlaceholderProbeSection;
use Flute\Tests\Support\Sections\ThrowingLiveProbeSection;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;

/**
 * Renderer cache contract: siteContext keys the cache, empty live results are not cached, provider errors cache for errorTtl;
 * preview uses the declared placeholder and never calls the live source.
 */
#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class SectionRendererTest extends IntegrationTestCase
{
    public function test_live_data_is_cached_per_site_context(): void
    {
        $app = $this->bootApp('/');
        $app->get(Template::class)->addNamespace('sectest', self::projectPath('tests/Support/views'));

        $settings = ['title' => 'T', 'salt' => bin2hex(random_bytes(3))];
        $key = SectionRenderer::dataCacheKey(LiveProbeSection::class, $settings, 'main', LocaleText::currentLocale());
        $keyAlt = SectionRenderer::dataCacheKey(LiveProbeSection::class, $settings, 'alt', LocaleText::currentLocale());
        cache()->delete($key);
        cache()->delete($keyAlt);

        LiveProbeSection::$calls = 0;
        $renderer = new SectionRenderer($this->registry(LiveProbeSection::class));
        $doc = ['sections' => [['id' => 's_live01', 'type' => 'live-probe', 'settings' => $settings]]];

        $first = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC, 'main'));
        self::assertStringContainsString('marker=live-1', $first);
        self::assertSame(1, LiveProbeSection::$calls);

        $second = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC, 'main'));
        self::assertStringContainsString('marker=live-1', $second);
        self::assertSame(1, LiveProbeSection::$calls);

        $third = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC, 'alt'));
        self::assertStringContainsString('marker=live-2', $third);
        self::assertSame(2, LiveProbeSection::$calls);

        self::assertSame(['marker' => 'live-1'], cache()->get($key));
        self::assertSame(['marker' => 'live-2'], cache()->get($keyAlt));

        cache()->delete($key);
        cache()->delete($keyAlt);
    }

    public function test_empty_live_result_is_not_cached(): void
    {
        $app = $this->bootApp('/');
        $app->get(Template::class)->addNamespace('sectest', self::projectPath('tests/Support/views'));

        $settings = ['title' => 'T', 'salt' => bin2hex(random_bytes(3))];
        $key = SectionRenderer::dataCacheKey(
            EmptyLiveProbeSection::class,
            $settings,
            'main',
            LocaleText::currentLocale(),
        );
        cache()->delete($key);

        EmptyLiveProbeSection::$calls = 0;
        $renderer = new SectionRenderer($this->registry(EmptyLiveProbeSection::class));
        $doc = ['sections' => [['id' => 's_empty1', 'type' => 'empty-live-probe', 'settings' => $settings]]];

        $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC, 'main'));
        $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC, 'main'));

        self::assertSame(2, EmptyLiveProbeSection::$calls, 'пустой live-результат не должен кэшироваться');
        self::assertNull(cache()->get($key));
    }

    public function test_provider_error_is_cached_for_error_ttl(): void
    {
        $app = $this->bootApp('/');
        $app->get(Template::class)->addNamespace('sectest', self::projectPath('tests/Support/views'));

        $settings = ['title' => 'T', 'salt' => bin2hex(random_bytes(3))];
        $key = SectionRenderer::dataCacheKey(
            ThrowingLiveProbeSection::class,
            $settings,
            'main',
            LocaleText::currentLocale(),
        );
        cache()->delete($key);
        cache()->delete($key . '.error');

        ThrowingLiveProbeSection::$calls = 0;
        $renderer = new SectionRenderer($this->registry(ThrowingLiveProbeSection::class));
        $doc = ['sections' => [['id' => 's_fail01', 'type' => 'throwing-live-probe', 'settings' => $settings]]];

        $first = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC, 'main'));
        self::assertStringNotContainsString('boom', $first);
        self::assertSame(1, ThrowingLiveProbeSection::$calls);
        self::assertNotNull(cache()->get($key . '.error'), 'ошибка провайдера должна кэшироваться на errorTtl');
        self::assertNull(cache()->get($key), 'при ошибке данные не кэшируются');

        $second = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC, 'main'));
        self::assertStringNotContainsString('boom', $second);
        self::assertSame(1, ThrowingLiveProbeSection::$calls);

        cache()->delete($key . '.error');
    }

    public function test_preview_uses_declared_placeholder_without_live_calls(): void
    {
        $app = $this->bootApp('/');
        $app->get(Template::class)->addNamespace('sectest', self::projectPath('tests/Support/views'));

        PlaceholderProbeSection::$calls = 0;
        $renderer = new SectionRenderer($this->registry(PlaceholderProbeSection::class));
        // salt = a cache key unique to the run (the file cache outlives the process)
        $settings = ['title' => 'T', 'salt' => bin2hex(random_bytes(3))];
        $doc = ['sections' => [['id' => 's_ph0001', 'type' => 'placeholder-probe', 'settings' => $settings]]];

        $html = $renderer->render($doc, new SectionContext(SectionContext::MODE_PREVIEW));
        self::assertStringContainsString('marker=placeholder-xyz', $html);
        self::assertSame(0, PlaceholderProbeSection::$calls, 'preview не должен дёргать живой источник');

        $public = $renderer->render($doc, new SectionContext(SectionContext::MODE_PUBLIC));
        self::assertStringContainsString('marker=real-live', $public);
        self::assertSame(1, PlaceholderProbeSection::$calls);
    }

    public function test_preview_disabled_section_gets_no_data(): void
    {
        $app = $this->bootApp('/');
        $app->get(Template::class)->addNamespace('sectest', self::projectPath('tests/Support/views'));

        DisabledProbeSection::$calls = 0;
        $renderer = new SectionRenderer($this->registry(DisabledProbeSection::class));
        $doc = ['sections' => [['id' => 's_dis001', 'type' => 'disabled-probe', 'settings' => ['title' => 'T']]]];

        $html = $renderer->render($doc, new SectionContext(SectionContext::MODE_PREVIEW));
        self::assertStringContainsString('marker=', $html);
        self::assertStringNotContainsString('marker=real-live', $html);
        self::assertSame(0, DisabledProbeSection::$calls);
    }

    /** @param class-string<Section> $sectionClass */
    private function registry(string $sectionClass): SectionRegistry
    {
        $registry = new SectionRegistry();
        $registry->register($sectionClass);

        return $registry;
    }
}
