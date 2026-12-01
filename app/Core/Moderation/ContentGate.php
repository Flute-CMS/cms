<?php

declare(strict_types = 1);

namespace Flute\Core\Moderation;

use Flute\Core\Database\Entities\User;
use Flute\Core\Exceptions\TooManyRequestsException;
use Flute\Core\Moderation\Exceptions\ContentBlockedException;
use Flute\Core\Moderation\Exceptions\ContentRateLimitedException;
use Flute\Core\Moderation\Exceptions\WriteRestrictedException;

/**
 * What every user text passes before it is stored: the write restriction of the scope, the pace
 * of the author in that scope, then the site's word list. Returns the text to store.
 */
final class ContentGate
{
    /** Combining marks beyond this many on one letter are "Zalgo" and dropped. */
    private const MAX_MARKS = 2;

    public function __construct(
        private readonly WriteRestrictions $restrictions,
    ) {
    }

    /**
     * @throws WriteRestrictedException
     * @throws ContentRateLimitedException
     * @throws ContentBlockedException
     */
    public function admit(User $author, string $scope, string $text, bool $paced = true): string
    {
        return $this->admitMany($author, $scope, ['text' => $text], $paced)['text'];
    }

    /**
     * Several texts of one write (a post's title and body, a review's pros and cons): the pace is
     * spent once, a blocked word names its field. Keys are kept. `$paced = false` is for a scope that paces its
     * writers itself (a chat with its own rate and slow mode): the site's pace is not added on top.
     *
     * @template K of array-key
     * @param array<K, string> $texts
     * @return array<K, string>
     * @throws WriteRestrictedException
     * @throws ContentRateLimitedException
     * @throws ContentBlockedException
     */
    public function admitMany(User $author, string $scope, array $texts, bool $paced = true): array
    {
        $this->restrictions->assertCanWrite($author, $scope);

        $texts = array_map(self::normalize(...), $texts);
        if ($author->hasPermission('admin.moderation')) {
            return $texts;
        }

        $filter = TextFilter::fromConfig();
        foreach ($texts as $field => $text) {
            $word = $filter->blocked($text);
            if ($word !== null) {
                throw new ContentBlockedException($word, (string) $field);
            }
        }
        // Asked after the words, so a refused text does not spend the author's pace.
        if ($paced) {
            $this->pace($author, $scope);
        }

        return array_map($filter->mask(...), $texts);
    }

    /**
     * The first word of the site's review list the admitted texts hold: the write is stored but
     * waits for a moderator (a module that holds texts for premoderation puts it there). Null for
     * a holder of `admin.moderation`.
     */
    public function held(User $author, string ...$texts): ?string
    {
        if ($author->hasPermission('admin.moderation')) {
            return null;
        }
        $filter = TextFilter::fromConfig();
        foreach ($texts as $text) {
            $word = $filter->flagged($text);
            if ($word !== null) {
                return $word;
            }
        }

        return null;
    }

    /** Line breaks unified, stacked combining marks dropped, trimmed. */
    public static function normalize(string $text): string
    {
        $text = str_replace(["\r\n", "\r"], "\n", $text);
        // Control characters and bidi overrides; zero-width joiners stay, emoji are built from them.
        $text = (string) preg_replace('/(?![\n\t])[\p{Cc}\x{202A}-\x{202E}\x{2066}-\x{2069}]/u', '', $text);
        $text = (string) preg_replace('/(\p{M}{' . self::MAX_MARKS . '})\p{M}+/u', '$1', $text);
        // A letter typed as base + combining mark («и» + U+0306) is matched as the one letter the list holds («й»).
        if (class_exists(\Normalizer::class)) {
            $text = \Normalizer::normalize($text, \Normalizer::FORM_C) ?: $text;
        }

        return trim($text);
    }

    private function pace(User $author, string $scope): void
    {
        $max = (int) config('moderation.rate_per_minute', 10);
        if ($max <= 0) {
            return;
        }
        try {
            // Forced: this is the site's content pace, kept even where the request throttle is off.
            throttler()->throttle(['moderation.gate', $scope, $author->id], $max, 60, 1, force: true);
        } catch (TooManyRequestsException $e) {
            throw new ContentRateLimitedException(max(1, (int) $e->getEstimatedWaitingTime()));
        }
    }
}
