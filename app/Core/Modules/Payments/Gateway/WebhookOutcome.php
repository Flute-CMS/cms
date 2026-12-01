<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Gateway;

final class WebhookOutcome
{
    /**
     * @param ?string $reason reason code for logs, never sent to the gateway
     * @param ?GatewayContext $context the gateway's settings, set by the intake for acknowledge()
     *                                 (an answer signed with the gateway's key); null elsewhere
     */
    public function __construct(
        public readonly OutcomeStatus $status,
        public readonly ?GatewayEvent $event = null,
        public readonly ?string $reason = null,
        public readonly ?GatewayContext $context = null,
    ) {
    }

    public function in(GatewayContext $context): self
    {
        return new self($this->status, $this->event, $this->reason, $context);
    }
}
