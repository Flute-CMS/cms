<?php

declare(strict_types = 1);

namespace Flute\Core\UI\Providers;

use DI\Container;
use Flute\Core\Router\Router;
use Flute\Core\Support\AbstractServiceProvider;
use Flute\Core\Template\Blade;
use Flute\Core\Template\ScopedStyles;
use Flute\Core\UI\UIKitCatalogController;

/**
 * Core UI kit: publishes the `ui::` view namespace and registers the kit's `<x-*>` aliases.
 *
 * A theme file at `views/components/<alias>.blade.php` always beats the core alias, whatever the boot order.
 *
 * A newly added theme override stays hidden behind a core alias until the 1h component cache expires or `php flute template:clear` runs.
 */
final class UIKitServiceProvider extends AbstractServiceProvider
{
    /** Core kit view namespace — `ui::components.*`. */
    public const VIEW_NAMESPACE = 'ui';

    /** @mago-ignore analysis:non-existent-class-like */
    public function boot(Container $container): void
    {
        if (!is_installed()) {
            return;
        }

        // Resolving the namespace builds the Template first, so theme overrides are in the compiler before aliases register.
        $this->addNamespace(self::VIEW_NAMESPACE, path('app/Core/UI/Resources/views'));

        $template = template();
        self::registerCoreComponents($template->getBlade(), self::coreComponents());

        $sheets = path('app/Core/UI/Resources/assets/kit/css/components/');
        foreach (self::ON_DEMAND as $scope => $family) {
            ScopedStyles::registerViews(
                $scope,
                array_map(
                    static fn(string $view): string => self::VIEW_NAMESPACE . '::components.' . $view,
                    $family['views'],
                ),
                array_map(static fn(string $css): string => $sheets . $css, $family['css']),
            );
        }

        if (self::shouldRegisterCatalog(
            function_exists('is_cli') && is_cli(),
            function_exists('is_development') && is_development(),
        )) {
            /** @var Router $router */
            $router = $container->get(Router::class); // @mago-expect analysis:invalid-method-access
            $router->registerAttributeRoutesFromClass(UIKitCatalogController::class);
        }
    }

    public static function shouldRegisterCatalog(bool $cli, bool $development): bool
    {
        return !$cli && $development;
    }

    /**
     * Core kit component aliases: `<x-alias>` => namespaced view.
     *
     * @return array<string, string>
     */
    public static function upstreamComponents(): array
    {
        return [
            'close-button' => 'ui::components.close-button',
            'description' => 'ui::components.description',
            'error-message' => 'ui::components.error-message',
            'field-error' => 'ui::components.field-error',
            'label' => 'ui::components.label',
            'accordion' => 'ui::components.accordion',
            'breadcrumbs' => 'ui::components.breadcrumbs',
            'disclosure-group' => 'ui::components.disclosure-group',
            'disclosure' => 'ui::components.disclosure',
            'link' => 'ui::components.link',
            'pagination' => 'ui::components.pagination',
            'tabs' => 'ui::components.tabs',
            'button' => 'ui::components.button',
            'button-group' => 'ui::components.forms.button-group',
            'toggle-button' => 'ui::components.toggle-button',
            'toggle-button-group' => 'ui::components.toggle-button-group',
            'toolbar' => 'ui::components.toolbar',
            'dropdown' => 'ui::components.dropdown',
            'listbox.item' => 'ui::components.listbox.item',
            'listbox.section' => 'ui::components.listbox.section',
            'listbox' => 'ui::components.listbox',
            'menu.item' => 'ui::components.menu.item',
            'menu.section' => 'ui::components.menu.section',
            'menu' => 'ui::components.menu',
            'tag-group' => 'ui::components.tag-group',
            'tag' => 'ui::components.tag',
            'color-area' => 'ui::components.color-area',
            'color-picker' => 'ui::components.color-picker',
            'color-slider' => 'ui::components.color-slider',
            'color-swatch' => 'ui::components.color-swatch',
            'color-swatch-picker' => 'ui::components.color-swatch-picker',
            'color-input-group' => 'ui::components.color-input-group',
            'color-field' => 'ui::components.color-field',
            'slider' => 'ui::components.slider',
            'switch' => 'ui::components.forms.toggle',
            'switch-group' => 'ui::components.switch-group',
            'badge' => 'ui::components.badge',
            'chip' => 'ui::components.chip',
            'table' => 'ui::components.table',
            'alert' => 'ui::components.alert',
            'empty-state' => 'ui::components.empty-state',
            'skeleton' => 'ui::components.skeleton',
            'meter' => 'ui::components.meter',
            'progress-bar' => 'ui::components.progress-bar',
            'progress-circle' => 'ui::components.progress-circle',
            'spinner' => 'ui::components.spinner',
            'toast' => 'ui::components.toast',
            'checkbox-group' => 'ui::components.checkbox-group',
            'checkbox' => 'ui::components.forms.checkbox',
            'fieldset' => 'ui::components.fieldset',
            'input-otp' => 'ui::components.input-otp',
            'input' => 'ui::components.input',
            'input-group' => 'ui::components.input-group',
            'number-field' => 'ui::components.number-field',
            'radio-group' => 'ui::components.forms.radio-group',
            'radio' => 'ui::components.forms.radio-group-item',
            'textfield' => 'ui::components.textfield',
            'search-field' => 'ui::components.search-field',
            'textarea' => 'ui::components.forms.textarea',
            'calendar' => 'ui::components.calendar',
            'range-calendar' => 'ui::components.range-calendar',
            'date-field' => 'ui::components.date-field',
            'time-field' => 'ui::components.time-field',
            'date-input-group' => 'ui::components.date-input-group',
            'date-picker' => 'ui::components.date-picker',
            'date-range-picker' => 'ui::components.date-range-picker',
            'card' => 'ui::components.card',
            'header' => 'ui::components.header',
            'separator' => 'ui::components.separator',
            'surface' => 'ui::components.surface',
            'avatar' => 'ui::components.avatar',
            'alert-dialog' => 'ui::components.alert-dialog',
            'drawer' => 'ui::components.drawer',
            'modal' => 'ui::components.modal',
            'popover' => 'ui::components.popover',
            'tooltip' => 'ui::components.tooltip',
            'combo-box' => 'ui::components.combo-box',
            'select' => 'ui::components.forms.select',
            'autocomplete' => 'ui::components.autocomplete',
            'kbd' => 'ui::components.kbd',
            'typography' => 'ui::components.typography',
            'scroll-shadow' => 'ui::components.scroll-shadow',
        ];
    }

    /**
     * Layered component families loaded only where one of their views renders; their unlayered adapters stay eager.
     */
    private const ON_DEMAND = [
        'kit:color' => [
            'views' => [
                'color-area',
                'color-field',
                'color-input-group',
                'color-picker',
                'color-slider',
                'color-swatch',
                'color-swatch-picker',
            ],
            'css' => [
                'color-area.css',
                'color-picker.css',
                'color-slider.css',
                'color-swatch.css',
                'color-swatch-picker.css',
                'color-input-group.css',
                'color-field.css',
            ],
        ],
        'kit:date' => [
            'views' => [
                'calendar',
                'range-calendar',
                'date-field',
                'time-field',
                'date-input-group',
                'date-picker',
                'date-range-picker',
            ],
            'css' => [
                'calendar.css',
                'range-calendar.css',
                'calendar-year-picker.css',
                'date-field.css',
                'time-field.css',
                'date-input-group.css',
                'date-picker.css',
                'date-range-picker.css',
            ],
        ],
    ];

    /**
     * `components/*` are `@layer components` so theme CSS can override them; the flat files are unlayered adapters and must come last.
     * @return array{components: list<string>, adapters: list<string>}
     */
    public static function styleSheets(): array
    {
        return [
            'components' => [
                'base.css',
                '_animate.css',
                'close-button.css',
                'description.css',
                'error-message.css',
                'field-error.css',
                'label.css',
                'accordion.css',
                'breadcrumbs.css',
                'disclosure-group.css',
                'disclosure.css',
                'link.css',
                'pagination.css',
                'tabs.css',
                'button.css',
                'button-group.css',
                'toggle-button.css',
                'toggle-button-group.css',
                'toolbar.css',
                'dropdown.css',
                'list-box-item.css',
                'list-box-section.css',
                'list-box.css',
                'menu-item.css',
                'menu-section.css',
                'menu.css',
                'tag-group.css',
                'fx.css',
                'tag.css',
                'color-area.css',
                'color-picker.css',
                'color-slider.css',
                'color-swatch.css',
                'color-swatch-picker.css',
                'color-input-group.css',
                'color-field.css',
                'slider.css',
                'switch.css',
                'switch-group.css',
                'badge.css',
                'chip.css',
                'table.css',
                'alert.css',
                'empty-state.css',
                'skeleton.css',
                'meter.css',
                'progress-bar.css',
                'progress-circle.css',
                'spinner.css',
                'toast.css',
                'notice.css',
                'checkbox-group.css',
                'checkbox.css',
                'fieldset.css',
                'input-otp.css',
                'input.css',
                'input-group.css',
                'number-field.css',
                'radio-group.css',
                'radio.css',
                'textfield.css',
                'search-field.css',
                'textarea.css',
                'calendar.css',
                'range-calendar.css',
                'calendar-year-picker.css',
                'date-field.css',
                'time-field.css',
                'date-input-group.css',
                'date-picker.css',
                'date-range-picker.css',
                'card.css',
                'notch.css',
                'header.css',
                'separator.css',
                'surface.css',
                'avatar.css',
                'alert-dialog.css',
                'drawer.css',
                'modal.css',
                'popover.css',
                'tooltip.css',
                'combo-box.css',
                'select.css',
                'autocomplete.css',
                'kbd.css',
                'typography.css',
                'markdown.css',
                'scroll-shadow.css',
                'subject-card.css',
                'comments.css',
                'reactions.css',
                'icon-field.css',
                'legal-consent.css',
                'editor.css',
                'composer.css',
                'mentions.css',
                'data-display.css',
                'duration-field.css',
                'page.css',
            ],
            'adapters' => [
                'overlay.css',
                'popover.css',
                'forms.css',
                'alert.css',
                'accordion.css',
                'tabs.css',
                'menu.css',
                'choice.css',
                'date-picker.css',
                'toggle-button-group.css',
                'color.css',
                'table.css',
                'lightbox.css',
            ],
        ];
    }

    /**
     * Absolute-ish asset expressions for `@bundle`, optionally narrowed to `$only`
     * (file names). An unknown name is a typo, not a silent no-op.
     *
     * @param  list<string>|null $only
     * @return array{components: list<string>, adapters: list<string>}
     */
    public static function styleBundles(?array $only = null): array
    {
        $base = 'Core/UI/Resources/assets/kit/css/';
        $sheets = self::styleSheets();

        if ($only === null) {
            $lazy = array_merge(...array_column(self::ON_DEMAND, 'css'));
            $sheets['components'] = array_values(array_diff($sheets['components'], $lazy));
        } else {
            $known = array_merge($sheets['components'], $sheets['adapters']);
            $unknown = array_diff($only, $known);

            if ($unknown !== []) {
                throw new \InvalidArgumentException('Unknown kit stylesheet: ' . implode(', ', $unknown));
            }

            $sheets['components'] = array_values(array_filter($sheets['components'], static fn(string $name): bool => in_array(
                $name,
                $only,
                true,
            )));
            $sheets['adapters'] = array_values(array_filter($sheets['adapters'], static fn(string $name): bool => in_array(
                $name,
                $only,
                true,
            )));
        }

        return [
            'components' => array_map(
                static fn(string $n): string => $base . 'components/' . $n,
                $sheets['components'],
            ),
            'adapters' => array_map(static fn(string $n): string => $base . $n, $sheets['adapters']),
        ];
    }

    /**
     * Upstream aliases plus compatibility aliases retained for public consumers.
     *
     * @return array<string, string>
     */
    public static function coreComponents(): array
    {
        return self::upstreamComponents()
        + [
            // Second slots of upstream modules: they ship inside their parent's CSS, not in the upstreamComponents() manifest.
            'toast-region' => 'ui::components.toast-region',
            'notice' => 'ui::components.notice',
            'notice-region' => 'ui::components.notice-region',
            'typography-prose' => 'ui::components.typography-prose',
            'badge-anchor' => 'ui::components.badge-anchor',
            'flute-logo' => 'ui::components.flute-logo',
            'user-name' => 'ui::components.user-name',
            'card-lines' => 'ui::components.card-lines',
            'quick-actions' => 'ui::components.quick-actions',
            'user-actions' => 'ui::components.user-actions',
            'player-actions' => 'ui::components.player-actions',
            'report-button' => 'ui::components.report-button',
            'account-button' => 'ui::components.account-button',
            'comments' => 'ui::components.comments',
            'reactions' => 'ui::components.reactions',
            'icon-field' => 'ui::components.icon-field',
            'markdown-editor' => 'ui::components.markdown-editor',
            'legal-consent' => 'ui::components.legal-consent',
            'applied-filters' => 'ui::components.applied-filters',
            'copy-value' => 'ui::components.copy-value',
            'server-connect' => 'ui::components.server-connect',
            'duration-field' => 'ui::components.duration-field',
            'checklist' => 'ui::components.checklist',
            'facts' => 'ui::components.facts',
            'facts.item' => 'ui::components.facts.item',
            'relative-time' => 'ui::components.relative-time',
            'img' => 'ui::components.img',
            'bot-avatar' => 'ui::components.bot-avatar',
            'timeline' => 'ui::components.timeline',
            'timeline.item' => 'ui::components.timeline.item',
            'page' => 'ui::components.page',
            'page.head' => 'ui::components.page.head',
            'page.stats' => 'ui::components.page.stats',
            'page.stat' => 'ui::components.page.stat',
            'page.bar' => 'ui::components.page.bar',
            'page.chip' => 'ui::components.page.chip',
            'page.check' => 'ui::components.page.check',
            'page.grid' => 'ui::components.page.grid',
            'page.note' => 'ui::components.page.note',

            'fields.input' => 'ui::components.forms.input',
            'fields.select' => 'ui::components.forms.select',
            'fields.checkbox' => 'ui::components.forms.checkbox',
            'fields.toggle' => 'ui::components.forms.toggle',
            'fields.textarea' => 'ui::components.forms.textarea',
            'fields.otp-input' => 'ui::components.forms.otp-input',
            'fields.button-group' => 'ui::components.forms.button-group-field',
            'forms.field' => 'ui::components.forms.field',
            'forms.label' => 'ui::components.forms.label',
            'forms.form' => 'ui::components.forms.form',
            'radio-group-item' => 'ui::components.forms.radio-group-item',
            'tab-heading' => 'ui::components.tab-heading',
            'tab-body' => 'ui::components.tab-body',
            'tab-content' => 'ui::components.tab-content',
            'accordion.item' => 'ui::components.accordion.item',
        ];
    }

    /**
     * Registers core aliases into the Blade compiler, skipping any alias a theme file already claimed.
     *
     * @param array<string, string> $aliases alias => view
     */
    public static function registerCoreComponents(Blade $blade, array $aliases): void
    {
        $existing = $blade->compiler()->getClassComponentAliases();

        foreach ($aliases as $alias => $view) {
            if (!isset($existing[$alias])) {
                $blade->compiler()->component($view, $alias);
            }
        }
    }
}
