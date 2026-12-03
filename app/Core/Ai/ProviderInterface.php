<?php

declare(strict_types = 1);

namespace Flute\Core\Ai;

interface ProviderInterface
{
    /**
     * @param list<array> $messages provider-native messages
     * @param list<array{name: string, description: string, schema: array, required: list<string>}> $tools
     * @param callable(string): void $onText streamed answer delta
     * @param callable(string): void $onThinking streamed reasoning delta
     * `usage` (when the provider reported it): input, cache_read, cache_write, output tokens; `timing`: ttft_ms.
     *
     * @return array{stop: 'end'|'tool', raw: mixed, toolCalls: list<array{id: string, name: string, args: array}>, usage?: array<string, int>, timing?: array<string, int>}
     */
    public function turn(string $system, array $messages, array $tools, callable $onText, callable $onThinking): array;

    /**
     * @param list<array{type: string, data: string}> $images data-URL images the
     *        admin attached; providers without vision may ignore them.
     * @return array<string, mixed>
     */
    public function userMessage(string $text, array $images = []): array;

    /** @return array<string, mixed> */
    public function assistantText(string $text): array;

    /**
     * Must keep the tool calls of turn()'s raw payload.
     *
     * @return array<string, mixed>
     */
    public function assistantMessage(mixed $raw): array;

    /**
     * Result images (data URLs, already validated) are what the tool saw; they reach the model next to its output.
     * @param list<array{id: string, content: string, error?: bool, images?: list<array{type: string, data: string}>}> $results
     * @return list<array> messages to append
     */
    public function toolResults(array $results): array;
}
