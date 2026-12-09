<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\UI;

use Flute\Core\Template\Blade;
use Flute\Core\Template\FluteBladeApplication as Container;
use Flute\Core\UI\Providers\UIKitServiceProvider;
use Flute\Tests\Support\FluteTestCase;
use Illuminate\Container\Container as IlluminateContainer;
use Illuminate\Contracts\View\Factory as FactoryContract;
use Illuminate\Support\Facades\Facade;
use Illuminate\View\Component;

final class DataDisplayRenderTest extends FluteTestCase
{
    private string $tmp;

    public static function setUpBeforeClass(): void
    {
        require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';
    }

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/flute-data-display-' . bin2hex(random_bytes(6));
        @mkdir($this->tmp . '/main', 0o777, true);
    }

    protected function tearDown(): void
    {
        Component::forgetFactory();
        Component::flushCache();
        Facade::clearResolvedInstances();
        IlluminateContainer::setInstance(null);
        exec('rm -rf ' . escapeshellarg($this->tmp));
        parent::tearDown();
    }

    public function test_facts_render_a_definition_list_from_items_and_markup(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-facts columns="2" :items="['Server' => '<b>Public</b>']" id="facts"><x-facts.item label="Player"><i>Nightjar</i></x-facts.item></x-facts>
            BLADE);

        self::assertStringContainsString('<dl class="facts facts--columns-2" id="facts">', $html);
        self::assertStringContainsString(
            '<dt class="facts__label">Server</dt><dd class="facts__value">&lt;b&gt;Public&lt;/b&gt;</dd>',
            $html,
        );
        self::assertStringContainsString(
            '<dt class="facts__label">Player</dt><dd class="facts__value"><i>Nightjar</i></dd>',
            $html,
        );
    }

    public function test_timeline_is_an_ordered_list_with_machine_readable_time(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-timeline><x-timeline.item actor="Kestrel" at="2026-10-01 12:00:00">banned<x-slot:note>Demo attached</x-slot:note></x-timeline.item><x-timeline.item>Expired</x-timeline.item></x-timeline>
            BLADE);

        self::assertStringContainsString('<ol class="timeline">', $html);
        self::assertStringContainsString('<span class="timeline__actor">Kestrel</span> banned', $html);
        self::assertStringContainsString('<div class="timeline__note">Demo attached</div>', $html);
        self::assertSame(1, substr_count($html, '<time '), 'an item without a moment prints no time');
        self::assertMatchesRegularExpression(
            '/<time class="relative-time timeline__time" datetime="2026-10-01T/',
            $html,
        );
    }

    public function test_relative_time_prints_text_for_readers_without_script(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-relative-time :at="1000000000" :now="1000000000 + 3 * 3600" id="past" />
            <x-relative-time :at="1000000000" :now="1000000000 - 2 * 86400" id="future" />
            <x-relative-time mode="remaining" :at="1000000000" :now="1000000000 - 2 * 86400 - 4 * 3600" id="left" />
            <x-relative-time mode="remaining" :at="1000000000" :now="1000000001" id="gone" />
            <x-relative-time mode="elapsed" :at="1000000000" :now="1000000000 + 2 * 3600 + 5 * 60" id="since" />
            <x-relative-time :at="1000000000" :now="1000000000 + 5" id="fresh" />
            <x-relative-time :at="1000000000 - 13 * 86400 - 3 * 3600" :now="1000000000" id="midnights" />
            <x-relative-time :at="null" id="none" />
            BLADE);

        self::assertMatchesRegularExpression('/id="past"[^>]*data-relative-time="relative"\s*>3 hours ago</', $html);
        self::assertMatchesRegularExpression('/id="future"[^>]*>2 days from now</', $html);
        self::assertMatchesRegularExpression('/id="fresh"[^>]*>just now</', $html);
        self::assertMatchesRegularExpression(
            '/id="midnights"[^>]*>14 days ago</',
            $html,
            'days count calendar midnights',
        );
        self::assertMatchesRegularExpression(
            '/id="left"[^>]*data-left="def\.duration\.left"[^>]*>def\.duration\.left( def\.duration\.short\.d 2 def\.duration\.short\.h 4)?</',
            $html,
        );
        self::assertMatchesRegularExpression('/id="gone"[^>]*>def\.duration\.expired</', $html);
        self::assertMatchesRegularExpression(
            '/id="since"[^>]*data-relative-time="elapsed"\s*>[^<]*2[^<]*5[^<]*</',
            $html,
        );
        self::assertStringNotContainsString('id="none"', $html, 'no moment, no element');
        self::assertSame(6, preg_match_all('/datetime="2001-09-0\dT[^"]+"\s+title="[^"]+"/', $html));
    }

    public function test_copy_value_is_a_button_that_carries_the_value(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-copy-value value="STEAM_0:1:42" /><x-copy-value value="connect 10.0.0.1">10.0.0.1</x-copy-value><x-copy-value value="  " />
            BLADE);

        self::assertSame(
            2,
            substr_count($html, '<button type="button" class="copy-value"'),
            'an empty value renders nothing',
        );
        self::assertStringContainsString('data-copy-value="STEAM_0:1:42"', $html);
        self::assertStringContainsString('<span class="copy-value__text">STEAM_0:1:42</span>', $html);
        self::assertStringContainsString('data-copy-value="connect 10.0.0.1"', $html);
        self::assertStringContainsString('<span class="copy-value__text">10.0.0.1</span>', $html);
        self::assertStringContainsString('<span class="copy-value__status" role="status"></span>', $html);
    }

    public function test_applied_filters_build_get_links_that_drop_one_filter_and_the_page(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-applied-filters base="/bans" :query="['q' => 'night jar', 'server' => 2, 'tab' => 'mutes', 'page' => 3]"
                :filters="[['label' => 'Search', 'value' => 'night jar', 'param' => 'q'], ['label' => 'Server', 'value' => 'Public <1>', 'param' => 'server'], ['label' => 'Own', 'value' => 'link', 'href' => '/custom'], ['label' => 'Blank', 'value' => '']]" />
            BLADE);

        self::assertStringContainsString('<nav class="applied-filters" aria-label="def.filters.applied">', $html);
        self::assertStringContainsString(
            'href="/bans?server=2&amp;tab=mutes"',
            $html,
            'removing the search keeps the rest, drops the page',
        );
        self::assertStringContainsString('href="/bans?q=night+jar&amp;tab=mutes"', $html);
        self::assertStringContainsString('href="/custom"', $html);
        self::assertStringContainsString(
            'class="link applied-filters__reset" href="/bans?tab=mutes"',
            $html,
            'reset keeps what is not a filter',
        );
        self::assertStringContainsString('Server: Public &lt;1&gt;', $html);
        self::assertStringNotContainsString('Blank', $html);
        self::assertSame('', trim($this->render('<x-applied-filters base="/bans" :filters="[]" />')));
    }

    public function test_every_required_field_of_an_action_form_is_marked(): void
    {
        $html = $this->render(<<<'BLADE'
            @include('ui::partials.fields', ['idPrefix' => 'a-', 'fields' => [
                new \Flute\Core\Surfaces\Values\Field('where', 'Where', 'select', required: true, options: ['a' => 'A']),
                new \Flute\Core\Surfaces\Values\Field('any', 'Any', 'select', options: ['a' => 'A']),
                new \Flute\Core\Surfaces\Values\Field('term', 'Term', 'duration', required: true),
            ]])
            BLADE);

        self::assertMatchesRegularExpression('/<label class="label label--required"[^>]*for="a-where"/', $html);
        self::assertMatchesRegularExpression('/<label class="label"[^>]*for="a-any"/', $html);
        self::assertMatchesRegularExpression('/<label class="label label--required"[^>]*for="a-term_amount"/', $html);
    }

    public function test_a_select_of_an_action_form_is_the_kit_list_with_a_plain_one_for_no_script(): void
    {
        $html = $this->render(<<<'BLADE'
            @include('ui::partials.fields', ['idPrefix' => 'a-', 'fields' => [
                new \Flute\Core\Surfaces\Values\Field('where', 'Where', 'select', required: true, options: ['a' => 'A', 'b' => 'B'], value: 'b'),
                new \Flute\Core\Surfaces\Values\Field('why', 'Why', 'text', showIf: ['where' => 'a']),
            ]])
            <x-field-error field="why" class="mine" />
            BLADE);

        self::assertStringContainsString('data-ui-choice="select"', $html);
        self::assertStringContainsString('<input type="hidden" name="where" value="b" data-choice-input', $html);
        self::assertMatchesRegularExpression(
            '/<noscript>.*<select name="where"[^>]*>.*<option value="b" selected>/s',
            $html,
        );
        self::assertMatchesRegularExpression('/data-field-if="[^"]*where[^"]*"\s+hidden/', $html);
        self::assertMatchesRegularExpression('/data-field-error="why"\s+class="field-error mine"/', $html);
    }

    public function test_duration_field_works_as_two_plain_fields_and_hides_what_exceeds_the_limit(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-duration-field name="term" label="Term" :value="259200" :presets="[3600, 86400, 2592000]" :max="604800" forever required />
            BLADE);

        self::assertStringContainsString('data-duration-field data-max-seconds="604800"', $html);
        self::assertMatchesRegularExpression(
            '/<input type="number"[^>]*name="term_amount" value="3"[^>]*required/',
            $html,
        );
        self::assertMatchesRegularExpression('/<option value="days"\s+selected/', $html);
        self::assertStringContainsString('<option value="weeks"', $html);
        self::assertStringNotContainsString('<option value="months"', $html, 'a unit above the limit is not offered');
        self::assertStringContainsString('<option value="forever"', $html);
        self::assertMatchesRegularExpression(
            '/<input type="hidden" name="term" value="259200" data-duration-value disabled>/',
            $html,
        );
        self::assertMatchesRegularExpression(
            '/data-duration-presets hidden>/',
            $html,
            'presets need the script, so they start hidden',
        );
        self::assertStringContainsString('data-duration-preset="3600" data-amount="1" data-unit="hours"', $html);
        self::assertStringNotContainsString(
            'data-duration-preset="2592000"',
            $html,
            'a preset above the limit is not offered',
        );
        self::assertStringContainsString('data-duration-preset="0" data-amount="0" data-unit="forever"', $html);
        self::assertStringContainsString('id="term-description"', $html, 'the limit is stated under the field');

        $plain = $this->render('<x-duration-field name="term" :value="0" error="Too long" />');
        self::assertStringNotContainsString('value="forever"', $plain, 'forever is opt-in');
        self::assertStringNotContainsString('data-duration-presets', $plain);
        self::assertMatchesRegularExpression('/name="term_amount" value=""/', $plain);
        self::assertMatchesRegularExpression('/data-invalid="true"/', $plain);
        self::assertMatchesRegularExpression('/data-visible="true"\s*>Too long</', $plain);
    }

    public function test_meter_value_text_and_table_stack_are_opt_in(): void
    {
        $html = $this->render(<<<'BLADE'
            <x-meter :value="2" :max="7" size="sm" value-text="2 days left" /><x-meter :value="2" :max="7" />
            <x-table stack :columns="[['field' => 'a', 'label' => 'Player']]" :rows="[['a' => 'Nightjar']]" />
            <x-table :columns="[['field' => 'a', 'label' => 'Player']]" :rows="[['a' => 'Nightjar']]" />
            BLADE);

        self::assertSame(1, substr_count($html, 'aria-valuetext="2 days left"'));
        self::assertSame(1, substr_count($html, 'table-root--stack'));
        self::assertSame(1, substr_count($html, 'data-label="Player"'), 'a plain table is untouched');
    }

    private function render(string $markup): string
    {
        Component::forgetFactory();
        Component::flushCache();
        Facade::clearResolvedInstances();
        $container = new Container();
        IlluminateContainer::setInstance($container);
        $blade = new Blade([$this->tmp . '/main'], $this->tmp . '/cache-' . bin2hex(random_bytes(4)), $container);
        $container->bind(FactoryContract::class, static fn() => $container->get('view'));
        $blade->addNamespace(UIKitServiceProvider::VIEW_NAMESPACE, self::projectPath('app/Core/UI/Resources/views'));
        UIKitServiceProvider::registerCoreComponents($blade, UIKitServiceProvider::coreComponents());
        file_put_contents($this->tmp . '/main/icon-stub.blade.php', '<i data-icon></i>');
        $blade->compiler()->component('icon-stub', 'icon');
        file_put_contents($this->tmp . '/main/probe.blade.php', $markup);

        return $blade->render('probe');
    }
}
