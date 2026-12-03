<?php

declare(strict_types = 1);

namespace Flute\Core\Ai;

/**
 * Public AI SDK for modules: resolve via app(AiClient::class) or the ai() helper.
 */
final class AiClient
{
    private const AGENT_MAX_TURNS = 8;

    /** Whether the AI module is present, licensed and on. Check before offering AI features. */
    public function available(): bool
    {
        return $this->gateway()?->available() ?? false;
    }

    /**
     * Whether the current user sees the AI entry points (holds admin.ai), even while available() is false.
     */
    public function assistant(): bool
    {
        try {
            return user()->can('admin.ai');
        } catch (\Throwable) {
            return false;
        }
    }

    /** What stands between this site and a working assistant; null when it works. */
    public function offer(): ?AiOffer
    {
        return $this->available() ? null : app(AiOffers::class)->current();
    }

    /** Where offer() is followed up, else where the subscription is managed; '' when the viewer cannot open it. */
    public function offerUrl(): string
    {
        return app(AiOffers::class)->url($this->offer() ?? AiOffer::Subscribe);
    }

    public function ask(string $prompt, array $options = []): string
    {
        return $this->chat([['role' => 'user', 'text' => $prompt]], $options)->text;
    }

    /**
     * @param list<array{role: string, text: string}> $messages
     */
    public function chat(array $messages, array $options = []): AiResult
    {
        return $this->stream($messages, static function (): void {}, $options);
    }

    /**
     * @param string|list<array{role: string, text: string}> $messages
     * @param callable(string): void $onDelta
     */
    public function stream(string|array $messages, callable $onDelta, array $options = []): AiResult
    {
        $provider = $this->provider($options);
        $native = $this->build($provider, $messages, $options);

        $thinking = '';
        $text = '';

        $result = $provider->turn(
            $this->system($options),
            $native,
            [],
            static function (string $delta) use (&$text, $onDelta): void {
                $text .= $delta;
                $onDelta($delta);
            },
            static function (string $delta) use (&$thinking): void {
                $thinking .= $delta;
            },
        );

        if ($text === '') {
            $text = $this->textOf($result['raw'] ?? []);
        }

        return new AiResult($text, $thinking, (string) ( $result['stop'] ?? 'end' ));
    }

    /**
     * Bounded tool-use loop; each handler returns the string the model reads back.
     * @param string|list<array{role: string, text: string}> $messages
     * @param list<array{
     *     name: string,
     *     description: string,
     *     schema?: array,
     *     required?: list<string>,
     *     handler: callable(array): string
     * }> $tools
     */
    public function agent(string|array $messages, array $tools, array $options = []): AiResult
    {
        $provider = $this->provider($options);
        $native = $this->build($provider, $messages, $options);
        $system = $this->system($options);
        $maxTurns = max(1, (int) ( $options['maxTurns'] ?? self::AGENT_MAX_TURNS ));

        $definitions = [];
        $handlers = [];

        foreach ($tools as $tool) {
            $name = (string) ( $tool['name'] ?? '' );

            if ($name === '' || !is_callable($tool['handler'] ?? null)) {
                continue;
            }

            $definitions[] = [
                'name' => $name,
                'description' => (string) ( $tool['description'] ?? '' ),
                'schema' => (array) ( $tool['schema'] ?? [] ),
                'required' => array_values((array) ( $tool['required'] ?? [] )),
            ];
            $handlers[$name] = $tool['handler'];
        }

        $text = '';
        $thinking = '';
        $ran = [];
        $stop = 'end';

        for ($turn = 0; $turn < $maxTurns; $turn++) {
            $result = $provider->turn(
                $system,
                $native,
                $definitions,
                static function (string $delta) use (&$text): void {
                    $text .= $delta;
                },
                static function (string $delta) use (&$thinking): void {
                    $thinking .= $delta;
                },
            );

            $stop = (string) ( $result['stop'] ?? 'end' );

            if ($stop !== 'tool' || ( $result['toolCalls'] ?? [] ) === []) {
                if ($text === '') {
                    $text = $this->textOf($result['raw'] ?? []);
                }

                break;
            }

            $native[] = $provider->assistantMessage($result['raw']);
            $outcomes = [];

            foreach ($result['toolCalls'] as $call) {
                $name = (string) $call['name'];
                $args = (array) $call['args'];
                $handler = $handlers[$name] ?? null;

                if ($handler === null) {
                    $outcomes[] = ['id' => (string) $call['id'], 'content' => 'Unknown tool.', 'error' => true];

                    continue;
                }

                try {
                    $output = (string) $handler($args);
                } catch (\Throwable $e) {
                    // Only a refusal meant for the caller reaches the model; paths and SQL stay in the log.
                    $told = $e instanceof \InvalidArgumentException || $e instanceof AiException;
                    if (!$told) {
                        logs()->warning('AI tool failed: ' . $name, ['exception' => $e]);
                    }
                    $outcomes[] = [
                        'id' => (string) $call['id'],
                        'content' => 'Tool error: ' . ( $told ? $e->getMessage() : 'the tool failed.' ),
                        'error' => true,
                    ];

                    continue;
                }

                $ran[] = ['name' => $name, 'args' => $args, 'result' => $output];
                $outcomes[] = ['id' => (string) $call['id'], 'content' => $output];
            }

            foreach ($provider->toolResults($outcomes) as $message) {
                $native[] = $message;
            }
        }

        return new AiResult($text, $thinking, $stop, $ran);
    }

    private function provider(array $options): ProviderInterface
    {
        $gateway = $this->gateway();

        if ($gateway === null || !$gateway->available()) {
            throw new AiException('AI backend is disabled.');
        }

        $maxTokens = isset($options['maxTokens']) ? max(64, (int) $options['maxTokens']) : null;
        $thinking = array_key_exists('thinking', $options) ? (bool) $options['thinking'] : null;

        return $gateway->provider($maxTokens, $thinking);
    }

    /** Bound by the AI module; asked per call so a module that binds late is still seen. */
    private function gateway(): ?AiGateway
    {
        return app()->has(AiGateway::class) ? app(AiGateway::class) : null;
    }

    /**
     * @param string|list<array{role: string, text: string}> $messages
     * @return list<array>
     */
    private function build(ProviderInterface $provider, string|array $messages, array $options): array
    {
        $native = [];

        foreach ((array) ( $options['history'] ?? [] ) as $item) {
            $text = trim((string) ( $item['text'] ?? '' ));

            if ($text === '') {
                continue;
            }

            $native[] = ( $item['role'] ?? 'user' ) === 'assistant'
                ? $provider->assistantText($text)
                : $provider->userMessage($text);
        }

        if (is_string($messages)) {
            $native[] = $provider->userMessage($messages);

            return $native;
        }

        foreach ($messages as $item) {
            $text = trim((string) ( $item['text'] ?? '' ));

            if ($text === '') {
                continue;
            }

            $native[] = ( $item['role'] ?? 'user' ) === 'assistant'
                ? $provider->assistantText($text)
                : $provider->userMessage($text);
        }

        return $native;
    }

    private function system(array $options): string
    {
        return trim((string) ( $options['system'] ?? 'You are a helpful assistant.' ));
    }

    /** Fallback text extraction from a raw content block list (no stream deltas). */
    private function textOf(mixed $raw): string
    {
        if (!is_array($raw)) {
            return '';
        }

        $texts = [];

        foreach ($raw as $block) {
            if (is_array($block) && ( $block['type'] ?? '' ) === 'text') {
                $texts[] = (string) ( $block['text'] ?? '' );
            }
        }

        return trim(implode('', $texts));
    }
}
