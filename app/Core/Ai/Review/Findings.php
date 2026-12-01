<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Review;

/**
 * Where reviewed material and its findings are kept and decided; the core default keeps nothing ({@see NoFindings}).
 *
 * @phpstan-type Speaker array{type: ?string, value: ?string, name: string, user?: ?int}
 * @phpstan-type Utterance array{id: string, speaker: string, text: ?string, at?: ?int, round?: ?int, tick?: ?int, start?: ?float, end?: ?float, team?: bool, audio?: ?string}
 * @phpstan-type Material array{source: string, ref: string, context: string, speakers: array<string, Speaker>, utterances: list<Utterance>, serverId?: ?int, locale?: ?string, facts?: array<string, scalar>, parent?: ?string, subjects?: ?list<string>}
 * @phpstan-type Draft array{rule_id: string, subject: string, quotes: list<array{utterance: string, text: string}>, confidence: float, explanation: string}
 */
interface Findings
{
    /** An engine is present: sources may be registered and drafts imported. */
    public function available(): bool;

    /**
     * Registers a source of material with its own queue; call from boot(), in every context.
     *
     * @param string $key `demos.chat`: lowercase letters, digits, `.`, `_`
     * @param string $label translation key of the source
     * @param string $permission the right to see its findings
     * @param string $proposalKind which sanction handler fits (`punishment`, `write_restriction`)
     * @param callable(array{ref: string, quotes: list<array{utterance: string, text: string, round: ?int, tick: ?int}>}): list<array{label: string, url: string}> $evidence links to the proof of a finding
     */
    public function source(
        string $key,
        string $label,
        string $permission,
        string $proposalKind,
        callable $evidence,
    ): void;

    /**
     * Keeps the drafts that pass the engine's checks (quotes must be verbatim from the subject's utterances); idempotent by (source, ref).
     * Findings with a `parent` belong to that case, not the queue.
     *
     * @param Material $material
     * @param list<Draft> $drafts `subject` is a key of the material's speakers
     * @param array{model?: string, tokens_in?: int, tokens_out?: int, audio_seconds?: int, rules_hash?: string} $meta
     * @return ?int the review id; null = the engine keeps nothing for this source now
     */
    public function import(array $material, array $drafts, array $meta = []): ?int;

    /**
     * Quotes of findings of one source whose material ref starts with `$refPrefix`, for marks on a timeline.
     *
     * @return list<array{rule: string, round: ?int, tick: ?int}>
     */
    public function quotes(string $source, string $refPrefix): array;

    /**
     * The source reviewed its material again and has grounds to let lines go (a rule of its own, or the model
     * dismissing the line with a reason): an open finding of (source, ref) whose every quoted line is among them
     * is withdrawn, in the journal. Not finding a line again is no ground. A finding a moderator already decided
     * stays as it is; a withdrawn one the source finds again is reopened by `import()`.
     *
     * @param list<array{utterance: string, reason?: string}> $drop lines let go, each with its own reason or `$reason`
     * @return int how many were withdrawn
     */
    public function withdraw(string $source, string $ref, array $drop, string $reason): int;
}
