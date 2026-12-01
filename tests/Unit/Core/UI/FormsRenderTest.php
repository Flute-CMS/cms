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
use PHPUnit\Framework\Attributes\DataProvider;

final class FormsRenderTest extends FluteTestCase
{
    private string $tmp;

    protected function setUp(): void
    {
        parent::setUp();
        $this->tmp = sys_get_temp_dir() . '/flute-forms-' . bin2hex(random_bytes(6));
        @mkdir($this->tmp . '/main', 0o777, true);
        file_put_contents($this->tmp . '/main/icon-stub.blade.php', '<svg data-icon-stub {{ $attributes }}></svg>');
    }

    protected function tearDown(): void
    {
        Component::forgetFactory();
        Component::flushCache();
        Facade::clearResolvedInstances();
        IlluminateContainer::setInstance(null);
        $this->rrmdir($this->tmp);
        parent::tearDown();
    }

    public static function formProvider(): array
    {
        return [
            'legacy auth input' => [
                '<x-forms.field><x-forms.label for="email" required>Email</x-forms.label><x-fields.input name="email" value="a@b.c" required /></x-forms.field>',
                [
                    '<fieldset',
                    'fieldset__field fieldset__field_group',
                    'label label--required',
                    'text-field textfield',
                    'class="input-group"',
                    'class="input-group__input"',
                    'name="email"',
                    'value="a@b.c"',
                    'data-field-error="email"',
                    'class="field-error"',
                ],
            ],
            'profile password input' => [
                '<x-fields.input type="password" name="password" />',
                ['text-field textfield', 'input-group', 'data-password-toggle', 'input__toggle-btn'],
            ],
            'module table search input' => [
                '<x-fields.input type="search" name="search" placeholder="Search" />',
                [
                    'search-field',
                    'search-field__group',
                    'search-field__input',
                    'data-slot="search-field-input"',
                    'search-field__clear-button',
                    'data-slot="close-button-icon"',
                ],
            ],
            'number input' => [
                '<x-fields.input type="number" name="amount" min="1" />',
                [
                    'number-field',
                    'number-field__group',
                    'number-field__decrement-button',
                    'number-field__input',
                    'data-slot="number-field-input"',
                    'number-field__increment-button',
                    'data-slot="number-field-decrement-button-icon"',
                    'data-slot="number-field-increment-button-icon"',
                ],
            ],
            'legacy input description' => [
                '<x-fields.input name="email" description="Help text" />',
                [
                    'data-slot="input-group-input"',
                    'aria-describedby="field-description-email-',
                    'id="field-description-email-',
                    'data-slot="description"',
                    'Help text',
                ],
            ],
            'filepond input stays native' => [
                '<x-fields.input type="file" name="avatar[]" filePond :filePondOptions="[\'files\'=>[[\'source\'=>\'/a.png\'], \'/b.png\']]" accept="image/png" max-size="5MB" min-size="1KB" max-files="2" />',
                [
                    'data-upload',
                    'data-filepond-clear="avatar[]"',
                    'data-default-files=\'[&quot;/a.png&quot;,&quot;/b.png&quot;]\'',
                    'data-accept="image/png"',
                    'data-max-size="5MB"',
                    'data-min-size="1KB"',
                    'data-max-files="2"',
                    'input__field',
                ],
            ],
            'select preserves legacy contracts' => [
                '<x-fields.select name="role" :options="[\'user\'=>\'User\',\'admin\'=>\'Admin\']" yoyo allowAdd :datalist="[\'Editor\']" :searchThreshold="1" />',
                [
                    'select',
                    'yoyo',
                    'list="datalist-role"',
                    '<datalist id="datalist-role">',
                    'value="Editor"',
                    'name="role"',
                ],
            ],
            'select with a search field' => [
                '<x-fields.select name="map" :options="[\'a\'=>\'Mirage\',\'b\'=>\'Inferno\']" searchable />',
                ['data-choice-search', 'select__search-input', 'data-choice-empty'],
            ],
            'textarea' => ['<x-fields.textarea name="bio">Text</x-fields.textarea>', ['textarea', 'name="bio"']],
            'checkbox' => [
                '<x-fields.checkbox name="terms" label="Terms" checked />',
                ['checkbox', 'checkbox__control', 'Terms'],
            ],
            'switch' => ['<x-fields.toggle name="news" label="News" checked />', ['switch', 'switch__control', 'News']],
            'radio group' => [
                '<x-radio-group name="plan" legend="Plan"><x-radio-group-item value="pro" label="Pro" checked /></x-radio-group>',
                ['radio-group', 'radio', 'name="plan"'],
            ],
            'otp' => [
                '<x-fields.otp-input name="code" :length="4" />',
                [
                    'otp-input-wrapper input-otp',
                    'otp-input input-otp__group',
                    'otp-input__field input-otp__slot',
                    'data-slot="input-otp-slot"',
                    'data-otp-index="3"',
                    'type="hidden" name="code"',
                    'class="field-error" data-slot="field-error" data-field-error="code"',
                ],
            ],
            'shared field primitives' => [
                '@include(\'ui::components.close-button\', [\'slot\' => \'×\'])@include(\'ui::components.description\', [\'slot\' => \'Hint\'])@include(\'ui::components.error-message\', [\'slot\' => \'Error\'])@include(\'ui::components.field-error\', [\'field\' => \'email\', \'slot\' => \'Invalid\'])@include(\'ui::components.label\', [\'for\' => \'email\', \'slot\' => \'Email\'])@include(\'ui::components.fieldset\', [\'slot\' => \'Field\'])',
                [
                    'close-button close-button--default',
                    'description',
                    'error-message',
                    'field-error',
                    'data-slot="field-error"',
                    'data-field-error="email"',
                    'data-slot="label"',
                    'fieldset__field fieldset__field_group',
                ],
            ],
            'exact input views exist before Wave 7 registration' => [
                '@include(\'ui::components.input\', [\'name\' => \'plain\', \'value\' => \'one\'])@include(\'ui::components.textfield\', [\'name\' => \'title\', \'value\' => \'Text\', \'label\' => \'Title\', \'description\' => \'Title help\'])@include(\'ui::components.number-field\', [\'name\' => \'amount\', \'value\' => 2, \'disabled\' => true])@include(\'ui::components.search-field\', [\'name\' => \'query\', \'value\' => \'Search\'])@include(\'ui::components.input-otp\', [\'name\' => \'exact_otp\', \'length\' => 2, \'value\' => \'42\'])',
                [
                    'class="input"',
                    'data-slot="input"',
                    'name="plain" value="one"',
                    'class="textfield"',
                    'data-field-root',
                    'data-field-group',
                    'class="input-group__input"',
                    'name="title"',
                    'aria-describedby="field-description-title-',
                    'id="field-description-title-',
                    'class="number-field"',
                    'number-field__group',
                    'number-field__decrement-button',
                    'data-slot="number-field-input"',
                    'number-field__input',
                    'name="amount"',
                    'disabled',
                    'class="search-field"',
                    'search-field__group',
                    'data-slot="search-field-search-icon"',
                    'data-slot="search-field-input"',
                    'search-field__input',
                    'search-field__clear-button',
                    'name="query"',
                    'class="input-otp otp-input-wrapper"',
                    'class="input-otp__group otp-input"',
                    'class="input-otp__slot otp-input__field"',
                    'name="exact_otp"',
                    'value="42"',
                ],
            ],
            'exact invalid and disabled state' => [
                '@include(\'ui::components.textfield\', [\'name\' => \'bad\', \'invalid\' => true, \'disabled\' => true])',
                [
                    'data-disabled="true"',
                    'data-invalid="true"',
                    'aria-invalid="true"',
                    'aria-errormessage="field-error-bad-',
                    'aria-describedby="field-error-bad-',
                    'role="alert"',
                    'aria-live="polite"',
                ],
            ],
            'fieldset escapes scalar label' => [
                '@include(\'ui::components.fieldset\', [\'label\' => \'<b>Unsafe</b>\', \'slot\' => \'Field\'])',
                ['&lt;b&gt;Unsafe&lt;/b&gt;', 'fieldset__legend'],
            ],
            'fieldset renders trusted rich label' => [
                '@include(\'ui::components.fieldset\', [\'label\' => new \\Illuminate\\Support\\HtmlString(\'<b>Safe</b>\'), \'slot\' => \'Field\'])',
                ['<b>Safe</b>', 'fieldset__legend'],
            ],
            'field and label' => [
                '<x-forms.field><x-forms.label for="email" required>Email</x-forms.label></x-forms.field>',
                [
                    '<fieldset',
                    'fieldset__field fieldset__field_group',
                    'label label--required',
                    'data-slot="label"',
                    'Email',
                ],
            ],
            'native controls' => [
                '<x-fields.input type="date" name="day" /><x-fields.input type="color" name="tone" value="#ABC" data-probe="color" /><x-fields.input type="range" name="volume" data-probe="range" />',
                [
                    'class="date-picker"',
                    'data-date-input="date"',
                    'type="hidden" name="day"',
                    'color-field',
                    'type="color"',
                    'value="#aabbcc"',
                    'data-probe="color"',
                    'class="slider"',
                    'type="range" name="volume"',
                    'data-probe="range"',
                ],
            ],
            'color controls' => [
                '@include(\'ui::components.color-field\', [\'name\' => \'tone\', \'value\' => \'#ABC\', \'label\' => \'Tone\'])@include(\'ui::components.color-area\', [\'value\' => \'#336699\'])@include(\'ui::components.color-slider\', [\'value\' => 180])@include(\'ui::components.color-swatch\', [\'value\' => \'#fff\'])@include(\'ui::components.color-swatch-picker\', [\'name\' => \'preset\', \'colors\' => [[\'value\'=>\'#f00\',\'label\'=>\'Red\'], \'#0f0\'], \'value\' => \'#ff0000\', \'readOnly\' => true])@include(\'ui::components.color-input-group\', [\'name\' => \'hex\', \'value\' => \'#ABC\'])@include(\'ui::components.color-picker\', [\'name\' => \'picked\', \'value\' => \'#123456\', \'label\' => \'Pick\'])',
                [
                    'class="color-field"',
                    'type="color"',
                    'value="#aabbcc"',
                    'data-ui-color-area',
                    'data-hue="210"',
                    'aria-valuenow="50"',
                    'aria-valuetext="Saturation 50%, lightness 40%"',
                    'class="color-slider"',
                    'class="color-swatch color-swatch--circle',
                    '--color-swatch-current:#ffffff',
                    'class="color-swatch-picker',
                    'role="radiogroup"',
                    'aria-label="Red"',
                    'type="hidden" name="preset" value="#ff0000"',
                    'class="color-input-group"',
                    'data-ui-color-picker',
                    'aria-haspopup="dialog"',
                    'data-color-picker-popover',
                    'name="picked" value="#123456"',
                ],
            ],
            'native autocomplete fallback' => [
                '<x-autocomplete name="server" :options="[\'Alpha\']" required invalid /><x-date-picker name="day" value="2026-07-14" label="Day" />',
                [
                    'class="autocomplete__trigger"',
                    'list="autocomplete-server-options"',
                    '<datalist',
                    'value="Alpha"',
                    'required',
                    'aria-invalid="true"',
                    'type="date"',
                ],
            ],
            'controlled autocomplete and combo box' => [
                '<x-autocomplete name="server" overlay :options="[[\'value\'=>\'a\',\'label\'=>\'Alpha\'], [\'value\'=>\'b\',\'label\'=>\'Bravo\', \'disabled\'=>true]]" value="a" />@include(\'ui::components.combo-box\', [\'name\'=>\'region\', \'label\'=>\'Region\', \'options\'=>[[\'value\'=>\'eu\',\'label\'=>\'Europe\'], [\'value\'=>\'us\',\'label\'=>\'United States\', \'disabled\'=>true]], \'value\'=>\'eu\'])',
                [
                    'data-ui-choice="autocomplete"',
                    'class="autocomplete__filter"',
                    'role="combobox"',
                    'aria-controls="autocomplete-server-listbox"',
                    'class="list-box"',
                    'role="listbox"',
                    'data-value="a"',
                    'aria-selected="true"',
                    'data-disabled="true"',
                    'hidden',
                    'name="server"',
                    'class="combo-box"',
                    'data-slot="label"',
                    'class="combo-box__input-group"',
                    'class="combo-box__trigger"',
                    'data-slot="combo-box-trigger-default-icon"',
                    'aria-controls="combo-box-region-listbox"',
                    'name="region"',
                ],
            ],
            // The today-indicator has its own time-independent test; this grid is fixed in time.
            'calendar value and 42-cell grid' => [
                '<x-calendar name="day" selected="2026-07-03" :disabled-dates="[\'2026-07-04\']" />',
                [
                    'data-ui-calendar',
                    'class="calendar__header"',
                    'calendar__nav-button',
                    'calendar-year-picker__trigger',
                    'class="calendar__grid-header"',
                    'class="calendar__heading"',
                    'data-value="2026-07-03" data-selected="true"',
                    'data-value="2026-07-04" data-selected="false" aria-selected="false" tabindex="-1"',
                    'name="day" value="2026-07-03"',
                ],
            ],
            'range calendar normalized values' => [
                '<x-range-calendar name="range" start="2026-07-05" end="2026-07-02" />',
                [
                    'data-ui-range-calendar',
                    'class="range-calendar__header"',
                    'range-calendar__nav-button',
                    'class="range-calendar__grid-header"',
                    'class="range-calendar__cell-button"',
                    'data-value="2026-07-02" data-selected="true"',
                    'data-selection-start="true"',
                    'data-selection-end="true"',
                    'name="range[start]" value="2026-07-02"',
                    'name="range[end]" value="2026-07-05"',
                ],
            ],
            'exact date and time fields' => [
                '<x-date-field name="day" value="2026-07-14" label="Day" description="Pick day" invalid /><x-time-field name="time" value="09:30" label="Time" disabled />',
                [
                    'class="date-picker date-field"',
                    'class="date-input-group"',
                    'data-date-input="date"',
                    'data-date-picker-trigger',
                    'type="hidden" name="day" value="2026-07-14"',
                    '<noscript><input type="date"',
                    'data-invalid="true"',
                    'aria-invalid="true"',
                    'class="time-field"',
                    'data-date-input="time"',
                    '<noscript><input type="time"',
                    'name="time"',
                    'value="09:30"',
                    'disabled',
                ],
            ],
            'date picker controlled popover' => [
                '<x-date-picker name="day" value="2026-07-14" label="Day" calendar />',
                [
                    'class="date-picker"',
                    'date-input-group__input',
                    'data-date-picker-trigger',
                    'aria-expanded="false"',
                    'class="date-picker__trigger-indicator"',
                    'class="date-picker__popover"',
                    'data-date-picker-popover',
                    'role="dialog"',
                    'data-value="2026-07-14"',
                ],
            ],
            'date range picker serialized values' => [
                '<x-date-range-picker name="trip" start="2026-07-14" end="2026-07-18" label="Trip" calendar invalid />',
                [
                    'class="date-range-picker"',
                    'slot="start"',
                    'name="trip[start]"',
                    'value="2026-07-14"',
                    'class="date-range-picker__range-separator"',
                    'slot="end"',
                    'name="trip[end]"',
                    'value="2026-07-18"',
                    'data-date-range-picker-trigger',
                    'class="date-range-picker__popover"',
                    'data-ui-range-calendar',
                    'data-invalid="true"',
                ],
            ],
            'toggle value' => [
                '<x-toggle-button name="feature" selected>Feature</x-toggle-button>',
                ['data-ui-toggle', 'aria-pressed="true"', 'name="feature" value="1"'],
            ],
            'menu trigger and popover' => [
                '<x-menu label="Actions"><button class="menu__item" role="menuitem">Edit</button></x-menu>',
                [
                    'data-ui-menu',
                    'class="ui-menu"',
                    'aria-haspopup="menu"',
                    'aria-expanded="false"',
                    'class="menu__popover popover"',
                    'role="menu"',
                    'role="menuitem"',
                ],
            ],
        ];
    }

    #[DataProvider('formProvider')]
    public function test_form_component_renders_kit_markup(string $markup, array $needles): void
    {
        $blade = $this->makeBlade();
        file_put_contents($this->tmp . '/main/probe.blade.php', $markup);
        $html = trim($blade->render('probe'));

        foreach ($needles as $needle) {
            self::assertStringContainsString($needle, $html, "form output missing: {$needle}\n{$html}");
        }
    }

    public function test_calendar_marks_the_real_today_cell(): void
    {
        $today = new \DateTimeImmutable('today');

        $blade = $this->makeBlade();
        file_put_contents(
            $this->tmp . '/main/probe.blade.php',
            '<x-calendar name="day" month="' . $today->format('Y-m') . '" />',
        );
        $html = trim($blade->render('probe'));

        self::assertStringContainsString('class="calendar__cell-indicator"', $html);
        self::assertStringContainsString('data-value="' . $today->format('Y-m-d') . '"', $html);
        self::assertStringContainsString('data-today="true"', $html);
    }

    public function test_calendar_heading_and_weekdays_follow_the_site_language(): void
    {
        $locale = \Carbon\Carbon::getLocale();
        \Carbon\Carbon::setLocale('ru');

        try {
            $blade = $this->makeBlade();
            file_put_contents($this->tmp . '/main/probe.blade.php', '<x-calendar name="day" month="2026-11-01" />');
            $html = trim($blade->render('probe'));
        } finally {
            \Carbon\Carbon::setLocale($locale);
        }

        self::assertStringContainsString('data-calendar-year-label>ноябрь 2026</span>', $html);
        self::assertStringContainsString(
            'scope="col">пн</th><th class="calendar__header-cell" scope="col">вт</th>',
            $html,
        );
    }

    public function test_field_error_ids_are_unique_for_repeated_names(): void
    {
        $blade = $this->makeBlade();
        file_put_contents(
            $this->tmp . '/main/probe.blade.php',
            '<x-fields.input name="email" /><x-fields.input name="email" />',
        );
        $html = $blade->render('probe');

        preg_match_all('/id="(field-error-email-[^"]+)"/', $html, $ids);
        self::assertCount(2, array_unique($ids[1]));
    }

    public function test_numbered_field_ids_are_unique_for_repeated_names(): void
    {
        $blade = $this->makeBlade();
        foreach ([
            'search-field',
            'textfield',
            'number-field',
            'switch',
            'input-otp',
            'fields.checkbox',
            'fields.textarea',
            'fields.input',
        ] as $alias) {
            $view = 'probe-' . str_replace('.', '-', $alias);
            file_put_contents(
                $this->tmp . '/main/' . $view . '.blade.php',
                str_repeat('<x-' . $alias . ' name="q" invalid />', 3),
            );
            $html = $blade->render($view);

            preg_match_all('/id="(field-error-q-[^"]+)"/', $html, $ids);
            self::assertCount(3, $ids[1], $alias);
            self::assertCount(3, array_unique($ids[1]), $alias . ': ' . implode(', ', $ids[1]));
        }
    }

    public function test_checkbox_caller_id_and_class_stay_on_the_input_only(): void
    {
        $blade = $this->makeBlade();
        file_put_contents(
            $this->tmp . '/main/probe.blade.php',
            '<x-fields.checkbox name="agree" id="lk-agree" class="probe-class" />',
        );
        $html = $blade->render('probe');

        self::assertSame(1, substr_count($html, 'id="lk-agree"'), $html);
        self::assertStringNotContainsString('probe-class', preg_replace('/<input[^>]*>/', '', $html));
    }

    public function test_menu_ids_are_unique_and_match_their_triggers(): void
    {
        $blade = $this->makeBlade();
        file_put_contents(
            $this->tmp . '/main/probe.blade.php',
            '<x-menu label="Actions"><button role="menuitem">One</button></x-menu><x-menu label="Actions"><button role="menuitem">Two</button></x-menu>',
        );
        $html = $blade->render('probe');

        preg_match_all('/aria-controls="([^"]+)"/', $html, $controls);
        preg_match_all('/class="menu__popover popover" id="([^"]+)"/', $html, $ids);
        self::assertCount(2, array_unique($ids[1]));
        self::assertSame($ids[1], $controls[1]);
    }

    public function test_menu_explicit_id_is_preserved(): void
    {
        $blade = $this->makeBlade();
        file_put_contents(
            $this->tmp . '/main/probe.blade.php',
            '<x-menu id="actions-menu" label="Actions"><button role="menuitem">One</button></x-menu>',
        );
        $html = $blade->render('probe');

        self::assertStringContainsString('aria-controls="actions-menu"', $html);
        self::assertStringContainsString('id="actions-menu" data-placement="bottom" role="menu"', $html);
    }

    private function makeBlade(): Blade
    {
        Component::forgetFactory();
        Component::flushCache();
        Facade::clearResolvedInstances();
        $container = new Container();
        IlluminateContainer::setInstance($container);
        $blade = new Blade([$this->tmp . '/main'], $this->tmp . '/cache-' . bin2hex(random_bytes(4)), $container);
        $container->bind(FactoryContract::class, static fn() => $container->get('view'));
        $blade->addNamespace(
            UIKitServiceProvider::VIEW_NAMESPACE,
            dirname(__DIR__, 4) . '/app/Core/UI/Resources/views',
        );
        UIKitServiceProvider::registerCoreComponents($blade, UIKitServiceProvider::coreComponents());
        require_once dirname(__DIR__, 3) . '/Support/blade-helpers.php';
        $blade->compiler()->component('icon-stub', 'icon');

        return $blade;
    }

    private function rrmdir(string $dir): void
    {
        if (!is_dir($dir)) {
            return;
        }
        foreach (scandir($dir) ?: [] as $item) {
            if ($item === '.' || $item === '..') {
                continue;
            }
            $path = $dir . '/' . $item;
            is_dir($path) ? $this->rrmdir($path) : @unlink($path);
        }
        @rmdir($dir);
    }
}
