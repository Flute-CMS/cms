<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai;

use Flute\Core\Ai\AiFailure;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

require_once dirname(__DIR__, 3) . '/Support/translator_stub.php';

final class AiFailureTest extends TestCase
{
    /** @return iterable<string, array{string}> */
    public static function switchedOff(): iterable
    {
        yield 'chat relay' => [
            'AI provider (403): AI processing is off for the account that owns this site; it is turned on in the account settings under Data and consents [ai.consent_withdrawn]',
        ];
        yield 'platform envelope' => [
            'AI provider (403): AI processing is turned off for this account in settings [identity.ai_processing_off]',
        ];
        yield 'says quota too' => ['AI provider (403): no quota for texts [ai.consent_withdrawn]'];
    }

    #[DataProvider('switchedOff')]
    public function test_switched_off_processing_is_consent_not_auth(string $message): void
    {
        self::assertSame(AiFailure::CONSENT, AiFailure::classify($message));
        self::assertSame(AiFailure::CONSENT, AiFailure::classify(new \RuntimeException($message)));
    }

    public function test_another_403_stays_auth(): void
    {
        self::assertSame(AiFailure::AUTH, AiFailure::classify('AI provider (403): Invalid API key'));
        self::assertSame(
            AiFailure::FROZEN,
            AiFailure::classify('AI provider (403): AI is disabled for this site [ai.frozen]'),
        );
    }

    public function test_consent_has_its_own_notice(): void
    {
        self::assertSame('admin.shell.ai.err_consent', AiFailure::notice(AiFailure::CONSENT));
    }
}
