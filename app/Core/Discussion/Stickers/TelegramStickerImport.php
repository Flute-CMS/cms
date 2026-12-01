<?php

declare(strict_types = 1);

namespace Flute\Core\Discussion\Stickers;

use Flute\Core\Database\Entities\Sticker;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Exceptions\StickerImportFailed;
use Flute\Core\Discussion\Exceptions\StickerRejected;
use Flute\Core\Modules\Notifications\Telegram\TelegramApiException;
use Flute\Core\Modules\Notifications\Telegram\TelegramBotApi;
use Flute\Core\Queue\Jobs\TelegramStickerImportJob;
use Flute\Core\Queue\QueueService;
use Flute\Core\Resilience\Locks;
use GuzzleHttp\ClientInterface;

/**
 * A Telegram sticker or emoji pack (`t.me/addstickers/<name>`, `t.me/addemoji/<name>`) made a site pack, one at a
 * time: the queue worker runs it, or the admin page's progress poll steps it while no worker is alive. A repeat
 * import adds what the pack gained; stickers already here keep their files, emoji hint and place.
 */
final class TelegramStickerImport
{
    public const MAX_STICKERS = 120;
    public const MAX_FILE_BYTES = 1024 * 1024;

    public const RUNNING = 'running';
    public const DONE = 'done';
    public const FAILED = 'failed';

    private const KEY = 'stickers.telegram-import';
    private const TTL = 3600;
    private const LOCK = 'stickers.telegram-import.step';

    public function __construct(
        private readonly StickerFiles $files,
        private readonly QueueService $queue,
        private readonly ?ClientInterface $client = null,
    ) {
    }

    public static function nameOf(string $link): ?string
    {
        $link = trim($link);
        $pattern = '~\A(?:(?:https?://)?(?:www\.)?(?:t|telegram)\.me/(?:addstickers|addemoji)/)?([A-Za-z][A-Za-z0-9_]{0,63})/?\z~';

        return preg_match($pattern, $link, $m) === 1 ? $m[1] : null;
    }

    public static function hasToken(): bool
    {
        return trim((string) config('app.telegram_bot_token', '')) !== '';
    }

    /**
     * Reads the pack and records the import; the stickers come in by step().
     *
     * @return array<string, mixed> the progress
     * @throws StickerImportFailed `no_token`, `bad_link`, `not_found`, `busy`, `network`, `api`
     */
    public function start(string $link): array
    {
        if (!self::hasToken()) {
            throw new StickerImportFailed('no_token');
        }
        $name = self::nameOf($link) ?? throw new StickerImportFailed('bad_link');
        $current = $this->progress();
        if ($current !== null && $current['state'] === self::RUNNING) {
            throw new StickerImportFailed('busy');
        }
        $set = $this->api('getStickerSet', ['name' => $name]);
        $stickers = is_array($set['stickers'] ?? null) ? array_slice($set['stickers'], 0, self::MAX_STICKERS) : [];
        if ($stickers === []) {
            throw new StickerImportFailed('not_found');
        }

        $pack = StickerPack::query()
            ->where('source', 'telegram:' . $name)
            ->fetchOne();
        if (!$pack instanceof StickerPack) {
            $pack = new StickerPack();
            $pack->title = mb_substr(trim((string) ( $set['title'] ?? $name )) ?: $name, 0, 64);
            $pack->source = 'telegram:' . $name;
            $pack->position = count(StickerPack::query()->fetchAll());
            $pack->save();
        }

        $items = [];
        foreach ($stickers as $sticker) {
            if (
                !is_array($sticker)
                || !is_string($sticker['file_id'] ?? null)
                || !is_string($sticker['file_unique_id'] ?? null)
            ) {
                continue;
            }
            $items[] = [
                'file' => $sticker['file_id'],
                'id' => mb_substr($sticker['file_unique_id'], 0, 64),
                'kind' => match (true) {
                    (bool) ( $sticker['is_animated'] ?? false ) => Sticker::LOTTIE,
                    (bool) ( $sticker['is_video'] ?? false ) => Sticker::VIDEO,
                    default => Sticker::IMAGE,
                },
                'thumb' => is_string($sticker['thumbnail']['file_id'] ?? null)
                    ? $sticker['thumbnail']['file_id']
                    : null,
                'emoji' => mb_substr((string) ( $sticker['emoji'] ?? '' ), 0, 32),
            ];
        }

        $progress = [
            'name' => $name,
            'title' => $pack->title,
            'pack' => $pack->id,
            'state' => self::RUNNING,
            'total' => count($items),
            'done' => 0,
            'failed' => 0,
            'error' => null,
            'items' => $items,
        ];
        $this->save($progress);
        if ($this->queue->workerAlive()) {
            $this->queue->push(TelegramStickerImportJob::class, []);
        }

        return $progress;
    }

    /** @return ?array<string, mixed> */
    public function progress(): ?array
    {
        $progress = cache()->get(self::KEY);

        return is_array($progress) ? $progress : null;
    }

    /**
     * Takes stickers until the time budget runs out; a second caller meanwhile returns the progress unchanged.
     *
     * @return ?array<string, mixed>
     */
    public function step(float $seconds = 8.0): ?array
    {
        $lock = Locks::acquire(self::LOCK, (int) ceil($seconds) + 60);
        if ($lock === null) {
            return $this->progress();
        }

        try {
            $progress = $this->progress();
            if ($progress === null || $progress['state'] !== self::RUNNING) {
                return $progress;
            }
            if (StickerPack::findByPK((int) $progress['pack']) === null) {
                $progress['state'] = self::FAILED;
                $progress['error'] = 'not_found';
                $this->save($progress);

                return $progress;
            }
            $until = microtime(true) + $seconds;
            $taken = $this->taken((int) $progress['pack']);
            $next = Sticker::query()
                ->where('pack_id', (int) $progress['pack'])
                ->count();
            while ($progress['done'] < $progress['total'] && microtime(true) < $until) {
                $item = $progress['items'][$progress['done']];
                try {
                    if (!isset($taken[$item['id']])) {
                        $this->take((int) $progress['pack'], $item, $next);
                        $taken[$item['id']] = true;
                        $next++;
                    }
                } catch (StickerRejected) {
                    $progress['failed']++;
                } catch (StickerImportFailed $failed) {
                    if ($failed->getMessage() !== 'size') {
                        $progress['state'] = self::FAILED;
                        $progress['error'] = $failed->getMessage();

                        break;
                    }
                    $progress['failed']++;
                }
                $progress['done']++;
            }
            if ($progress['state'] === self::RUNNING && $progress['done'] >= $progress['total']) {
                $progress['state'] = self::DONE;
                StickerCatalog::changed();
            }
            $this->save($progress);

            return $progress;
        } finally {
            $lock->release();
        }
    }

    public function forget(): void
    {
        cache()->delete(self::KEY);
    }

    /**
     * @param array{file: string, id: string, kind: string, thumb: ?string, emoji: string} $item
     * @throws StickerRejected|StickerImportFailed
     */
    private function take(int $packId, array $item, int $position): void
    {
        $bytes = $this->fetch($item['file']);
        $thumb = $item['thumb'] === null ? null : $this->thumbnail($item['thumb']);
        $stored = match ($item['kind']) {
            Sticker::LOTTIE => $this->files->fromLottie($bytes, $thumb),
            Sticker::VIDEO => $this->files->fromVideo($bytes, $thumb),
            default => $this->files->fromBytes($bytes, 'sticker.webp'),
        };
        $sticker = new Sticker();
        $sticker->packId = $packId;
        $sticker->kind = $stored['kind'];
        $sticker->file = $stored['file'];
        $sticker->still = $stored['still'];
        $sticker->emoji = $item['emoji'];
        $sticker->position = $position;
        $sticker->sourceId = $item['id'];
        $sticker->save();
    }

    private function thumbnail(string $fileId): ?string
    {
        try {
            return $this->fetch($fileId);
        } catch (StickerImportFailed) {
            return null;
        }
    }

    /** @throws StickerImportFailed */
    private function fetch(string $fileId): string
    {
        $file = $this->api('getFile', ['file_id' => $fileId]);
        if (!is_string($file['file_path'] ?? null)) {
            throw new StickerImportFailed('api');
        }
        if ((int) ( $file['file_size'] ?? 0 ) > self::MAX_FILE_BYTES) {
            throw new StickerImportFailed('size');
        }

        try {
            return TelegramBotApi::configured($this->client)->download($file['file_path'], self::MAX_FILE_BYTES);
        } catch (TelegramApiException $e) {
            throw new StickerImportFailed($e->status === 413 ? 'size' : $e->reason);
        }
    }

    /**
     * @param array<string, mixed> $params
     * @return array<string, mixed>
     * @throws StickerImportFailed
     */
    private function api(string $method, array $params): array
    {
        try {
            $result = TelegramBotApi::configured($this->client)->call($method, $params);
        } catch (TelegramApiException $e) {
            throw new StickerImportFailed(match (true) {
                $e->reason === TelegramApiException::TOKEN => 'no_token',
                $e->status === 400 && $method === 'getStickerSet' => 'not_found',
                default => $e->reason,
            });
        }

        return is_array($result) ? $result : [];
    }

    /** @return array<string, true> source ids already in the pack */
    private function taken(int $packId): array
    {
        $taken = [];
        foreach (Sticker::query()->where('pack_id', $packId)->fetchAll() as $sticker) {
            if ($sticker->sourceId !== null) {
                $taken[$sticker->sourceId] = true;
            }
        }

        return $taken;
    }

    /** @param array<string, mixed> $progress */
    private function save(array $progress): void
    {
        cache()->set(self::KEY, $progress, self::TTL);
    }
}
