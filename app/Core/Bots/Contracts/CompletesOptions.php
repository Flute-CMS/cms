<?php

declare(strict_types = 1);

namespace Flute\Core\Bots\Contracts;

use Flute\Core\Bots\Values\BotRequest;

/** A command whose text option is completed while the user types (Discord autocomplete). */
interface CompletesOptions
{
    /** @return array<int|string, string> value => label, at most 25 (a numeric value comes back as an int key) */
    public function complete(string $option, string $typed, BotRequest $request): array;
}
