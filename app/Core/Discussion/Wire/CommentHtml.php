<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Wire;

use Flute\Core\Database\Entities\User;
use Flute\Core\Discussion\Emoji\EmojiImages;
use Flute\Core\Discussion\Stickers\StickerCatalog;
use Flute\Core\Discussion\Stickers\StickerMarkup;

/** A comment's text as the thread shows it: Markdown, then its stickers and emoji drawn with the site's sets. */
final class CommentHtml
{
    public function __construct(
        private readonly StickerCatalog $stickers,
        private readonly EmojiImages $emoji,
    ) {
    }

    /**
     * @param ?User $author given for a draft (the preview): only stickers this author may still put there are drawn
     */
    public function render(string $body, ?User $author = null): string
    {
        $html = markdown()->parseMarkdown($body, remoteImages: false);
        // Markdown may assemble a token the raw text never had (`&#53;`); only ids of the text the writer checked count.
        $ids = array_values(array_intersect(StickerCatalog::idsIn($html), StickerCatalog::idsIn($body)));
        if ($author !== null) {
            $ids = config('discussion.editor.stickers', true)
                ? array_slice(
                    array_values(array_filter($ids, fn(int $id): bool => $this->stickers->usable($author, $id))),
                    0,
                    StickerCatalog::MAX_PER_COMMENT,
                )
                : [];
        }
        if ($ids !== []) {
            $found = $this->stickers->many($ids);
            $html = EmojiImages::eachText(
                $html,
                static fn(string $text): string => (string) preg_replace_callback(
                    StickerCatalog::TOKEN,
                    static fn(array $m): string => match (true) {
                        !in_array((int) $m[1], $ids, true) => $m[0],
                        isset($found[(int) $m[1]]) => StickerMarkup::html(
                            $found[(int) $m[1]],
                            'sticker sticker--comment',
                        ),
                        default => '<span class="sticker-gone">' . e(__('discussion.sticker.gone')) . '</span>',
                    },
                    $text,
                ),
            );
        }

        return $this->emoji->inline($html);
    }

    /** The plain text of a comment for a notification, a queue or a preview: a sticker reads as a word. */
    public static function plain(string $body): string
    {
        return (string) preg_replace(StickerCatalog::TOKEN, (string) __('discussion.sticker.text'), $body);
    }
}
