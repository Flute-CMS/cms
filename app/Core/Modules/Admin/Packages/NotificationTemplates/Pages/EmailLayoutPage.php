<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Pages;

use Flute\Admin\Packages\NotificationTemplates\Handlers\SaveEmailLayoutAction;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Onboarding\OnboardingState;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsFormBuilder;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Mail\EmailRenderer;

/** The frame every e-mail shares, stored as mail.layout.* config; the preview re-renders on every change. */
final class EmailLayoutPage extends Page
{
    public const URL = '/admin/email-templates/layout';

    public const SECTION = 'email-layout';

    public function title(): ?string
    {
        return 'admin-emails.layout.title';
    }

    public function permission(): string|array|null
    {
        return 'admin.notifications.view';
    }

    public static function registry(): SettingsRegistry
    {
        $g = 'admin-emails.layout.groups.';
        $l = 'admin-emails.layout.';
        $d = EmailRenderer::LAYOUT_DEFAULTS;
        $def = static fn(string $name): SettingDefinition => SettingDefinition::make('mail.layout.' . $name)
            ->section(self::SECTION)
            ->label($l . $name)
            ->default($d[$name]);

        $fonts = [];
        foreach (array_keys(EmailRenderer::FONTS) as $font) {
            $fonts[$font] = __($l . 'fonts.' . $font);
        }
        $radii = [];
        foreach (array_keys(EmailRenderer::RADII) as $radius) {
            $radii[$radius] = $l . 'radii.' . $radius;
        }

        return ( new SettingsRegistry() )->addSection(SettingsSection::make(self::SECTION)->label($l . 'title'))->add(
            $def('logo')
                ->group($g . 'brand')
                ->control('media')
                ->help($l . 'logo_help'),
            $def('accent')
                ->group($g . 'colors')
                ->control('color')
                ->help($l . 'accent_help'),
            $def('background')->group($g . 'colors')->control('color'),
            $def('surface')->group($g . 'colors')->control('color'),
            $def('text')->group($g . 'colors')->control('color'),
            $def('font')
                ->group($g . 'typography')
                ->control('select')
                ->options($fonts)
                ->help($l . 'font_help'),
            $def('button_radius')
                ->group($g . 'typography')
                ->control('buttongroup')
                ->options($radii),
            $def('footer')
                ->group($g . 'footer')
                ->control('textarea')
                ->help($l . 'footer_help'),
            $def('socials')
                ->group($g . 'footer')
                ->control('switch')
                ->help($l . 'socials_help'),
            $def('dark_mode')
                ->group($g . 'footer')
                ->control('switch')
                ->help($l . 'dark_mode_help'),
        );
    }

    public function schema(PageContext $ctx): Schema
    {
        $form = (new SettingsFormBuilder())
            // Saving rides the sticky "Unsaved changes" bar, like every text form.
            ->build(self::registry(), self::SECTION, (string) url(self::URL . '?_action=saveEmailLayout'));

        $renderer = app(EmailRenderer::class);
        $samples = [];
        foreach ($renderer->catalog()->all() as $key => $item) {
            $samples[$key] = $item['label'];
        }

        $panel = view('admin-emails::layout-panel', [
            'samples' => $samples,
            'locale' => $renderer->resolveLocale(null),
        ])->render();

        return Schema::make([
            Component::make('page-header', 'email-layout-header')
                ->props([
                    'title' => 'admin-emails.layout.title',
                    'description' => 'admin-emails.layout.description',
                    'icon' => 'sl.linear.palette',
                ])
                ->child(Component::make('button', 'email-layout-back')->props([
                    'label' => 'admin-emails.editor.back',
                    'icon' => 'sl.linear.arrow-left',
                    'variant' => 'secondary',
                    'href' => (string) url(EmailTemplateListPage::URL),
                ])),
            ...$this->svgLogoHint($ctx, $renderer),
            Component::make('grid', 'email-editor')
                ->props(['columns' => 2])
                ->children([$form, Component::make('raw', 'email-layout-panel')->props(['html' => $panel])]),
        ]);
    }

    /** @return list<Component> */
    private function svgLogoHint(PageContext $ctx, EmailRenderer $renderer): array
    {
        if (!OnboardingState::hintOpen('emails-logo-svg') || !$ctx->can('admin.notifications')) {
            return [];
        }

        $logo = $renderer->layout()['logo'] ?: (string) config('app.logo');
        if (!str_ends_with(strtolower((string) parse_url($logo, PHP_URL_PATH)), '.svg')) {
            return [];
        }

        return [
            Component::make('hint', 'email-layout-logo-svg')->props([
                'key' => 'emails-logo-svg',
                'icon' => 'sl.linear.gallery',
                'title' => 'admin-emails.layout.svg_logo',
                'text' => 'admin-emails.layout.svg_logo_text',
            ]),
        ];
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        return ( new ActionRegistry() )->register(
            ActionDescriptor::make('saveEmailLayout')
                ->authorize('admin.notifications')
                ->handler(SaveEmailLayoutAction::class),
        );
    }
}
