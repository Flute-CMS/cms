<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Tools;

interface ToolInterface
{
    public function name(): string;

    /** Human title shown on the tool card in the panel. */
    public function title(): string;

    /** @return 'read'|'write' */
    public function kind(): string;

    /**
     * Core permission the user must hold (one name, or a list where any one suffices); null = any panel user.
     * Enforced server-side ({@see ToolRegistry::permits()}); admin.boss bypasses it, as everywhere in the admin.
     *
     * @return string|list<string>|null
     */
    public function permission(): string|array|null;

    /** Model-facing description. */
    public function description(): string;

    /** JSON-schema properties for the arguments. */
    public function schema(): array;

    /** @return list<string> required argument names */
    public function required(): array;

    /** Compact display string for the card, e.g. logs.tail(50). */
    public function display(array $args): string;

    /**
     * Text is what the model reads; `diff` previews a change, `widget` is an optional UI card for the admin.
     *
     * `images` are what the tool saw (e.g. a screenshot), sent to the model as image input.
     *
     * `sources` are what the result rests on (a log line, a query, a file:line) that the answer may cite.
     *
     * @return string|array{text: string, diff?: string, widget?: array, images?: list<array{data: string}>, sources?: list<array<string, mixed>>}
     */
    public function execute(array $args): string|array;
}
