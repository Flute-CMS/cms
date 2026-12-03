<?php

declare(strict_types = 1);

namespace Flute\Core\Support\IconPacks;

/** What an uploaded archive turned into. */
final class IconPackUpload
{
    /**
     * @param int $skipped files the sanitizer dropped or the size limit refused
     * @param 'ok'|'none'|'invalid' $manifest
     */
    public function __construct(
        public readonly string $pack,
        public readonly int $done,
        public readonly int $skipped,
        public readonly string $manifest,
    ) {
    }

    /** @return array{pack: string, done: int, skipped: int, manifest: 'ok'|'none'|'invalid'} */
    public function toArray(): array
    {
        return [
            'pack' => $this->pack,
            'done' => $this->done,
            'skipped' => $this->skipped,
            'manifest' => $this->manifest,
        ];
    }
}
