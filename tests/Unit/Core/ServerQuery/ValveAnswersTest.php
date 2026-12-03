<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\ServerQuery;

use Flute\Core\ServerQuery\Drivers\Valve\A2SInfoParser;
use Flute\Core\ServerQuery\Drivers\Valve\A2SResultMapper;
use Flute\Core\ServerQuery\Drivers\Valve\ValveSocketTransport;
use Flute\Tests\Support\FluteTestCase;

final class ValveAnswersTest extends FluteTestCase
{
    private const FIXTURES = BASE_PATH . '/tests/Fixtures/ServerQuery/valve/';

    private A2SInfoParser $parser;

    protected function setUp(): void
    {
        parent::setUp();

        $this->parser = new A2SInfoParser();
    }

    public function test_source_split_answer_is_joined_whatever_the_arrival_order(): void
    {
        $first = $this->bytes('split_players_0.bin');
        $second = $this->bytes('split_players_1.bin');

        self::assertNull(ValveSocketTransport::assemble([$second]), 'one fragment of two is not an answer');

        $whole = ValveSocketTransport::assemble([$second, $first]);
        self::assertNotNull($whole);

        [$type, $payload] = $this->parser->parsePacket($whole);
        self::assertSame(A2SInfoParser::RESPONSE_PLAYER, $type);
        self::assertCount(116, $this->parser->parsePlayerList($payload));
    }

    public function test_bots_are_not_online_people(): void
    {
        $result = A2SResultMapper::map(['players' => 8, 'max_players' => 12, 'bots' => 6]);

        self::assertSame(2, $result->players);
        self::assertSame(6, $result->bots);

        $bot = [['name' => 'Sox', 'score' => 0, 'time' => 10.0]];
        self::assertSame([], A2SResultMapper::map(['players' => 6, 'bots' => 6], $bot)->playersData);
    }

    public function test_split_rules_answer(): void
    {
        $whole = ValveSocketTransport::assemble([$this->bytes('split_rules_0.bin'), $this->bytes('split_rules_1.bin')]);
        [$type, $payload] = $this->parser->parsePacket((string) $whole);

        self::assertSame(A2SInfoParser::RESPONSE_RULES, $type);
        self::assertCount(111, $this->parser->parseRules($payload));
    }

    public function test_goldsrc_split_puts_the_fragment_number_in_the_high_nibble(): void
    {
        $body = "\xFF\xFF\xFF\xFF" . 'D' . "\x01\x00player01\x00" . pack('l', 5) . pack('g', 12.5);
        $id = "\x10\x00\x00\x00";
        $fragments = [
            "\xFE\xFF\xFF\xFF" . $id . "\x12" . substr($body, 10),
            "\xFE\xFF\xFF\xFF" . $id . "\x02" . substr($body, 0, 10),
        ];

        self::assertSame($body, ValveSocketTransport::assemble($fragments));
    }

    public function test_compressed_source_split_is_decompressed_and_checked(): void
    {
        if (!function_exists('bzcompress')) {
            self::markTestSkipped('bz2 extension missing');
        }

        $body = "\xFF\xFF\xFF\xFF" . 'E' . "\x01\x00name\x00value\x00";
        $packed = (string) bzcompress($body);
        $id = "\x01\x00\x00\x80";
        $head = "\xFE\xFF\xFF\xFF" . $id;
        $half = intdiv(strlen($packed), 2);
        $fragments = [
            $head . "\x02\x01\xE0\x04" . substr($packed, $half),
            $head . "\x02\x00\xE0\x04" . pack('V', strlen($body)) . pack('V', crc32($body)) . substr($packed, 0, $half),
        ];

        self::assertSame($body, ValveSocketTransport::assemble($fragments));

        $fragments[1] =
            $head . "\x02\x00\xE0\x04" . pack('V', strlen($body)) . pack('V', 1) . substr($packed, 0, $half);
        self::assertNull(ValveSocketTransport::assemble($fragments), 'a CRC mismatch drops the answer');

        // bzip2 of FF FF FF FF + 300 MB of zeros.
        $packed = base64_decode(
            'QlpoOTFBWSZTWf////8G3chAAMAAAAigADDMCappuxFQEuqhUBLN5igrJMprIcE8W+Ar8cgAGAAAAQQABhAJqMhUBLUhUBLmKCskymshwTxb4CvxyAAYAAABBAAGEAmoyFQEtSFQEuYoKyTKayHBPFvgK/HIABgAAAEEAAYQCajIVAS1IVAS5igrJMprIcE8W+Ar8cgAGAAAAQQABhAJqMhUBLUhUBLmKCskymshwTxb4CvxyAAYAAABBAAGEAmoyFQEtSFQEuYoKyTKayFbeu+gJYJYAJgAAAAgAQQABhmApTTSIFI2FECkeLuSKcKEhAfoNUg=',
        );
        $fragment = $head . "\x01\x00\xE0\x04" . pack('V', 64) . pack('V', 0) . $packed;
        self::assertNull(ValveSocketTransport::assemble([$fragment]), 'output past the cap is dropped');
    }

    public function test_goldsrc_info_and_players(): void
    {
        $info = $this->info('goldsrc_info.bin');
        [, $payload] = $this->parser->parsePacket($this->bytes('goldsrc_players.bin'));
        $result = A2SResultMapper::map($info, $this->parser->parsePlayerList($payload));

        self::assertSame('203.0.113.7:27015', trim($info['address']));
        self::assertSame('de_dust2', $result->map);
        self::assertSame([32, 32], [$result->players, $result->maxPlayers]);
        self::assertTrue($result->secure);
        self::assertCount(32, $result->playersData);
    }

    public function test_rust_reads_counts_and_queue_from_tags_and_the_full_app_id(): void
    {
        $result = A2SResultMapper::map($this->info('rust_info.bin'));

        self::assertSame('252490', $result->game, 'app id from the 64-bit game id, not the truncated 16-bit field');
        self::assertSame([72, 200, 0], [$result->players, $result->maxPlayers, $result->queue]);
        self::assertContains('mp200', $result->tags);
    }

    public function test_dayz_queue_comes_from_the_lqs_tag(): void
    {
        $result = A2SResultMapper::map($this->info('dayz_info.bin'));

        self::assertSame('chernarusplus', $result->map);
        self::assertSame(0, $result->queue);
        self::assertContains('battleye', $result->tags);
    }

    public function test_print_reply_is_recognised(): void
    {
        [$type, $payload] = $this->parser->parsePacket("\xFF\xFF\xFF\xFFlYou have been banned from this server.\n\x00");

        self::assertSame(A2SInfoParser::RESPONSE_PRINT, $type);
        self::assertStringStartsWith('You have been banned', $payload);
    }

    public function test_mapper_drops_padding_and_fake_players(): void
    {
        $players = [
            ['name' => '', 'score' => 0, 'time' => 10.0],
            ['name' => 'Max Players', 'score' => 0, 'time' => 10.0],
            ['name' => 'player01', 'score' => 3, 'time' => 60.0],
            ['name' => 'player02', 'score' => 0, 'time' => -1.0],
        ];

        $result = A2SResultMapper::map(['hostname' => 'x', 'app_id' => 730], $players);

        self::assertSame(['player01'], array_column($result->playersData, 'name'));
    }

    /** @return array<string, mixed> */
    private function info(string $file): array
    {
        [$type, $payload] = $this->parser->parsePacket($this->bytes($file));

        return (array) $this->parser->parseInfoByType((int) $type, $payload);
    }

    private function bytes(string $file): string
    {
        return (string) file_get_contents(self::FIXTURES . $file);
    }
}
