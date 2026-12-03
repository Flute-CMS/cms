<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Review;

use Flute\Core\Ai\Review\Contracts\RuleBook;

/**
 * The site's rule book. Register it from a provider that boots in every context: reviews also run in queue workers.
 */
final class ReviewRegistry
{
    private ?RuleBook $book = null;

    /** The last one registered wins. */
    public function rules(RuleBook $book): void
    {
        $this->book = $book;
    }

    public function book(): ?RuleBook
    {
        return $this->book;
    }
}
