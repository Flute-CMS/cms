<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Contracts;

use Flute\Core\Database\Entities\User;

/** A CommentableSubject that can say why its discussion is closed; shown in place of the stock hint. */
interface ExplainsClosure
{
    /** Plain text in the viewer's language; null = the stock "new comments are not accepted". */
    public function closedReason(?User $viewer, string $subjectId): ?string;
}
