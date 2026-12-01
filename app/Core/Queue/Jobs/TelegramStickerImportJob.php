<?php

declare(strict_types = 1);

namespace Flute\Core\Queue\Jobs;

use Flute\Core\Discussion\Stickers\TelegramStickerImport;
use Flute\Core\Queue\Contracts\JobInterface;

/** Runs the recorded Telegram pack import to its end; up to 120 stickers, each a few small downloads. */
final class TelegramStickerImportJob implements JobInterface
{
    public const TIMEOUT = 900;

    public function handle(array $payload): void
    {
        $import = app(TelegramStickerImport::class);
        $done = -1;
        do {
            $progress = $import->step(30.0);
            // A page poll holding the step lock leaves the count as it was: wait instead of spinning.
            if (( $progress['done'] ?? null ) === $done) {
                usleep(500_000);
            }
            $done = $progress['done'] ?? null;
        } while (( $progress['state'] ?? null ) === TelegramStickerImport::RUNNING);
    }
}
