<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Pages;

use Flute\Admin\Packages\MainSettings\Handlers\CheckPlatformAction;
use Flute\Admin\Packages\MainSettings\Handlers\CheckSteamKeyAction;
use Flute\Admin\Packages\MainSettings\Handlers\CheckStorageAction;
use Flute\Admin\Packages\MainSettings\Handlers\SaveSectionAction;
use Flute\Admin\Packages\MainSettings\Handlers\SaveSteamKeysAction;
use Flute\Admin\Packages\MainSettings\Handlers\SendTestEmailAction;
use Flute\Admin\Packages\MainSettings\Services\Settings\SecuritySection;
use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Action\ActionResult;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsAction;
use Flute\Admin\UI\Settings\SettingsFormBuilder;
use Flute\Admin\UI\Settings\SettingsPersister;
use Flute\Admin\UI\Settings\SettingsRegistry;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Admin\UI\Shell\ProductShell;
use Flute\Admin\UI\Shell\ShellCrumbs;

class SettingsPage extends Page
{
    public const URL = '/admin/main-settings';

    /**
     * Sections that can hand over the install (app.url, flute_key, SMTP, debug, CSRF): superuser only.
     */
    public const BOSS_SECTIONS = [
        'site',
        'branding',
        'seo',
        'footer',
        'access',
        'security',
        'mailing',
        'notifications',
        'platform',
        'storage',
        'billing',
        'retention',
    ];

    /**
     * Sections edited on another screen: registered here so that screen can save through this page, not shown in the rail.
     */
    public const ELSEWHERE = ['footer' => '/admin/structure/footer'];

    public function title(): ?string
    {
        return 'admin-main-settings.labels.main_settings';
    }

    public function permission(): string|array|null
    {
        return 'admin.system';
    }

    /** The holder of a section's own permission gets the page with that section only. */
    public function authorize(PageContext $ctx): bool
    {
        if (parent::authorize($ctx)) {
            return true;
        }

        foreach (app(SettingsRegistry::class)->sections() as $section) {
            if (!$section->onModulePage() && $section->permission !== '' && $ctx->can($section->permission)) {
                return true;
            }
        }

        return false;
    }

    public function schema(PageContext $ctx): Schema
    {
        $registry = app(SettingsRegistry::class);
        $sections = $this->sections($ctx, $registry);

        return Schema::make([
            $this->header($ctx),
            $this->shell($registry, $sections, (string) url($this->path($ctx) . '?_action=saveSection')),
            $this->raw('settings-script', 'admin-main-settings::script', ['moved' => $this->moved($ctx, $registry)]),
        ]);
    }

    /**
     * Sections drawn here: the core's and those a module placed into a core group.
     *
     * @return list<SettingsSection>
     */
    protected function sections(PageContext $ctx, SettingsRegistry $registry): array
    {
        return array_values(array_filter(
            $registry->sections(),
            static fn(SettingsSection $section): bool => (
                !isset(self::ELSEWHERE[$section->id])
                && !$section->onModulePage()
                && ( $registry->definitionsFor($section->id) !== [] || $section->actions !== [] )
                && self::canEditSection($ctx, $section->id, $registry)
            ),
        ));
    }

    /** Where the forms of this page post. */
    protected function path(PageContext $ctx): string
    {
        return self::URL;
    }

    protected function header(PageContext $ctx): Component
    {
        return Component::make('page-header', 'settings-header')->props(array_filter([
            'title' => 'admin-main-settings.labels.main_settings',
            'description' => 'admin-main-settings.labels.main_settings_description',
            'icon' => 'sl.linear.settings',
            'back' => self::backTo($ctx),
        ]));
    }

    /**
     * The screen that sent the admin here with `?back=`, named as the sidebar names it.
     *
     * @return null|array{label: string, href: string}
     */
    private static function backTo(PageContext $ctx): ?array
    {
        $path = (string) $ctx->input('back', '');
        if (preg_match('#\A/admin/[a-z0-9/_-]+\z#', $path) !== 1) {
            return null;
        }

        $trail = ShellCrumbs::trail(ProductShell::navigationTree(static fn(): bool => true), $path, null, null);
        $label = $trail === [] ? '' : (string) ( end($trail)['label'] ?? '' );

        return $label === '' ? null : ['label' => $label, 'href' => (string) url($path)];
    }

    /**
     * Old #section links to sections edited elsewhere, mapped to their address; a fragment never reaches the server.
     *
     * @return array<string, string>
     */
    protected function moved(PageContext $ctx, SettingsRegistry $registry): array
    {
        $moved = array_map(static fn(string $path): string => (string) url($path), self::ELSEWHERE);
        foreach ($registry->sections() as $section) {
            if ($section->onModulePage() && self::canEditSection($ctx, $section->id, $registry)) {
                $moved[$section->id] = (string) url(SettingsPlacement::modulePath($section->owner));
            }
        }

        return $moved;
    }

    /** @param list<SettingsSection> $sections */
    protected function shell(SettingsRegistry $registry, array $sections, string $action): Component
    {
        $builder = new SettingsFormBuilder();
        $shell = Component::make('settings-shell', 'settings-shell')->props([
            'search' => count($sections) > 3
                ? ['admin-main-settings.nav.search', 'admin-main-settings.nav.no_results']
                : [],
            'otherGroup' => 'admin-main-settings.nav.other',
        ]);

        foreach ($sections as $section) {
            $panel = Component::make('settings-section', 'settings-section-' . $section->id)->props([
                'sectionId' => $section->id,
                'label' => $section->label,
                'description' => $section->description,
                'icon' => $section->icon,
                'navGroup' => $section->navGroup,
                'rail' => $section->rail,
                'railData' => $this->railData($section->rail),
                'banners' => $section->banners,
                'pills' => $section->pills,
            ]);

            foreach ($section->notices as $build) {
                $notice = $build();
                if ($notice !== null) {
                    $panel->child($notice);
                }
            }

            if ($section->id === 'legal') {
                $panel->child($this->raw('settings-legal-texts', 'admin-main-settings::legal-texts'));
            }

            if ($registry->definitionsFor($section->id) !== []) {
                $panel->child($builder->build($registry, $section->id, $action));
            }

            foreach ($section->actions as $button) {
                $panel->child($this->raw(
                    'settings-action-' . $section->id . '-' . $button->id,
                    'admin-main-settings::action-row',
                    ['section' => $section->id, 'action' => $button],
                ));
            }

            if ($section->id === 'mailing') {
                $panel->child($this->raw('settings-mail-test', 'admin-main-settings::mail-test', [
                    'email' => (string) ( user()->getCurrentUser()->email ?? '' ),
                ]));
            }

            if ($section->id === 'notifications') {
                $panel->child($this->link('templates', '/admin/notification-templates'));
                $panel->child($this->raw('settings-telegram', 'admin-telegram::settings-row'));
                $panel->child($this->raw('settings-discord', 'admin-main-settings::discord-row'));
            }

            // The other half of the same job lives on its own screen: say so where the admin looks first.
            $sibling =
                [
                    'access' => ['socials', '/admin/socials'],
                    'billing' => ['gateways', '/admin/payment/gateways'],
                    'cosmetics' => ['cosmetics', '/admin/avatar-frames'],
                ][$section->id] ?? null;
            if ($sibling !== null) {
                $panel->child($this->link(...$sibling));
            }

            if ($section->id === 'platform') {
                $panel->child($this->raw('settings-cron', 'admin-main-settings::cron'));
            }

            if ($section->id === 'storage') {
                $panel->child($this->raw('settings-storage-check', 'admin-main-settings::storage-check'));
            }

            if ($section->id === 'site') {
                $panel->child($this->raw('settings-steam-key', 'admin-main-settings::steam-key'));
                $panel->child($this->raw('settings-flute-key', 'admin-main-settings::flute-key.settings-row'));
            }

            $shell->child($panel);
        }

        return $shell;
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();
        $registry->register(
            ActionDescriptor::make('saveSection')
                ->authorize(self::sectionPermission((string) $ctx->input('_section', '')))
                // Sudo only when a sensitive field actually changes; the site name never prompts.
                ->requiresElevation(static fn(PageContext $c): bool|string => self::sudoReason($c))
                ->handler(SaveSectionAction::class),
        );
        $registry->register(
            ActionDescriptor::make('sendTestEmail')->authorize('admin.boss')->handler(SendTestEmailAction::class),
        );
        $registry->register(
            ActionDescriptor::make('checkSteamKey')->authorize('admin.boss')->handler(CheckSteamKeyAction::class),
        );
        $registry->register(
            ActionDescriptor::make('saveSteamKeys')
                ->authorize('admin.boss')
                ->requiresElevation()
                ->handler(SaveSteamKeysAction::class),
        );
        $registry->register(
            ActionDescriptor::make('checkPlatform')->authorize('admin.boss')->handler(CheckPlatformAction::class),
        );
        $registry->register(
            ActionDescriptor::make('checkStorage')->authorize('admin.boss')->handler(CheckStorageAction::class),
        );

        $button = self::sectionAction($ctx);
        $registry->register(ActionDescriptor::make('sectionAction')
            ->authorize(self::sectionPermission((string) $ctx->input('_section', '')))
            ->requiresElevation(static fn(): bool|string => $button !== null && $button->elevated
                ? (string) __($button->label)
                : false)
            ->handler(static function (PageContext $c) use ($button): ActionResult {
                $handler = $button === null ? null : app($button->handler);

                return is_callable($handler)
                    ? $handler($c)
                    : ActionResult::make()->toast((string) __('def.unknown_error'), 'error');
            }));

        return $registry;
    }

    /** The button of a section the request names with `_section` + `_setting_action`. */
    private static function sectionAction(PageContext $ctx): ?SettingsAction
    {
        $section = app(SettingsRegistry::class)->section((string) $ctx->input('_section', ''));

        return $section?->actions[(string) $ctx->input('_setting_action', '')] ?? null;
    }

    /**
     * False when the posted section changes no sensitive setting, else the prompt
     * text naming what changes. Enforced server-side by the action executor.
     */
    public static function sudoReason(PageContext $ctx): bool|string
    {
        $labels = self::sensitiveChangeLabels($ctx, app(SettingsRegistry::class));

        if ($labels === []) {
            return false;
        }

        $labels = array_map(static fn(string $label): string => (string) __($label), $labels);

        return (string) __('admin-main-settings.sudo_reason', ['fields' => implode(', ', array_unique($labels))]);
    }

    /**
     * Label keys of the sensitive settings this save would change.
     *
     * @param (callable(string): mixed)|null $current stored value by config key
     * @return list<string>
     */
    public static function sensitiveChangeLabels(
        PageContext $ctx,
        SettingsRegistry $registry,
        ?callable $current = null,
    ): array {
        [$definitions, $posted] = SecuritySection::fold(
            $registry->definitionsFor((string) $ctx->input('_section')),
            $ctx->all(),
        );
        $changed = ( new SettingsPersister() )->sensitiveChanges($definitions, $posted, $current);

        return array_map(static fn(SettingDefinition $d): string => $d->label !== ''
            ? $d->label
            : $d->inputBaseName(), $changed);
    }

    /**
     * Superuser sections need `admin.boss`; a section with a permission of its own needs
     * that one; every other section needs the page's `admin.system`.
     */
    public static function canEditSection(
        PageContext $ctx,
        string $sectionId,
        ?SettingsRegistry $registry = null,
    ): bool {
        return (
            ( !in_array($sectionId, self::BOSS_SECTIONS, true) || $ctx->can('admin.boss') )
            && $ctx->can(self::sectionPermission($sectionId, $registry))
        );
    }

    private static function sectionPermission(string $sectionId, ?SettingsRegistry $registry = null): string
    {
        return ( $registry ?? app(SettingsRegistry::class) )->section($sectionId)?->permission ?: 'admin.system';
    }

    protected function link(string $key, string $href): Component
    {
        return $this->raw('settings-link-' . $key, 'admin-main-settings::link-row', [
            'title' => 'admin-main-settings.links.' . $key . '_title',
            'text' => 'admin-main-settings.links.' . $key . '_text',
            'href' => $href,
        ]);
    }

    /** @param array<string, mixed> $data */
    protected function raw(string $id, string $view, array $data = []): Component
    {
        return Component::make('raw', $id)->props(['html' => view($view, $data)->render()]);
    }

    private function railData(string $rail): array
    {
        return match ($rail) {
            'maintenance-preview' => [
                'enabled' => (bool) config('app.maintenance_mode', false),
                'title' => (string) ( config('app.maintenance_title') ?: __('def.maintenance_mode') ),
                'message' => (string) ( config('app.maintenance_message') ?: __('def.maintenance_description') ),
            ],
            default => [],
        };
    }
}
