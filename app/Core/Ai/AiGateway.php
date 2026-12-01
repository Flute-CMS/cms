<?php

declare(strict_types = 1);

namespace Flute\Core\Ai;

/**
 * Seam an AI backend binds. Unbound, {@see AiClient::available()} is false and every AI feature hides itself.
 */
interface AiGateway
{
    public function available(): bool;

    /**
     * @param string $session conversation id for gateways that route by it; '' = one-off call
     *
     * @throws AiException when no backend can be built
     */
    public function provider(
        ?int $maxTokens = null,
        ?bool $thinking = null,
        int $reasoningBudget = 0,
        string $session = '',
    ): ProviderInterface;
}
