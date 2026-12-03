<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Speech;

/**
 * Speech in, text out. Bound by the AI implementation; the core's default listens to nothing
 * ({@see NoSpeech}). Ask {@see available()} before sending audio.
 */
interface SpeechToText
{
    /** Whether a recording sent now could be transcribed (implementation present, subscription active). */
    public function available(): bool;

    /**
     * @param string $audio raw bytes of one recording (webm, ogg, mp3, wav, mp4)
     * @param string $mime its media type
     * @param string $language a hint (site locale), '' = detect
     *
     * @throws SpeechFailed with a reason a screen can name
     */
    public function transcribe(string $audio, string $mime, string $language = ''): string;
}
