<?php

declare(strict_types = 1);

namespace Flute\Tests\Integration\Core;

use Flute\Core\App;
use Flute\Core\Database\DatabaseConnection;
use Flute\Core\Database\Entities\Sticker;
use Flute\Core\Database\Entities\StickerPack;
use Flute\Core\Discussion\Exceptions\StickerImportFailed;
use Flute\Core\Discussion\Stickers\StickerFiles;
use Flute\Core\Discussion\Stickers\StickerPacks;
use Flute\Core\Discussion\Stickers\TelegramStickerImport;
use Flute\Core\Queue\QueueService;
use Flute\Tests\Support\IntegrationTestCase;
use GuzzleHttp\Client;
use GuzzleHttp\Promise\Create;
use GuzzleHttp\Psr7\Response;
use PHPUnit\Framework\Attributes\PreserveGlobalState;
use PHPUnit\Framework\Attributes\RunTestsInSeparateProcesses;
use Psr\Http\Message\RequestInterface;

#[RunTestsInSeparateProcesses]
#[PreserveGlobalState(false)]
final class TelegramStickerImportTest extends IntegrationTestCase
{
    private const TOKEN = '123456:AAAAAAAAAAAAAAAAAAAAAAAAAAAAAA';

    /** @var array<string, array{size: ?int, bytes: string}> file id => what the file host serves */
    private array $files = [];

    /** @var list<array<string, mixed>> */
    private array $stickers = [];

    private string $title = 'Phpunit Pack';

    /** @var list<string> */
    private array $requests = [];

    protected static function ownedTables(): array
    {
        return ['sticker_packs', 'stickers'];
    }

    protected function tearDown(): void
    {
        try {
            if (function_exists('db')) {
                foreach (StickerPack::query()->where('source', 'like', 'telegram:Phpunit%')->fetchAll() as $pack) {
                    app(StickerPacks::class)->delete($pack);
                }
                cache()->delete('stickers.telegram-import');
            }
        } finally {
            parent::tearDown();
        }
    }

    public function test_a_pack_of_three_formats_comes_in_and_a_repeat_keeps_names_hints_and_order(): void
    {
        $import = $this->import($this->boot());
        $this->serve('webp', '😀', $this->webp());
        $this->serve(
            'tgs',
            '🔥',
            gzencode((string) json_encode([
                'v' => '5.5.2',
                'w' => 512,
                'h' => 512,
                'fr' => 60,
                'ip' => 0,
                'op' => 60,
                'layers' => [],
            ])),
            'lottie',
        );
        $this->serve(
            'webm',
            '🎉',
            "\x1A\x45\xDF\xA3\x9F\x42\x86\x81\x01\x42\x82\x84webm" . str_repeat("\0", 64),
            'video',
        );

        $started = $import->start('https://t.me/addstickers/PhpunitPack');
        self::assertSame([TelegramStickerImport::RUNNING, 3, 0], [
            $started['state'],
            $started['total'],
            $started['done'],
        ]);
        $done = $import->step(30.0);
        self::assertSame([TelegramStickerImport::DONE, 3, 0], [
            $done['state'] ?? null,
            $done['done'] ?? null,
            $done['failed'] ?? null,
        ]);

        $pack = StickerPack::query()->where('source', 'telegram:PhpunitPack')->fetchOne();
        self::assertInstanceOf(StickerPack::class, $pack);
        self::assertSame('Phpunit Pack', $pack->title);
        self::assertSame(
            [
                [Sticker::IMAGE,  '😀', 0],
                [Sticker::LOTTIE, '🔥', 1],
                [Sticker::VIDEO,  '🎉', 2],
            ],
            $this->stickersOf($pack),
        );
        foreach ($this->requests as $url) {
            self::assertStringStartsWith('https://api.telegram.org/', $url);
        }

        $pack->title = 'Renamed here';
        $pack->save();
        $this->title = 'Renamed there';
        $this->serve('webp2', '🙂', $this->webp());
        $import->start('t.me/addstickers/PhpunitPack');
        $again = $import->step(30.0);

        self::assertSame([TelegramStickerImport::DONE, 4], [$again['state'] ?? null, $again['done'] ?? null]);
        $pack = StickerPack::findByPK($pack->id);
        self::assertInstanceOf(StickerPack::class, $pack);
        self::assertSame('Renamed here', $pack->title);
        self::assertSame(
            [
                [Sticker::IMAGE,  '😀', 0],
                [Sticker::LOTTIE, '🔥', 1],
                [Sticker::VIDEO,  '🎉', 2],
                [Sticker::IMAGE,  '🙂', 3],
            ],
            $this->stickersOf($pack),
        );
    }

    public function test_a_broken_tgs_and_a_file_too_big_are_skipped_and_the_rest_comes_in(): void
    {
        $import = $this->import($this->boot());
        $this->serve(
            'script',
            '😈',
            gzencode((string) json_encode(['w' => 1, 'h' => 1, 'layers' => [['x' => 'alert(1)']]])),
            'lottie',
        );
        $this->serve('not-gzip', '😈', 'plain text', 'lottie');
        $this->serve('told-big', '🐘', $this->webp(), size: TelegramStickerImport::MAX_FILE_BYTES + 1);
        $this->serve('streams-big', '🐘', str_repeat('A', TelegramStickerImport::MAX_FILE_BYTES + 10), size: null);
        $this->serve('fine', '👍', $this->webp());

        $import->start('PhpunitBroken');
        $done = $import->step(30.0);

        self::assertSame([TelegramStickerImport::DONE, 5, 4], [
            $done['state'] ?? null,
            $done['done'] ?? null,
            $done['failed'] ?? null,
        ]);
        $pack = StickerPack::query()->where('source', 'telegram:PhpunitBroken')->fetchOne();
        self::assertInstanceOf(StickerPack::class, $pack);
        self::assertSame([[Sticker::IMAGE, '👍', 0]], $this->stickersOf($pack));
    }

    public function test_an_import_stops_when_its_pack_is_deleted_midway(): void
    {
        $import = $this->import($this->boot());
        $this->serve('webp', '😀', $this->webp());
        $started = $import->start('PhpunitGone');
        $pack = StickerPack::findByPK((int) $started['pack']);
        self::assertInstanceOf(StickerPack::class, $pack);
        app(StickerPacks::class)->delete($pack);

        $after = $import->step(30.0);

        self::assertSame([TelegramStickerImport::FAILED, 'not_found'], [
            $after['state'] ?? null,
            $after['error'] ?? null,
        ]);
        self::assertCount(0, Sticker::query()->where('pack_id', (int) $started['pack']));
    }

    public function test_a_missing_pack_a_bad_link_and_no_token_are_told_apart(): void
    {
        $import = $this->import($this->boot());

        $this->fails('not_found', static fn() => $import->start('t.me/addemoji/PhpunitMissing'));
        $this->fails('bad_link', static fn() => $import->start('https://evil.example/addstickers/x'));
        $this->fails('bad_link', static fn() => $import->start('t.me/addstickers/../../etc'));
        self::assertNull($import->progress());

        $this->requests = [];
        config()->set('app.telegram_bot_token', '');
        $this->fails('no_token', static fn() => $import->start('t.me/addstickers/PhpunitPack'));
        self::assertSame([], $this->requests, 'a request went out without a token');
    }

    private function boot(): App
    {
        $app = $this->bootApp('/');
        $app->get(DatabaseConnection::class)->getOrm();
        config()->set('app.telegram_bot_token', self::TOKEN);
        config()->set('app.telegram_api_url', '');
        cache()->delete('stickers.telegram-import');

        return $app;
    }

    private function import(App $app): TelegramStickerImport
    {
        $handler = function (RequestInterface $request, array $options) {
            $url = (string) $request->getUri();
            $this->requests[] = $url;
            if (str_ends_with($url, '/getStickerSet')) {
                $name = json_decode((string) $request->getBody(), true)['name'] ?? '';

                return Create::promiseFor(
                    str_starts_with($name, 'PhpunitMissing')
                        ? $this->json([
                            'ok' => false,
                            'error_code' => 400,
                            'description' => 'Bad Request: STICKERSET_INVALID',
                        ], 400)
                        : $this->json([
                            'ok' => true,
                            'result' => ['name' => $name, 'title' => $this->title, 'stickers' => $this->stickers],
                        ]),
                );
            }
            if (str_ends_with($url, '/getFile')) {
                $id = json_decode((string) $request->getBody(), true)['file_id'] ?? '';
                $file = $this->files[$id] ?? null;

                return Create::promiseFor(
                    $file === null
                        ? $this->json([
                            'ok' => false,
                            'error_code' => 400,
                            'description' => 'Bad Request: wrong file_id',
                        ], 400)
                        : $this->json([
                            'ok' => true,
                            'result' => array_filter(
                                [
                                    'file_id' => $id,
                                    'file_path' => 'stickers/' . $id . '.bin',
                                    'file_size' => $file['size'],
                                ],
                                static fn($v): bool => $v !== null,
                            ),
                        ]),
                );
            }
            self::assertStringContainsString('/file/bot' . self::TOKEN . '/stickers/', $url);
            self::assertFalse($options['allow_redirects'] ?? true, 'the file host redirect would be followed');
            $id = basename($url, '.bin');

            return Create::promiseFor(new Response(200, [], $this->files[$id]['bytes'] ?? ''));
        };

        return new TelegramStickerImport($app->get(StickerFiles::class), $app->get(QueueService::class), new Client([
            'handler' => $handler,
        ]));
    }

    private function serve(string $id, string $emoji, string $bytes, string $kind = 'image', ?int $size = -1): void
    {
        $this->files[$id] = ['size' => $size === -1 ? strlen($bytes) : $size, 'bytes' => $bytes];
        $this->stickers[] = [
            'file_id' => $id,
            'file_unique_id' => 'u-' . $id,
            'emoji' => $emoji,
            'is_animated' => $kind === 'lottie',
            'is_video' => $kind === 'video',
        ];
    }

    /** @param array<string, mixed> $body */
    private function json(array $body, int $status = 200): Response
    {
        return new Response($status, ['Content-Type' => 'application/json'], (string) json_encode($body));
    }

    /** @return list<array{string, string, int}> */
    private function stickersOf(StickerPack $pack): array
    {
        return array_map(static fn(Sticker $s): array => [
            $s->kind,
            $s->emoji,
            $s->position,
        ], array_values(Sticker::query()->where('pack_id', $pack->id)->orderBy('position')->fetchAll()));
    }

    private function fails(string $code, callable $run): void
    {
        try {
            $run();
            self::fail('expected a refusal: ' . $code);
        } catch (StickerImportFailed $failed) {
            self::assertSame($code, $failed->getMessage());
        }
    }

    private function webp(): string
    {
        $image = imagecreatetruecolor(16, 16);
        imagefill($image, 0, 0, (int) imagecolorallocate($image, 30, 105, 250));
        ob_start();
        imagewebp($image);

        return (string) ob_get_clean();
    }
}
