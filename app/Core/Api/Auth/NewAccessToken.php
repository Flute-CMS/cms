<?php

declare(strict_types = 1);

namespace Flute\Core\Api\Auth;

use Flute\Core\Database\Entities\PersonalAccessToken;

/**
 * The one-time result of issuing a token: only the hash is stored, so the plaintext cannot be recovered.
 */
final class NewAccessToken
{
    public function __construct(
        public readonly PersonalAccessToken $token,
        public readonly string $plainTextToken,
    ) {
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        return [
            'id' => $this->token->id,
            'token' => $this->plainTextToken,
            'name' => $this->token->name,
            'abilities' => $this->token->abilityList(),
            'created_ip' => $this->token->createdIp,
            'expires_at' => $this->token->expiresAt?->format(DATE_ATOM),
            'created_at' => $this->token->createdAt->format(DATE_ATOM),
        ];
    }
}
