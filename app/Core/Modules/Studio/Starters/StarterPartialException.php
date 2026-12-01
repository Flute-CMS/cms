<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Starters;

/** A failed starter apply that left some of its writes in the draft: another editor saved over them since. */
final class StarterPartialException extends \RuntimeException
{
    /** @param list<string> $kept `layer:<name>` / `page:<id>` still written */
    public function __construct(
        public readonly array $kept,
        \Throwable $previous,
    ) {
        parent::__construct('starter applied partly', 0, $previous);
    }
}
