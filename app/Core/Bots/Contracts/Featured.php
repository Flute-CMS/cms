<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Contracts;

/** A command worth a button on the greeting and a place at the top of /help; the lowest rank leads. */
interface Featured
{
    public function rank(): int;
}
