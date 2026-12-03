<?php

declare(strict_types = 1);

namespace Flute\Core\UI;

use Flute\Core\Router\Annotations\Route;
use Flute\Core\Support\BaseController;
use Flute\Core\UI\Providers\UIKitServiceProvider;
use Symfony\Component\HttpFoundation\Response;

/** Dev-only public showcase for the core UI kit aliases. */
final class UIKitCatalogController extends BaseController
{
    #[Route(uri: '/_dev/ui-kit', methods: ['GET'], name: 'dev.ui_kit')]
    public function index(): Response
    {
        return $this->render('ui::catalog', [
            'manifest' => UIKitServiceProvider::coreComponents(),
            'upstream' => UIKitServiceProvider::upstreamComponents(),
        ]);
    }

    #[Route(uri: '/_dev/ui-kit/components', methods: ['GET'], name: 'dev.ui_kit.components')]
    public function components(): Response
    {
        return $this->render('ui::components-gallery', ['groups' => self::gallery()]);
    }

    #[Route(uri: '/_dev/ui-kit/c/{alias}', methods: ['GET'], name: 'dev.ui_kit.component')]
    public function component(string $alias): Response
    {
        foreach (self::gallery() as $category => [$label, $entries]) {
            foreach ($entries as [$entryAlias, $title]) {
                if ($entryAlias === $alias) {
                    return $this->render('ui::component-detail', [
                        'alias' => $alias,
                        'title' => $title,
                        'category' => $category,
                        'hasDocs' => view()->exists('ui::_docs.' . $alias),
                    ]);
                }
            }
        }

        return response()->make('', Response::HTTP_NOT_FOUND);
    }

    private function render(string $view, array $data): Response
    {
        if (function_exists('is_cli') && is_cli() || !function_exists('is_development') || !is_development()) {
            return response()->make('', Response::HTTP_NOT_FOUND);
        }

        return response()->make((string) view($view, $data), Response::HTTP_OK, [
            'Content-Type' => 'text/html; charset=UTF-8',
            'Cache-Control' => 'no-store',
        ]);
    }

    /**
     * The "All Components" gallery: category => [label, [[alias, title], ...]].
     *
     * @return array<string, array{0: string, 1: array<int, array{0: string, 1: string}>}>
     */
    public static function gallery(): array
    {
        return [
            'forms' => [
                'Forms',
                [
                    ['button',              'Button'],
                    ['button-group',        'ButtonGroup'],
                    ['toggle-button',       'ToggleButton'],
                    ['toggle-button-group', 'ToggleButtonGroup'],
                    ['close-button',        'CloseButton'],
                    ['fields.input',        'Input'],
                    ['textfield',           'TextField'],
                    ['search-field',        'SearchField'],
                    ['fields.textarea',     'TextArea'],
                    ['number-field',        'NumberField'],
                    ['input-group',         'InputGroup'],
                    ['fields.otp-input',    'InputOTP'],
                    ['fields.select',       'Select'],
                    ['autocomplete',        'Autocomplete'],
                    ['combo-box',           'ComboBox'],
                    ['fields.checkbox',     'Checkbox'],
                    ['checkbox-group',      'CheckboxGroup'],
                    ['radio-group',         'RadioGroup'],
                    ['fields.toggle',       'Switch'],
                    ['slider',              'Slider'],
                    ['forms.field',         'Field'],
                    ['fieldset',            'Fieldset'],
                    ['forms.label',         'Label'],
                    ['description',         'Description'],
                    ['field-error',         'FieldError'],
                ],
            ],
            'display' => [
                'Display',
                [
                    ['alert',      'Alert'],
                    ['avatar',     'Avatar'],
                    ['badge',      'Badge'],
                    ['bot-avatar', 'BotAvatar'],
                    ['chip',       'Chip'],
                    ['dropdown',   'Dropdown'],
                    ['kbd',        'Kbd'],
                    ['listbox',    'Listbox'],
                    ['notice',     'Notice'],
                    ['popover',    'Popover'],
                    ['skeleton',   'Skeleton'],
                    ['spinner',    'Spinner'],
                    ['table',      'Table'],
                    ['tag-group',  'TagGroup'],
                    ['toast',      'Toast'],
                    ['tooltip',    'Tooltip'],
                    ['typography', 'Typography'],
                ],
            ],
            'data' => [
                'Data',
                [
                    ['facts',           'Facts'],
                    ['timeline',        'Timeline'],
                    ['relative-time',   'RelativeTime'],
                    ['copy-value',      'CopyValue'],
                    ['applied-filters', 'AppliedFilters'],
                    ['duration-field',  'DurationField'],
                    ['meter',           'Meter'],
                    ['table-stack',     'Table (stack)'],
                ],
            ],
            'layout' => [
                'Layout',
                [
                    ['accordion',    'Accordion'],
                    ['alert-dialog', 'AlertDialog'],
                    ['card',         'Card'],
                    ['disclosure',   'Disclosure'],
                    ['drawer',       'Drawer'],
                    ['modal',        'Modal'],
                    ['separator',    'Separator'],
                    ['surface',      'Surface'],
                    ['tabs',         'Tabs'],
                    ['toolbar',      'Toolbar'],
                ],
            ],
            'navigation' => [
                'Navigation',
                [
                    ['breadcrumbs', 'Breadcrumbs'],
                    ['link',        'Link'],
                    ['pagination',  'Pagination'],
                ],
            ],
            'date-time' => [
                'Date & Time',
                [
                    ['calendar',          'Calendar'],
                    ['range-calendar',    'RangeCalendar'],
                    ['date-picker',       'DatePicker'],
                    ['date-range-picker', 'DateRangePicker'],
                    ['date-field',        'DateField'],
                    ['time-field',        'TimeField'],
                ],
            ],
            'colors' => [
                'Colors',
                [
                    ['color-area',          'ColorArea'],
                    ['color-field',         'ColorField'],
                    ['color-picker',        'ColorPicker'],
                    ['color-slider',        'ColorSlider'],
                    ['color-swatch',        'ColorSwatch'],
                    ['color-swatch-picker', 'ColorSwatchPicker'],
                ],
            ],
        ];
    }
}
