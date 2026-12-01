<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Checks;

/**
 * One finding of a pre-publish check: a translation key and its parameters (the
 * dialog puts them in the editor's words), where it is and, optionally, a fix. `page` +
 * `block` let the dialog jump to it on the canvas; `fix` is the data handed
 * back to the same check's fix() when the editor presses "Fix".
 */
final class CheckIssue
{
    public const ERROR = 'error';

    public const WARNING = 'warning';

    public const NOTICE = 'notice';

    public const ORDER = [self::ERROR => 0, self::WARNING => 1, self::NOTICE => 2];

    /**
     * @param array<string, scalar> $params replacements of the message key
     * @param array<string, scalar>|null $fix
     */
    public function __construct(
        public readonly string $severity,
        public readonly string $message,
        public readonly array $params = [],
        public readonly int $page = 0,
        public readonly string $block = '',
        public readonly ?array $fix = null,
        public readonly string $fixLabel = '',
    ) {
    }

    /**
     * @param callable(string, array): string $t translator
     * @return array{severity: string, message: string, page: int, block: string, fix: ?array, fixLabel: string}
     */
    public function toArray(callable $t): array
    {
        // A parameter written `@some.key` is itself a phrase: translated before it is put in.
        $params = array_map(static fn(mixed $value): mixed => (
            is_string($value) && str_starts_with($value, '@') ? $t(substr($value, 1), []) : $value
        ), $this->params);

        return [
            'severity' => isset(self::ORDER[$this->severity]) ? $this->severity : self::NOTICE,
            'message' => $t($this->message, $params),
            'page' => $this->page,
            'block' => $this->block,
            'fix' => $this->fix,
            'fixLabel' => $this->fix === null ? '' : $t($this->fixLabel, $params),
        ];
    }
}
