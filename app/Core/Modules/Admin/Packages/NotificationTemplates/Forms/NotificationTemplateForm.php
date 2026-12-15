<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\NotificationTemplates\Forms;

use Flute\Admin\UI\Form\Fields\Icon;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Fields\SwitchField;
use Flute\Admin\UI\Form\Fields\Textarea;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Database\Entities\NotificationTemplate;
use Flute\Core\Localization\LocaleText;
use Flute\Core\Modules\Notifications\NotificationChannels;
use Flute\Core\Modules\Notifications\Services\NotificationTemplateService;

/** Builds the notification-template editor form. Untouched translation keys stay keys on save. */
final class NotificationTemplateForm
{
    public const ID = 'notification-template-form';

    private const SETUP = [
        'email' => '/admin/main-settings#mailing~smtp',
        'telegram' => '/admin/telegram',
        'discord' => '/admin/discord',
    ];

    public static function build(NotificationTemplate $template, string $action): Form
    {
        $channels = app(NotificationTemplateService::class)->getChannels();
        $enabled = app(NotificationChannels::class)->of($template);
        $names = self::names($template);
        $chips = array_map(static fn(array $v): array => [
            'name' => $v['name'],
            'label' => $v['description'],
        ], self::variables($template));
        $titleHelp = $chips === []
            ? null
            : (string) __('admin-notifications.hints.title', [':example' => '{' . $chips[0]['name'] . '}']);

        $title = Input::make('title', __('admin-notifications.fields.title'))
            ->translatable()
            ->required()
            ->placeholder(__('admin-notifications.placeholders.title'))
            ->variables($chips)
            ->value(self::bracedValue((string) $template->title, $names));
        if ($titleHelp !== null) {
            $title->help($titleHelp);
        }

        return Form::make(self::ID)
            ->action($action)
            ->method('post')
            ->children([
                Component::make('settings-group', 'notification-template-message')
                    ->props(['title' => 'admin-notifications.blocks.content'])
                    ->children([
                        $title,
                        Textarea::make('content', __('admin-notifications.fields.content'))
                            ->translatable()
                            ->rows(4)
                            ->required()
                            ->placeholder(__('admin-notifications.placeholders.content'))
                            ->variables($chips)
                            ->value(self::bracedValue((string) $template->content, $names)),
                        Icon::make('icon', __('admin-notifications.fields.icon'))->value(
                            (string) ( $template->icon ?? '' ),
                        ),
                        SwitchField::make('is_enabled', __('admin-notifications.fields.enabled_long'))
                            ->help('admin-notifications.hints.enabled')
                            ->value($template->is_enabled),
                    ]),

                self::channels($channels, $enabled),

                Component::make('settings-group', 'notification-template-buttons')
                    ->props(['title' => 'admin-notifications.blocks.buttons'])
                    ->child(Component::make('raw', 'notification-template-buttons-list')->props([
                        'html' => view('admin-emails::notification.buttons', [
                            'buttons' => self::buttons($template),
                        ])->render(),
                    ])),
            ]);
    }

    /** Stored translation key or language map, shown as text in the admin's language. */
    public static function display(string $value): string
    {
        return transValue($value);
    }

    /** The title as a name for lists and headings: a quoted variable drops out, a bare one stays as written ("{name}"). */
    public static function name(string $title): string
    {
        $text = (string) preg_replace('/\s*[«"“]\{\w+\}[»"”]/u', '', self::display($title));

        return trim((string) preg_replace('/\s+/u', ' ', $text));
    }

    /**
     * An untouched translation key stays a key, so the message keeps following the language files.
     *
     * @param list<string> $names variables the editor showed as `{name}` in place of the file's `:name`
     */
    public static function keepKey(string $stored, mixed $posted, array $names = []): string
    {
        $map = LocaleText::merge($stored, $posted);
        $untouched = self::bracedMap($map, $names) === self::bracedMap(LocaleText::toMap($stored), $names);

        return self::isKey($stored) && $untouched ? $stored : LocaleText::encode($map);
    }

    /**
     * Language files write a variable as `:name`, the editor offers `{name}`; sending reads both, so the editor and
     * its preview show one spelling.
     *
     * @param list<string> $names
     */
    public static function braced(string $text, array $names): string
    {
        if ($names === []) {
            return $text;
        }
        $alternatives = implode('|', array_map(static fn(string $n): string => preg_quote($n, '/'), $names));

        return (string) preg_replace('/:(' . $alternatives . ')\b/u', '{$1}', $text);
    }

    /** @return list<string> */
    public static function names(NotificationTemplate $template): array
    {
        return array_values(array_filter(array_column(self::variables($template), 'name')));
    }

    /** @param list<string> $names */
    private static function bracedValue(string $stored, array $names): string
    {
        $map = LocaleText::toMap($stored);
        $braced = self::bracedMap($map, $names);

        return $braced === $map ? $stored : LocaleText::encode($braced);
    }

    /**
     * @param array<string, string> $map
     * @param list<string> $names
     * @return array<string, string>
     */
    private static function bracedMap(array $map, array $names): array
    {
        return array_map(static fn(string $text): string => self::braced($text, $names), $map);
    }

    /**
     * The template's buttons as editable rows (labels translated for display).
     *
     * @return list<array<string, string>>
     */
    public static function buttons(NotificationTemplate $template): array
    {
        $rows = [];
        foreach ($template->getComponents() as $component) {
            if (!is_array($component) || ( $component['type'] ?? '' ) !== 'actions') {
                continue;
            }
            foreach ((array) ( $component['buttons'] ?? [] ) as $button) {
                if (!is_array($button)) {
                    continue;
                }
                $rows[] = [
                    'label' => self::display((string) ( $button['label'] ?? $button['text'] ?? '' )),
                    'style' => (string) ( $button['style'] ?? $button['type'] ?? 'primary' ),
                    'action' => (string) ( $button['action'] ?? 'navigate' ),
                    'url' => (string) ( $button['url'] ?? '' ),
                    'target' => (string) ( $button['target'] ?? '_self' ),
                    'method' => (string) ( $button['method'] ?? '' ),
                ];
            }
        }

        return $rows;
    }

    /**
     * The placeholders a template accepts, described in the admin's language.
     *
     * @return list<array{name: string, description: string}>
     */
    public static function variables(NotificationTemplate $template): array
    {
        $vars = $template->getVariables();

        return array_map(
            static function (int|string $name, mixed $description): array {
                $text = is_scalar($description) ? (string) $description : '';

                return (
                    is_int($name)
                        ? ['name' => $text, 'description' => '']
                        : ['name' => $name, 'description' => (string) __($text)]
                );
            },
            array_keys($vars),
            array_values($vars),
        );
    }

    private static function isKey(string $value): bool
    {
        return $value !== '' && !str_contains($value, ' ') && str_contains($value, '.');
    }

    /**
     * @param array<string, array<string, mixed>> $channels
     * @param list<string> $enabled
     */
    private static function channels(array $channels, array $enabled): Component
    {
        $card = Component::make('settings-group', 'notification-template-channels')->props([
            'title' => 'admin-notifications.blocks.channels',
        ]);

        foreach ($channels as $key => $meta) {
            $field = SwitchField::make('channels_' . $key, (string) ( $meta['name'] ?? $key ))->value(in_array(
                $key,
                $enabled,
                true,
            ));

            if (empty($meta['enabled']) && $key !== 'inapp') {
                $setup = self::SETUP[$key] ?? null;
                $field->help((string) __(
                    'admin-notifications.channels_status.unavailable_'
                    . ( $setup === null ? 'other' : ( $key === 'email' ? 'email' : 'setup' ) ),
                    [':url' => (string) url($setup ?? '')],
                ));
            }

            $card->child($field);
        }

        return $card;
    }
}
