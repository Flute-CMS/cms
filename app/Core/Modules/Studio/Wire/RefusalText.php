<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Wire;

use Flute\Core\Modules\Sections\Document\SectionDocumentException;

/** The words a Studio editor reads when a document change is refused. */
final class RefusalText
{
    /** A refusal's reason in words: a document's error codes are translated, any other message is already text. */
    public static function reason(\Throwable $exception): string
    {
        return $exception instanceof SectionDocumentException ? self::message($exception) : $exception->getMessage();
    }

    public static function message(SectionDocumentException $exception): string
    {
        // Same words as the page switcher's create: one reason for one refusal.
        if (( $exception->errors['meta.slug'] ?? null ) === 'taken') {
            return __('studio-editor.pages.errors.taken');
        }

        $path = (string) ( array_key_first($exception->errors) ?? '' );
        $code = (string) ( $exception->errors[$path] ?? 'unknown' );

        $limit = $exception->limits[$path] ?? null;

        if ($code === 'too_many' && $limit !== null) {
            return self::limitMessage($path, $limit['max'], $limit['item'] ?? null);
        }

        if ($code === 'too_many' && in_array($path, ['sections', 'children'], true)) {
            return __('studio.content.too_many_' . $path);
        }
        // CSS and variant codes read differently from the generic ones ("too_large" is not "document too large").
        $field = substr($path, (int) strrpos('.' . $path, '.'));
        $keys = in_array($field, ['css', 'variant'], true) ? ["{$field}_{$code}", $code] : [$code];

        foreach ($keys as $name) {
            $key = 'sections.studio.errors.' . $name;
            $text = __($key);

            if ($text !== $key) {
                return $text;
            }
        }

        return __('sections.studio.errors.unknown');
    }

    private static function limitMessage(string $path, int $max, ?string $item): string
    {
        $tail = substr($path, (int) strrpos('.' . $path, '.'));

        if ($item === null && in_array($tail, ['sections', 'children'], true)) {
            return __(
                $tail === 'sections' ? 'studio-editor.palette.limit_zone' : 'studio-editor.palette.limit_children',
                [
                    'max' => $max,
                ],
            );
        }

        // Row nouns are `name|after one|after many`, the same forms the inspector's «Не больше N …» reads.
        $forms = explode('|', __($item ?? 'studio-editor.fields.item'));
        $one = ( $max % 10 ) === 1 && ( $max % 100 ) !== 11;

        return __('studio.content.too_many_rows', [
            'max' => $max,
            'items' => $forms[$one ? 1 : 2] ?? $forms[0],
        ]);
    }
}
