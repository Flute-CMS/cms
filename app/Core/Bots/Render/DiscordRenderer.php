<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Render;

use Flute\Core\Bots\BotCallback;
use Flute\Core\Bots\BotFields;
use Flute\Core\Bots\Discord\DiscordForms;
use Flute\Core\Bots\Values\BotButton;
use Flute\Core\Bots\Values\BotReply;
use Flute\Core\Surfaces\Values\Field;

/**
 * A BotReply as Discord draws it: Components V2 for a message, a modal of labelled inputs for a form.
 */
final class DiscordRenderer
{
    public const FLAG_EPHEMERAL = 64;
    public const FLAG_COMPONENTS_V2 = 32768;

    private const ACTION_ROW = 1;
    private const BUTTON = 2;
    private const STRING_SELECT = 3;
    private const TEXT_INPUT = 4;
    private const SECTION = 9;
    private const TEXT_DISPLAY = 10;
    private const THUMBNAIL = 11;
    private const SEPARATOR = 14;
    private const CONTAINER = 17;
    private const LABEL = 18;
    private const RADIO_GROUP = 21;

    /** Options one select menu holds. */
    public const MENU = 25;

    private const ACCENTS = [
        BotReply::TONE_GOOD => 0x17C964,
        BotReply::TONE_WARN => 0xF5A524,
        BotReply::TONE_BAD => 0xFF383C,
    ];

    private const STYLES = [
        BotButton::PRIMARY => 1,
        BotButton::PLAIN => 2,
        BotButton::SUCCESS => 3,
        BotButton::DANGER => 4,
    ];

    /** @return array{flags: int, components: list<array<string, mixed>>, allowed_mentions: array{parse: list<string>}} message data of an interaction response */
    public static function message(BotReply $reply, string $command): array
    {
        $body = [];
        if ($reply->title !== '') {
            $body[] = '### ' . self::md($reply->title);
        }
        foreach ($reply->text as $text) {
            $body[] = self::md($text);
        }
        $facts = array_map(static fn(array $fact): string => $fact['heading']
            ? "\n### " . self::md($fact['label'])
            : '**'
                . self::md($fact['label'])
                . '** '
                . (
                    $fact['at'] === null ? self::md($fact['value']) : '<t:' . $fact['at']->getTimestamp() . ':f>'
                ), $reply->facts);
        if ($facts !== []) {
            $body[] = implode("\n", $facts);
        }

        $text = ['type' => self::TEXT_DISPLAY, 'content' => mb_substr(implode("\n\n", $body) ?: '…', 0, 3900)];
        $inside = [
            $reply->image === null
                ? $text
                : [
                    'type' => self::SECTION,
                    'components' => [$text],
                    'accessory' => ['type' => self::THUMBNAIL, 'media' => ['url' => $reply->image]],
                ],
        ];

        if ($reply->buttons !== []) {
            $inside[] = ['type' => self::SEPARATOR, 'divider' => true, 'spacing' => 1];
        }
        foreach (array_slice($reply->buttons, 0, 5) as $row) {
            $inside[] = [
                'type' => self::ACTION_ROW,
                'components' => array_map(
                    static fn(BotButton $button): array => self::button($button, $command),
                    array_slice($row, 0, 5),
                ),
            ];
        }
        if ($reply->footer !== '') {
            $inside[] = ['type' => self::TEXT_DISPLAY, 'content' => '-# ' . self::md($reply->footer)];
        }

        $container = ['type' => self::CONTAINER, 'components' => $inside];
        if (isset(self::ACCENTS[$reply->tone])) {
            $container['accent_color'] = self::ACCENTS[$reply->tone];
        }

        return [
            'flags' => self::FLAG_COMPONENTS_V2 | ( $reply->private ? self::FLAG_EPHEMERAL : 0 ),
            'components' => [$container],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    /** @return array{custom_id: string, title: string, components: list<array<string, mixed>>} modal data */
    public static function modal(BotReply $reply, string $command): array
    {
        $components = [];
        foreach (array_slice($reply->form, 0, 5) as $field) {
            $components[] =
                [
                    'type' => self::LABEL,
                    'label' => mb_substr(__($field->label), 0, 45),
                    'component' => self::input($field),
                ] + ( $field->description === '' ? [] : ['description' => mb_substr(__($field->description), 0, 100)] );
        }

        return [
            'custom_id' => BotCallback::encode($command, $reply->formButton, $reply->formArgs),
            'title' => mb_substr($reply->title ?: $command, 0, 45),
            'components' => $components,
        ];
    }

    /** @return array<string, mixed> */
    private static function input(Field $field): array
    {
        $options = array_slice(self::choices($field), 0, self::MENU);
        $short = in_array($field->type, [Field::SEGMENT, Field::TOGGLE], true);

        return match (true) {
            $short && count($options) >= 2 && count($options) <= 10 => [
                'type' => self::RADIO_GROUP,
                'custom_id' => $field->name,
                'options' => $options,
                'required' => $field->required,
            ],
            $options !== [] => [
                'type' => self::STRING_SELECT,
                'custom_id' => $field->name,
                'options' => $options,
                'required' => $field->required,
            ]
                + (
                    $field->type === Field::MULTI
                        ? ['min_values' => $field->required ? 1 : 0, 'max_values' => count($options)]
                        : []
                ),
            default => [
                'type' => self::TEXT_INPUT,
                'custom_id' => $field->name,
                'style' => $field->type === Field::TEXTAREA ? 2 : 1,
                'required' => $field->required,
                'max_length' => match ($field->type) {
                    Field::DATE => 10,
                    Field::DURATION => 16,
                    default => min(4000, $field->max ?? ( $field->type === Field::TEXTAREA ? 4000 : 255 )),
                },
            ]
                + match ($field->type) {
                    Field::DATE => ['placeholder' => 'YYYY-MM-DD'],
                    Field::DURATION => ['placeholder' => mb_substr(__('bots.form.term_hint'), 0, 100)],
                    default => [],
                }
                + (
                    is_scalar($field->value) && (string) $field->value !== '' && $field->type !== Field::DURATION
                        ? ['value' => (string) $field->value]
                        : []
                ),
        };
    }

    /**
     * A field's options as a menu offers them, its default ones ticked. A term offers its presets and
     * {@see DiscordForms::OTHER}; a multi field with more options than a menu holds offers its groups first,
     * each standing for all of its options. Past {@see MENU} the field is asked page by page ({@see DiscordForms}).
     *
     * @return list<array{label: string, value: string, default: bool}>
     */
    public static function choices(Field $field): array
    {
        $labels = match ($field->type) {
            Field::TOGGLE => ['1' => __('bots.form.yes'), '0' => __('bots.form.no')],
            Field::DURATION => array_combine(array_map(static fn(int|string $s): string => BotFields::answer(
                $field,
                (int) $s,
            ), array_keys($field->options)), $field->options)
                + ( $field->options === [] ? [] : [DiscordForms::OTHER => __('bots.form.other_term')] ),
            default => $field->options,
        };
        $picked = match ($field->type) {
            Field::TOGGLE => $field->value === null
                ? []
                : [filter_var($field->value, FILTER_VALIDATE_BOOLEAN) ? '1' : '0'],
            Field::DURATION => is_numeric($field->value) ? [BotFields::answer($field, (int) $field->value)] : [],
            default => array_map(strval(...), array_filter((array) $field->value, is_scalar(...))),
        };

        if ($field->type === Field::MULTI && count($labels) > self::MENU && $field->groups !== []) {
            $grouped = [];
            $inGroups = [];
            foreach (array_keys($field->groups) as $index => $heading) {
                $keys = array_map(strval(...), $field->groups[$heading]);
                $grouped['#' . $index] = __('bots.form.all_of', [':group' => __((string) $heading)]);
                $inGroups = [...$inGroups, ...$keys];
                if (array_diff($keys, $picked) === []) {
                    $picked[] = '#' . $index;
                }
            }
            $labels = $grouped + array_diff_key($labels, array_flip($inGroups));
        }

        $options = [];
        foreach ($labels as $value => $label) {
            $options[] = [
                'label' => mb_substr(__((string) $label), 0, 100),
                'value' => (string) $value,
                'default' => in_array((string) $value, $picked, true),
            ];
        }

        return $options;
    }

    /**
     * A field asked as a message: one page of its options in a menu, paging, and for a multi field what is
     * ticked so far and "Done".
     *
     * @param list<array{label: string, value: string, default: bool}> $options {@see choices()}
     * @param list<string> $picked
     * @return array{flags: int, components: list<array<string, mixed>>, allowed_mentions: array{parse: list<string>}}
     */
    public static function step(
        string $title,
        Field $field,
        array $options,
        int $page,
        array $picked,
        string $command,
    ): array {
        $multi = $field->type === Field::MULTI;
        $pages = max(1, (int) ceil(count($options) / self::MENU));
        $menu = array_map(
            static fn(array $option): array => [
                'label' => $option['label'],
                'value' => $option['value'],
                'default' => $multi && in_array($option['value'], $picked, true),
            ],
            array_slice($options, $page * self::MENU, self::MENU),
        );
        $at = ['f' => $field->name];

        $nav = [];
        if ($page > 0) {
            $nav[] = BotButton::press(__('bots.form.prev'), DiscordForms::PAGE, $at + ['p' => (string) ( $page - 1 )]);
        }
        if ($page < ( $pages - 1 )) {
            $nav[] = BotButton::press(
                __('bots.form.next', [':page' => $page + 2, ':pages' => $pages]),
                DiscordForms::PAGE,
                $at + ['p' => (string) ( $page + 1 )],
            );
        }
        if ($multi) {
            $nav[] = BotButton::press(
                __('bots.form.done', [':count' => count($picked)]),
                DiscordForms::DONE,
                $at,
                BotButton::SUCCESS,
            );
        }
        $nav[] = BotButton::press(__('bots.form.cancel'), DiscordForms::CANCEL, $at);

        $text = array_filter([
            $title === '' ? '' : '### ' . self::md($title),
            self::md(__($field->label)),
            $field->description === '' ? '' : '-# ' . self::md(__($field->description)),
        ]);

        return [
            'flags' => self::FLAG_COMPONENTS_V2 | self::FLAG_EPHEMERAL,
            'components' => [[
                'type' => self::CONTAINER,
                'components' => [
                    ['type' => self::TEXT_DISPLAY, 'content' => implode("\n", $text)],
                    [
                        'type' => self::ACTION_ROW,
                        'components' => [
                            [
                                'type' => self::STRING_SELECT,
                                'custom_id' => BotCallback::encode($command, DiscordForms::PICK, $at),
                                'options' => $menu,
                            ] + ( $multi ? ['min_values' => 0, 'max_values' => count($menu)] : [] ),
                        ],
                    ],
                    [
                        'type' => self::ACTION_ROW,
                        'components' => array_map(static fn(BotButton $button): array => self::button(
                            $button,
                            $command,
                        ), $nav),
                    ],
                ],
            ]],
            'allowed_mentions' => ['parse' => []],
        ];
    }

    /** @return array<string, mixed> */
    private static function button(BotButton $button, string $command): array
    {
        $out = ['type' => self::BUTTON, 'label' => mb_substr($button->label, 0, 80)];

        return $button->url !== null
            ? $out + ['style' => 5, 'url' => mb_substr($button->url, 0, 512)]
            : $out
            + [
                'style' => self::STYLES[$button->style] ?? 2,
                'custom_id' => BotCallback::encode($button->command ?? $command, (string) $button->name, $button->args),
            ];
    }

    /** Text from the site is shown as written, not as markup or a mention. */
    private static function md(string $text): string
    {
        return str_replace('@', "@\u{200B}", (string) preg_replace('/([\\\\*_~`|>#\[\]()])/', '\\\\$1', $text));
    }
}
