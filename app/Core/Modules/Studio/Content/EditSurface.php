<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

interface EditSurface
{
    public function id(): int;

    public function zone(): string;

    public function name(): string;

    public function revision(): int;

    public function draft(): array;

    public function published(): array;

    public function isPublished(): bool;

    public function saveDraft(array $doc, int $revision): int;

    public function publishDraft(int $revision): int;

    public function discardDraft(int $revision): int;

    public function reload(): ?EditSurface;
}
