<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Capabilities\Attributes;

use Attribute;

/**
 * Scriptable capability: a named group of domain methods the AI agent may call by name.
 * Ids are global, so a module must not reuse one the core already took.
 * `terms` are English synonyms and slang owners use for it that the summary lacks ("vip donate rank"): tool search
 * reads them, the model never sees them. Search is English only: the model translates the owner's words itself.
 * `guide` is how to do the usual jobs right (order of calls, what to ask first, traps), in English, a few lines: the model
 * gets it with the first of its tools it finds, never in the system prompt.
 */
#[Attribute(Attribute::TARGET_CLASS)]
final class Capability
{
    public function __construct(
        public readonly string $id,
        public readonly string $summary = '',
        public readonly ?string $module = null,
        public readonly string $terms = '',
        public readonly string $guide = '',
    ) {
    }
}
