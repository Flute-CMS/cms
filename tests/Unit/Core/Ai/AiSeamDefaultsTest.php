<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Ai;

use Flute\Core\Ai\AiContractsServiceProvider;
use Flute\Core\Ai\Review\Findings;
use Flute\Core\Ai\Review\NoFindings;
use Flute\Core\Ai\Speech\NoSpeech;
use Flute\Core\Ai\Speech\SpeechFailed;
use Flute\Core\Ai\Speech\SpeechToText;
use PHPUnit\Framework\TestCase;

/** Without the AI implementation the speech and findings seams answer "not available" and keep nothing. */
final class AiSeamDefaultsTest extends TestCase
{
    public function test_the_core_binds_answers_that_do_nothing(): void
    {
        $builder = new \DI\ContainerBuilder();
        ( new AiContractsServiceProvider() )->register($builder);
        $container = $builder->build();

        self::assertInstanceOf(NoSpeech::class, $container->get(SpeechToText::class));
        self::assertInstanceOf(NoFindings::class, $container->get(Findings::class));
    }

    public function test_speech_is_unavailable_with_a_reason(): void
    {
        $speech = new NoSpeech();
        self::assertFalse($speech->available());
        try {
            $speech->transcribe('x', 'audio/ogg');
            self::fail('NoSpeech transcribed something');
        } catch (SpeechFailed $e) {
            self::assertSame(SpeechFailed::UNAVAILABLE, $e->reason);
        }
    }

    public function test_findings_keep_nothing(): void
    {
        $findings = new NoFindings();
        $findings->source('x.chat', 'label', 'perm', 'punishment', static fn(array $f): array => []);

        self::assertFalse($findings->available());
        self::assertNull($findings->import([
            'source' => 'x.chat',
            'ref' => 'r',
            'context' => 'game.chat',
            'speakers' => [],
            'utterances' => [],
        ], []));
        self::assertSame([], $findings->quotes('x.chat', 'r'));
    }
}
