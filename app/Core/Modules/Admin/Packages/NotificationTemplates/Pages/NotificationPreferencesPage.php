<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Pages;

use Flute\Admin\Packages\MainSettings\Support\SettingsPlacement;
use Flute\Admin\Packages\NotificationTemplates\Forms\NotificationTemplateForm;
use Flute\Admin\Packages\NotificationTemplates\Handlers\SaveNotificationPreferencesAction;
use Flute\Admin\Packages\NotificationTemplates\Queries\NotificationTemplateListQuery;
use Flute\Admin\Packages\NotificationTemplates\Support\NotificationPreferences;
use Flute\Admin\Packages\Telegram\Support\TelegramState;
use Flute\Admin\Support\AdminAlertPrefs;
use Flute\Admin\UI\Action\ActionDescriptor;
use Flute\Admin\UI\Action\ActionRegistry;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Page;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Schema\Schema;
use Flute\Core\Database\Entities\UserNotificationSetting;
use Flute\Core\Modules\Notifications\Contracts\ChannelSetup;
use Flute\Core\Modules\Notifications\Contracts\DescribesChannel;
use Flute\Core\Modules\Notifications\NotificationChannels;

/** What the signed-in admin receives. One form for all sections: the save handler rewrites the whole switch set. */
final class NotificationPreferencesPage extends Page
{
    public const URL = '/admin/notification-preferences';

    private const FORM_ID = 'notification-preferences-form';

    public function title(): ?string
    {
        return 'admin-notifications.prefs.title';
    }

    public function permission(): string|array|null
    {
        // Own preferences: panel access is the whole requirement.
        return 'admin';
    }

    public function schema(PageContext $ctx): Schema
    {
        $channels = NotificationPreferences::channels();
        $setting = NotificationPreferences::settingFor(user()->getCurrentUser());

        $header = Component::make('page-header', 'notification-preferences-header')->props([
            'title' => 'admin-notifications.prefs.title',
            'description' => 'admin-notifications.prefs.description',
            'icon' => 'sl.linear.tuning-2',
            'docs' => 'site/notifications#my',
        ]);

        if ($channels === []) {
            return Schema::make([
                $header,
                Component::make('alert', 'notification-preferences-no-channels')->props([
                    'variant' => 'warning',
                    'text' => 'admin-notifications.prefs.no_channels',
                ]),
            ]);
        }

        $shell = Component::make('settings-shell', 'notification-preferences-shell')
            ->child($this->channelsSection($channels, $setting, $ctx->can('admin.system')))
            ->child($this->alertsSection($setting));

        foreach (NotificationPreferences::templatesByModule() as $module => $templates) {
            $section = $this->moduleSection((string) $module, $templates, $setting);

            if ($section !== null) {
                $shell->child($section);
            }
        }

        $form = Form::make(self::FORM_ID)
            ->action((string) url(self::URL . '?_action=saveNotificationPreferences'))
            ->method('post')
            ->child($shell);

        return Schema::make([$header, ...$this->telegramLink($channels), $form]);
    }

    /**
     * The link button is a form of its own, so it stays outside the preferences form; it waits while the mail alert shows.
     *
     * @param array<string, string> $channels
     * @return list<Component>
     */
    private function telegramLink(array $channels): array
    {
        if (!isset($channels['email'], $channels['telegram']) || ( $me = TelegramState::me() ) === 'linked') {
            return [];
        }

        return [
            Component::make('alert', 'notification-preferences-telegram')
                ->props(['variant' => 'info', 'text' => 'admin-notifications.prefs.telegram_unlinked'])
                ->child(Component::make('raw', 'notification-preferences-telegram-link')->props([
                    'html' => view('admin-telegram::link-me', [
                        'pending' => $me === 'pending',
                        'variant' => 'secondary',
                    ])->render(),
                ])),
        ];
    }

    /**
     * @param array<string, string> $channels
     */
    private function channelsSection(array $channels, UserNotificationSetting $setting, bool $canSetUp): Component
    {
        $section = Component::make('settings-section', 'notification-preferences-channels')->props([
            'sectionId' => 'channels',
            'label' => 'admin-notifications.prefs.groups.channels',
            'description' => 'admin-notifications.prefs.groups.channels_description',
            'icon' => 'sl.linear.inbox',
        ]);

        // One notice above the switches: a missing mail channel outranks the scope reminder.
        if (array_key_exists('email', $channels)) {
            $section->child(Component::make('alert', 'notification-preferences-scope')->props([
                'variant' => 'info',
                'text' => 'admin-notifications.prefs.personal_scope',
            ]));
        } else {
            $alert = Component::make('alert', 'notification-preferences-email-off')->props([
                'variant' => 'warning',
                'text' => 'admin-notifications.prefs.email_unavailable',
            ]);
            if ($canSetUp) {
                $alert->child(Component::make('button', 'notification-preferences-mail-settings')->props([
                    'label' => 'admin-notifications.alerts.mail_settings',
                    'variant' => 'secondary',
                    'href' => SettingsPlacement::urlOf('mailing') . '~smtp',
                ]));
            }
            $section->child($alert);
        }

        $group = Component::make('settings-group', 'notification-preferences-channels-group')->props([
            'title' => 'admin-notifications.prefs.groups.channels',
        ]);

        $registered = app(NotificationChannels::class)->all();
        $off = [];
        foreach ($channels as $key => $label) {
            $channel = $registered[$key] ?? null;
            $setup = $channel instanceof ChannelSetup ? $channel->setupUrl() : null;
            $locked = $setup !== null || NotificationPreferences::unreachable($key, user()->getCurrentUser());
            $field = SwitchField::make(NotificationPreferences::channelInputName($key), __($label))
                ->value(!$locked && $setting->isChannelEnabled($key))
                ->prop('disabled', $locked);
            // Core describes its own channels; one a module adds describes itself or goes by its label alone.
            $help = 'admin-notifications.prefs.channel_help.' . $key;
            if ($channel instanceof DescribesChannel) {
                $field->help($channel->description());
            } elseif ($setup !== null) {
                $field->help('admin-notifications.prefs.channel_not_set_up');
            } elseif (__($help) !== $help) {
                $field->help($help);
            }

            if ($setup !== null && $canSetUp) {
                $off[] = Component::make('button', 'notification-preferences-setup-' . $key)->props([
                    'label' => $label,
                    'icon' => 'sl.linear.settings',
                    'variant' => 'secondary',
                    'href' => $setup,
                ]);
            }

            $group->child($field);
        }

        // Channels switched off for the whole site share one notice, a button to each one's settings.
        if ($off !== []) {
            $section->child(
                Component::make('alert', 'notification-preferences-setup')
                    ->props(['variant' => 'info', 'text' => 'admin-notifications.prefs.channel_off'])
                    ->children($off),
            );
        }

        return $section->child($group);
    }

    private function alertsSection(UserNotificationSetting $setting): Component
    {
        $group = Component::make('settings-group', 'notification-preferences-alerts-group')->props([
            'title' => 'admin-notifications.prefs.groups.alerts',
        ]);

        foreach (AdminAlertPrefs::all() as $prefKey => $label) {
            $group->child(SwitchField::make(
                NotificationPreferences::alertInputName($prefKey),
                __($label),
            )->value($setting->isTemplateChannelEnabled($prefKey, AdminAlertPrefs::CHANNEL)));
        }

        return Component::make('settings-section', 'notification-preferences-alerts')
            ->props([
                'sectionId' => 'alerts',
                'label' => 'admin-notifications.prefs.groups.alerts',
                'description' => 'admin-notifications.prefs.groups.alerts_description',
                'icon' => 'sl.linear.bell-bing',
            ])
            ->child($group);
    }

    /**
     * Null when no template in the module can be delivered on a supported channel.
     *
     * @param list<\Flute\Core\Database\Entities\NotificationTemplate> $templates
     */
    private function moduleSection(string $module, array $templates, UserNotificationSetting $setting): ?Component
    {
        $label = NotificationTemplateListQuery::sourceLabel($module);

        $group = Component::make('settings-group', 'notification-preferences-group-' . md5($module))->props([
            'title' => $label,
        ]);
        $rendered = 0;

        foreach ($templates as $template) {
            $name = (string) $template->title !== ''
                ? NotificationTemplateForm::name((string) $template->title)
                : (string) $template->key;

            foreach (NotificationPreferences::templateChannels($template) as $channel) {
                $locked = NotificationPreferences::unreachable($channel, user()->getCurrentUser());
                $group->child(
                    SwitchField::make(
                        NotificationPreferences::templateInputName((string) $template->key, $channel),
                        $name,
                    )
                        ->help(
                            NotificationPreferences::channels()[$channel] ?? 'admin-notifications.channels.' . $channel,
                        )
                        ->value(!$locked && $setting->isTemplateChannelEnabled((string) $template->key, $channel))
                        ->prop('disabled', $locked),
                );

                $rendered++;
            }
        }

        if ($rendered === 0) {
            return null;
        }

        return Component::make('settings-section', 'notification-preferences-module-' . md5($module))
            ->props([
                'sectionId' => 'module-' . md5($module),
                'label' => $label,
                'icon' => NotificationTemplateListQuery::sourceIcon($module),
            ])
            ->child($group);
    }

    public function actions(PageContext $ctx): ActionRegistry
    {
        $registry = new ActionRegistry();

        $registry->register(
            ActionDescriptor::make('saveNotificationPreferences')
                ->authorize('admin')
                ->handler(SaveNotificationPreferencesAction::class),
        );

        return $registry;
    }
}
