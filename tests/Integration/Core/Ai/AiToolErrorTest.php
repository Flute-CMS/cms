<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core\Ai;

use Flute\Core\Ai\AiClient;
use Flute\Core\Ai\AiGateway;
use Flute\Core\Ai\ProviderInterface;
use Flute\Tests\Support\IntegrationTestCase;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use RuntimeException;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class AiToolErrorTest extends IntegrationTestCase
{
    public function test_the_model_hears_a_refusal_but_never_the_text_of_a_crash(): void
    {
        $this->bootApp();
        $provider = new class implements ProviderInterface {
            /** @var list<array<string, mixed>> */
            public array $results = [];

            private int $turn = 0;

            public function turn(
                string $system,
                array $messages,
                array $tools,
                callable $onText,
                callable $onThinking,
            ): array {
                if ($this->turn++ > 0) {
                    return ['stop' => 'end', 'raw' => [], 'toolCalls' => []];
                }

                return [
                    'stop' => 'tool',
                    'raw' => [],
                    'toolCalls' => [
                        ['id' => 'a', 'name' => 'crash', 'args' => []],
                        ['id' => 'b', 'name' => 'refuse', 'args' => []],
                    ],
                ];
            }

            public function userMessage(string $text, array $images = []): array
            {
                return ['text' => $text];
            }

            public function assistantText(string $text): array
            {
                return ['text' => $text];
            }

            public function assistantMessage(mixed $raw): array
            {
                return [];
            }

            public function toolResults(array $results): array
            {
                $this->results = $results;

                return [];
            }
        };
        app()->bind(AiGateway::class, static fn(): AiGateway => new class($provider) implements AiGateway {
            public function __construct(
                private readonly ProviderInterface $provider,
            ) {
            }

            public function available(): bool
            {
                return true;
            }

            public function provider(
                ?int $maxTokens = null,
                ?bool $thinking = null,
                int $reasoningBudget = 0,
                string $session = '',
            ): ProviderInterface {
                return $this->provider;
            }
        });

        app(AiClient::class)->agent('go', [
            [
                'name' => 'crash',
                'handler' => static fn(): string => throw new RuntimeException('/var/www/secret.php SQL'),
            ],
            [
                'name' => 'refuse',
                'handler' => static fn(): string => throw new InvalidArgumentException('No such page.'),
            ],
        ]);

        $said = array_column($provider->results, 'content', 'id');
        self::assertStringNotContainsString('secret', $said['a']);
        self::assertStringContainsString('No such page.', $said['b']);
    }
}
