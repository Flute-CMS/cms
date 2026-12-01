<?php

declare(strict_types = 1);

namespace Flute\Core\Privacy\Contracts;

use Flute\Core\Database\Entities\User;

/**
 * A module's share of a user's personal data: what goes into the export archive
 * and what is removed or anonymised when the account is erased.
 */
interface PersonalDataContributor
{
    /** Section name in the archive: `[a-z0-9_.]`, unique, never a core section. */
    public function key(): string;

    /**
     * Read-only. Plain scalars and arrays the user is entitled to receive — no
     * other person's data, no secrets.
     *
     * @return array<int|string, mixed>
     */
    public function export(User $user): array;

    /**
     * Runs inside the erasure transaction, before the core's own rows go: use the
     * shared connection (`db()`), open no transaction, call nothing external. A
     * throw undoes the whole erasure and the job is retried.
     */
    public function erase(User $user): void;
}
