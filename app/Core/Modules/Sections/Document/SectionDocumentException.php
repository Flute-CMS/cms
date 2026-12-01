<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Sections\Document;

final class SectionDocumentException extends \RuntimeException
{
    /**
     * @param array<string, string> $errors document-path => error code
     * @param array<string, array{max: int, item?: string}> $limits document-path => the cap a `too_many` hit, `item` = the row noun's translation key
     */
    private function __construct(
        public readonly array $errors,
        public readonly array $limits,
    ) {
        parent::__construct('Section document validation failed: ' . json_encode($errors, JSON_UNESCAPED_UNICODE));
    }

    /**
     * @param array<string, string> $errors
     * @param array<string, array{max: int, item?: string}> $limits
     */
    public static function of(array $errors, array $limits = []): self
    {
        return new self($errors, $limits);
    }

    public static function tooMany(string $path, int $max): self
    {
        return new self([$path => 'too_many'], [$path => ['max' => $max]]);
    }
}
