<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Payments\Contracts;

use Flute\Core\Database\Entities\User;
use Flute\Core\Modules\Payments\Exceptions\PaymentRecipientException;

/**
 * Names the account a top-up is for (login, SteamID, nickname); the purchase resolves the input again server-side.
 */
interface PaymentRecipientResolver
{
    /** Stable id sent by the form, [a-z0-9_-]. */
    public function key(): string;

    public function label(): string;

    /** Icon path (`sl.linear.*`; a brand mark keeps its own pack). */
    public function icon(): string;

    public function placeholder(): string;

    public function hint(): ?string;

    /** Canonical form of the input, or null when it is not in a format this resolver reads. */
    public function normalize(string $input): ?string;

    /**
     * The site account the normalized value belongs to, or null when there is none.
     *
     * @throws PaymentRecipientException when the value is known but cannot receive a top-up
     */
    public function resolve(string $normalized): ?User;
}
