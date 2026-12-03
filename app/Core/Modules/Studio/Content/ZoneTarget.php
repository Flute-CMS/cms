<?php

declare(strict_types = 1);

namespace Flute\Core\Modules\Studio\Content;

use Flute\Core\Database\Entities\SectionZone;
use Flute\Core\Modules\Sections\Sections\ModuleZones;
use Flute\Core\Modules\Sections\Sections\ZoneRegistry;
use Flute\Core\Modules\Sections\Services\SectionPageService;

final class ZoneTarget implements EditSurface
{
    public const SYSTEM_ID = '__system';

    public const SYSTEM_TYPE = '__system';

    private function __construct(
        private readonly string $key,
        private readonly SectionZone $entity,
    ) {
    }

    public static function at(string $key): ?self
    {
        if (!EditTarget::allowed() || !app(ZoneRegistry::class)->has($key)) {
            return null;
        }

        return new self($key, app(SectionPageService::class)->zoneOrSeed($key));
    }

    public static function system(string $key): array
    {
        $label = ModuleZones::ownerLabel($key);

        return [
            'id' => self::SYSTEM_ID,
            'type' => self::SYSTEM_TYPE,
            'system' => true,
            'known' => false,
            'hidden' => false,
            'title' => $label === '' ? '' : __($label),
        ];
    }

    public function id(): int
    {
        return 0;
    }

    public function zone(): string
    {
        return $this->key;
    }

    public function name(): string
    {
        $zone = app(ZoneRegistry::class)->get($this->key);

        return $zone === null ? $this->key : __($zone['label']);
    }

    public function revision(): int
    {
        return $this->entity->revision;
    }

    public function draft(): array
    {
        return $this->entity->draft;
    }

    public function published(): array
    {
        return is_array($this->entity->published) ? $this->entity->published : [];
    }

    public function isPublished(): bool
    {
        return $this->entity->published !== null;
    }

    public function saveDraft(array $doc, int $revision): int
    {
        $this->stored();

        return app(SectionPageService::class)->saveZoneDraft($this->key, $doc, $revision);
    }

    public function publishDraft(int $revision): int
    {
        $this->stored();

        return app(SectionPageService::class)->publishZone($this->key, $revision);
    }

    public function discardDraft(int $revision): int
    {
        $this->stored();

        return app(SectionPageService::class)->discardZoneDraft($this->key, $revision);
    }

    /** Opening a zone writes nothing; its first write stores the seed it was shown. */
    private function stored(): void
    {
        if (!isset($this->entity->id)) {
            app(SectionPageService::class)->ensureZone($this->key);
        }
    }

    public function reload(): ?EditSurface
    {
        return self::at($this->key);
    }
}
