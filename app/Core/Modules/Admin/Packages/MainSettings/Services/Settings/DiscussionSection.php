<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\MainSettings\Services\Settings;

use Flute\Admin\UI\Schema\Component;
use Flute\Admin\UI\Settings\SettingDefinition;
use Flute\Admin\UI\Settings\SettingsSection;
use Flute\Core\Discussion\Emoji\EmojiImages;
use Flute\Core\Discussion\Emoji\EmojiStyle;
use Flute\Core\Discussion\Reactions;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Moderation\ReportableRegistry;
use Throwable;

/** Comments, the text editor, reactions, the emoji set and where the sticker packs live. */
final class DiscussionSection extends SectionProvider
{
    private const SAMPLE = ['😂', '❤️', '🔥', '👍', '🎉', '🤔'];

    private const O = 'admin-main-settings.options.emoji.';

    protected function sectionId(): string
    {
        return 'discussion';
    }

    protected function section(): SettingsSection
    {
        return $this
            ->makeSection('sl.linear.chat-round-line', 75)
            ->navGroup(self::N . 'features')
            ->notice(static fn(): ?Component => (
                user()->can(StickerCatalog::PERMISSION)
                    ? Component::make('hint', 'settings-discussion-stickers')
                        ->props([
                            'key' => 'settings-discussion-stickers',
                            'icon' => 'sl.linear.smile-circle',
                            'title' => 'admin-main-settings.notices.stickers_title',
                            'text' => 'admin-main-settings.notices.stickers_text',
                        ])
                        ->children([
                            Component::make('button', 'settings-discussion-stickers-open')->props([
                                'label' => 'admin-main-settings.notices.stickers_action',
                                'variant' => 'secondary',
                                'href' => (string) url('/admin/stickers'),
                            ]),
                        ])
                    : null
            ));
    }

    protected function definitions(): array
    {
        $looks = $this->reactionLooks();

        return [
            $this->toggle('discussion.enabled', 'comments_enabled', 'comments', true),
            $this->number('discussion.max_length', 'comment_max_length', 'comments', 4000, min: 1),
            $this
                ->defG('discussion.edit_window_minutes')
                ->input('comment_edit_window')
                ->group(self::G . 'comments')
                ->control('select')
                ->options($this->presets(
                    'discussion.edit_window_minutes',
                    [
                        0 => 'edit_never',
                        5 => 'm5',
                        15 => 'm15',
                        30 => 'm30',
                        60 => 'h1',
                        1440 => 'd1',
                    ],
                    'minutes',
                    15,
                ))
                ->props(['allowEmpty' => false])
                ->label(self::L . 'comment_edit_window')
                ->help(self::H . 'comment_edit_window')
                ->default('15'),
            $this->toggle('discussion.reply_depth', 'comment_replies', 'comments', true),
            $this->number('discussion.rate_per_minute', 'comment_rate', 'comments', 10, min: 1),
            $this->number('discussion.per_page', 'comment_per_page', 'comments', 20, min: 1, max: 100)->advanced(),
            $this->toggle('discussion.editor.emoji', 'editor_emoji', 'editor', true),
            $this->toggle('discussion.editor.stickers', 'editor_stickers', 'editor', true),
            $this->toggle('discussion.editor.uploads', 'editor_uploads', 'editor', true),
            $this->number('discussion.editor.upload_max_mb', 'editor_upload_max_mb', 'editor', 4, min: 1, max: 20),
            $this->number('discussion.editor.uploads_per_hour', 'editor_uploads_per_hour', 'editor', 30, min: 1),
            $this->toggle('discussion.reactions.enabled', 'reactions_enabled', 'reactions', true),
            $this
                ->defG('discussion.emoji.set')
                ->input('emoji_set')
                ->group(self::G . 'reactions')
                ->control('radio')
                ->options($this->styles(''))
                ->props(['hints' => $this->styles('_hint'), 'previews' => $this->previews()])
                ->label(self::L . 'emoji_set')
                ->help(self::H . 'emoji_set')
                ->default(EmojiStyle::DEFAULT->value),
            $this
                ->defG('discussion.emoji.animation')
                ->input('emoji_animation')
                ->group(self::G . 'reactions')
                ->control('select')
                ->options([
                    EmojiImages::ANIMATION_HOVER => self::O . 'animation_hover',
                    EmojiImages::ANIMATION_ONCE => self::O . 'animation_once',
                    EmojiImages::ANIMATION_OFF => self::O . 'animation_off',
                ])
                ->props(['allowEmpty' => false])
                ->label(self::L . 'emoji_animation')
                ->help(self::H . 'emoji_animation')
                ->default(EmojiImages::ANIMATION_HOVER),
            $this
                ->defG('discussion.reactions.default')
                ->input('reactions_default')
                ->group(self::G . 'reactions')
                ->control('chips')
                ->options(array_map(static fn(array $look): string => $look['label'], $looks))
                ->props([
                    'icons' => array_filter(array_map(static fn(array $look): string => $look['image'] === ''
                        ? $look['icon']
                        : '', $looks)),
                    'images' => array_filter(array_map(static fn(array $look): string => $look['image'], $looks)),
                    'emoji' => self::P . 'reactions_emoji',
                ])
                ->label(self::L . 'reactions_default')
                ->help(self::H . 'reactions_default')
                ->default(['like', 'heart', 'fire', 'laugh', 'sad']),
            $this->toggle('discussion.reactions.free', 'reactions_free', 'reactions', true),
            $this->toggle('discussion.reactions.stickers', 'reactions_stickers', 'reactions', true),
            $this
                ->defG('discussion.reactions.types')
                ->input('reaction_types')
                ->group(self::G . 'reactions')
                ->control('repeater')
                ->props(['columns' => $this->typeColumns(), 'maxRows' => 50])
                ->label(self::L . 'reaction_types')
                ->help(self::H . 'reaction_types')
                ->default([]),
        ];
    }

    private function toggle(string $key, string $name, string $group, bool $default): SettingDefinition
    {
        return $this
            ->defG($key)
            ->input($name)
            ->group(self::G . $group)
            ->control('switch')
            ->label(self::L . $name)
            ->help(self::H . $name)
            ->default($default);
    }

    private function number(
        string $key,
        string $name,
        string $group,
        int $default,
        int $min,
        ?int $max = null,
    ): SettingDefinition {
        return $this
            ->defG($key)
            ->input($name)
            ->group(self::G . $group)
            ->control('number')
            ->props(array_filter(['min' => $min, 'max' => $max, 'step' => 1], static fn(?int $v): bool => $v !== null))
            ->label(self::L . $name)
            ->help(self::H . $name)
            ->default((string) $default);
    }

    /** @return array<string, string> set => its name (or its hint) as a translation key */
    private function styles(string $suffix): array
    {
        $out = [];
        foreach (EmojiStyle::cases() as $style) {
            $out[$style->value] = self::O . $style->value . $suffix;
        }

        return $out;
    }

    /** @return list<array<string, mixed>> */
    private function typeColumns(): array
    {
        return [
            [
                'key' => 'type',
                'label' => self::L . 'reaction_type',
                'type' => 'select',
                'options' => $this->types(),
                'unique' => true,
                'width' => 3,
            ],
            ['key' => 'enabled', 'label' => self::L . 'reaction_type_enabled', 'type' => 'switch', 'default' => true],
            [
                'key' => 'keys',
                'label' => self::L . 'reaction_type_keys',
                'type' => 'text',
                'maxlength' => 200,
                'placeholder' => self::P . 'reaction_type_keys',
                'width' => 3,
            ],
            ['key' => 'exclusive', 'label' => self::L . 'reaction_type_exclusive', 'type' => 'switch'],
        ];
    }

    /** @return array<string, string> every type of object that takes reactions, named for the admin */
    private function types(): array
    {
        try {
            $types = app(Reactions::class)->types();
            $reportable = app(ReportableRegistry::class);
        } catch (Throwable) {
            return [Reactions::COMMENT => 'discussion.comment'];
        }
        $out = [];
        foreach ($types as $type => $label) {
            $out[$type] = (string) __($label ?? $reportable->get($type)?->label() ?? $type);
        }

        return $out;
    }

    /** @return array<string, array{srcs: list<string>, text: string}> */
    private function previews(): array
    {
        try {
            $images = app(EmojiImages::class);
        } catch (Throwable) {
            return [];
        }
        $out = [];
        foreach (EmojiStyle::cases() as $style) {
            $out[$style->value] = [
                'srcs' => array_values(array_filter(array_map(static fn(string $emoji): ?string => $images->src(
                    $emoji,
                    $style,
                ), self::SAMPLE))),
                'text' => implode(' ', self::SAMPLE),
            ];
        }

        return $out;
    }

    /**
     * The catalogue's reactions, the suggested emoji, then whatever emoji is already saved; with the set's picture.
     *
     * @return array<string, array{label: string, icon: string, image: string}>
     */
    private function reactionLooks(): array
    {
        try {
            $images = app(EmojiImages::class);
        } catch (Throwable) {
            $images = null;
        }
        $image = static fn(?string $emoji): string => $emoji === null ? '' : (string) $images?->src($emoji);
        $looks = [];
        foreach ((array) config('discussion.reactions.catalog', []) as $key => $look) {
            $looks[(string) $key] = [
                'label' => (string) ( $look['label'] ?? $key ),
                'icon' => (string) ( $look['icon'] ?? '' ),
                'image' => $image(is_string($look['emoji'] ?? null) ? $look['emoji'] : null),
            ];
        }

        $emoji = array_filter(array_map(Reactions::emojiKey(...), Reactions::SUGGESTED_EMOJI));
        foreach ([...$emoji, ...( (array) config('discussion.reactions.default', []) )] as $key) {
            $glyph = is_string($key) ? Reactions::emojiOf($key) : null;
            if ($glyph !== null) {
                $looks[$key] ??= ['label' => $glyph, 'icon' => '', 'image' => $image($glyph)];
            }
        }

        return $looks;
    }
}
