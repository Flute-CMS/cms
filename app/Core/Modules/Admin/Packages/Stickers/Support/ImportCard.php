<?php

declare(strict_types = 1);

namespace Flute\Admin\Packages\Stickers\Support;

use Flute\Admin\Packages\Stickers\Pages\StickerPacksPage;
use Flute\Admin\Packages\Telegram\Support\TelegramState;
use Flute\Admin\UI\Form\Fields\Input;
use Flute\Admin\UI\Form\Form;
use Flute\Admin\UI\PageContext;
use Flute\Admin\UI\Schema\Component;
use Flute\Core\Discussion\Stickers\TelegramStickerImport;

/**
 * The Telegram import block: the link form, or the progress of the import under way, polled while it runs.
 */
final class ImportCard
{
    public const ID = 'sticker-import';
    public const PROGRESS = 'sticker-import-progress';
    public const FIELD = 'telegram_link';
    public const FIELD_ID = 'field-' . self::FIELD;

    private const T = 'admin-stickers.import.';
    private const STEP_SECONDS = 3.0;

    public static function make(PageContext $ctx): Component
    {
        $card = Component::make('card', self::ID)->props(['title' => self::T . 'title']);
        if (!TelegramStickerImport::hasToken()) {
            return $card->children([self::noBot($ctx)]);
        }

        $progress = app(TelegramStickerImport::class)->progress();
        if ($progress !== null && $progress['state'] !== TelegramStickerImport::FAILED) {
            return $card->children([self::progress()]);
        }

        return $card->children([
            ...( $progress !== null ? [self::failed($progress)] : [] ),
            self::form(),
        ]);
    }

    /**
     * The progress line; `step` takes the next stickers first. A finished import carries the marker the page script
     * answers with `finishStickerImport`.
     */
    public static function progress(bool $step = false): Component
    {
        $import = app(TelegramStickerImport::class);
        $progress = $step ? $import->step(self::STEP_SECONDS) : $import->progress();

        return Component::make('raw', self::PROGRESS)->props([
            'html' => view('admin-stickers::import-progress', [
                'id' => self::PROGRESS,
                'progress' => $progress,
                'poll' => (string) url(StickerPacksPage::URL . '?_fragment=' . self::PROGRESS),
            ])->render(),
        ]);
    }

    public static function error(string $code): string
    {
        $key = self::T . 'errors.' . $code;
        $text = __($key);

        return $text !== $key ? $text : __(self::T . 'errors.api');
    }

    private static function form(): Form
    {
        return Form::make('sticker-import-form')
            ->action(StickerPacksPage::actionUrl('startStickerImport'))
            ->method('post')
            ->dirtyGuard(false)
            ->fields([
                Input::make(self::FIELD, __(self::T . 'link'))
                    ->required()
                    ->placeholder('t.me/addstickers/…')
                    ->help(__(self::T . 'link_help'))
                    ->prop('autocomplete', 'off')
                    ->ai(false),
                Component::make('button', 'sticker-import-submit')->props([
                    'label' => self::T . 'submit',
                    'variant' => 'secondary',
                    'type' => 'submit',
                ]),
            ]);
    }

    /** @param array<string, mixed> $progress */
    private static function failed(array $progress): Component
    {
        return Component::make('alert', 'sticker-import-failed')
            ->props([
                'variant' => 'danger',
                'title' => __(self::T . 'failed', [':title' => (string) ( $progress['title'] ?? '' )]),
                'text' => self::error((string) ( $progress['error'] ?? 'api' )),
            ])
            ->children([
                Component::make('button', 'sticker-import-dismiss')->props([
                    'label' => self::T . 'dismiss',
                    'variant' => 'ghost',
                    'size' => 'small',
                    'action' => 'dismissStickerImport',
                ]),
            ]);
    }

    private static function noBot(PageContext $ctx): Component
    {
        return Component::make('alert', 'sticker-import-no-bot')
            ->props(['variant' => 'info', 'text' => self::T . 'no_bot'])
            ->children(
                $ctx->can('admin.boss')
                    ? [Component::make('button', 'sticker-import-connect')->props([
                        'label' => self::T . 'connect_bot',
                        'variant' => 'secondary',
                        'size' => 'small',
                        'href' => (string) url(TelegramState::URL),
                    ])]
                    : [],
            );
    }
}
