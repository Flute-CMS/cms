<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Speech;

/** The core's answer while no AI implementation is bound: nothing is transcribed. */
final class NoSpeech implements SpeechToText
{
    public function available(): bool
    {
        return false;
    }

    public function transcribe(string $audio, string $mime, string $language = ''): string
    {
        throw new SpeechFailed(SpeechFailed::UNAVAILABLE);
    }
}
