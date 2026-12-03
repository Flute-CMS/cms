<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities;

interface ChangeJournalInterface
{
    public function record(string $run, string $capability, string $method, Change $change): void;

    /** @return list<Change> in the order they were made */
    public function changes(string $run): array;
}
