<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities\Attributes;

use Attribute;

/**
 * Exposes one public method of a capability to callers.
 *
 * Opt-in: a method without this attribute is invisible to scripts, so a helper never widens the surface.
 *
 * A method with `$writes` is a write; reads use the `.view` permission tier, writes the bare one.
 */
#[Attribute(Attribute::TARGET_METHOD)]
final class Method
{
    /**
     * @param string|list<string>|null $permission core permission required — a list means any one of
     *                                     them (a screen right or the module's admin right), null = any panel user
     * @param string|null      $writes    entity class mutated by this call, or a {@see Change} sentinel
     *                                     (`Change::FILE`, `Change::BALANCE`, …), null = read-only
     * @param bool             $undo       whether the change can be reverted from the journal
     * @param int              $cost       units charged against a run's write budget
     * @param bool             $tool       also offer this method as an atomic tool; set false when a
     *                                     hand-written tool already covers it better (a card, a
     *                                     translated label), so the two do not ship as duplicates
     * @param bool             $approve    a human approves every call, even in "full" mode — money,
     *                                     privileges, commands sent to a live server, installs
     */
    public function __construct(
        public readonly string|array|null $permission = null,
        public readonly string $summary = '',
        public readonly ?string $writes = null,
        public readonly bool $undo = false,
        public readonly int $cost = 1,
        public readonly bool $tool = true,
        public readonly bool $approve = false,
    ) {
    }

    public function mutates(): bool
    {
        return $this->writes !== null;
    }
}
