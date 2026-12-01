<?php

declare(strict_types = 1);

namespace Flute\Core\Wire;

use Flute\Admin\UI\PageContext;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/**
 * A file posted to a wire action, checked on the server: the browser's `accept` and size hints are
 * advice only. The type is read from the content (finfo), never from the name or the client's header.
 */
final class WireUpload
{
    /**
     * @param list<string> $types allowed MIME types, e.g. `['image/png']`; empty = any
     * @return array{0: ?UploadedFile, 1: ?string} the file and null, or null and why it is refused
     *                                            (no file at all: null and null — the action decides)
     */
    public static function take(PageContext $context, string $name, int $maxBytes, array $types = []): array
    {
        $file = $context->file($name);
        if ($file === null || $file->getError() === UPLOAD_ERR_NO_FILE) {
            return [null, null];
        }

        if (in_array($file->getError(), [UPLOAD_ERR_INI_SIZE, UPLOAD_ERR_FORM_SIZE], true)) {
            return [null, self::refusal('size', $maxBytes)];
        }
        if (!$file->isValid()) {
            return [null, self::refusal('failed', $maxBytes)];
        }
        if ((int) $file->getSize() > $maxBytes) {
            return [null, self::refusal('size', $maxBytes)];
        }
        if ($types !== [] && !in_array((string) $file->getMimeType(), $types, true)) {
            return [null, self::refusal('type', $maxBytes, $types)];
        }

        return [$file, null];
    }

    /** @param list<string> $types */
    private static function refusal(string $key, int $maxBytes, array $types = []): string
    {
        $replace = [
            'size' => round($maxBytes / 1024) . ' KB',
            'types' => implode(', ', array_map(static fn(string $t): string => strtoupper(basename($t)), $types)),
        ];

        return function_exists('__') ? (string) __('validator.upload.' . $key, $replace) : 'validator.upload.' . $key;
    }
}
