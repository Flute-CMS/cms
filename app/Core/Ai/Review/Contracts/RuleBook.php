<?php

declare(strict_types = 1);

namespace Flute\Core\Ai\Review\Contracts;

use Flute\Core\Ai\Review\Values\RuleClause;

interface RuleBook
{
    /**
     * Clauses that apply to the context, in the locale; only those whose mode is not `off`.
     *
     * @return list<RuleClause>
     */
    public function clauses(string $context, string $locale): array;

    public function clause(string $id, string $locale): ?RuleClause;
}
