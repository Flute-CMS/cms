<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Inserts;

use Flute\Core\Modules\Studio\Content\EditSurface;

/**
 * The inserts one page shows, read as one document so the editor's outline and inspector payload
 * come from the same ContentState as page blocks. Read-only: every write goes through InsertStore.
 */
final class InsertDocument implements EditSurface
{
    /** @var array<string, string> node id => insert id */
    private array $owners = [];

    private readonly array $doc;

    /** @param list<array{id: string, content: list<array>, enabled: bool}> $inserts */
    public function __construct(
        array $inserts,
        private readonly int $revision,
    ) {
        $sections = [];

        foreach ($inserts as $insert) {
            foreach ($insert['content'] as $node) {
                $id = is_string($node['id'] ?? null) ? $node['id'] : '';
                $this->owners[$id] = $insert['id'];
                $sections[] = $insert['enabled'] ? $node : ['hidden' => true] + $node;
            }
        }

        $this->doc = ['sections' => $sections];
    }

    /** @return array<string, string> top-level node id => the insert that holds it */
    public function owners(): array
    {
        return $this->owners;
    }

    public function id(): int
    {
        return 0;
    }

    public function zone(): string
    {
        return '';
    }

    public function name(): string
    {
        return '';
    }

    public function revision(): int
    {
        return $this->revision;
    }

    public function draft(): array
    {
        return $this->doc;
    }

    public function published(): array
    {
        return $this->doc;
    }

    public function isPublished(): bool
    {
        return true;
    }

    public function saveDraft(array $doc, int $revision): int
    {
        throw new \LogicException('Inserts are written through InsertStore');
    }

    public function publishDraft(int $revision): int
    {
        throw new \LogicException('Inserts are written through InsertStore');
    }

    public function discardDraft(int $revision): int
    {
        throw new \LogicException('Inserts are written through InsertStore');
    }

    public function reload(): ?EditSurface
    {
        return $this;
    }
}
