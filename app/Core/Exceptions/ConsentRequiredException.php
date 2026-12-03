<?php

declare(strict_types = 1);

namespace Flute\Core\Exceptions;

use Exception;
use Flute\Core\Database\Entities\User;

/**
 * Thrown before a session is opened, when only the acceptance of legal documents is missing.
 */
class ConsentRequiredException extends Exception
{
    /** @param list<string> $documents */
    public function __construct(
        private readonly User $user,
        private readonly array $documents,
    ) {
        parent::__construct('Consent with the legal documents is required');
    }

    public function getUser(): User
    {
        return $this->user;
    }

    /** @return list<string> */
    public function getDocuments(): array
    {
        return $this->documents;
    }
}
