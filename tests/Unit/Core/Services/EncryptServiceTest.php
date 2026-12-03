<?php

declare(strict_types = 1);

namespace Flute\Tests\Unit\Core\Services;

use Flute\Core\Exceptions\DecryptException;
use Flute\Core\Services\EncryptService;
use Flute\Tests\Support\FluteTestCase;
use RuntimeException;

final class EncryptServiceTest extends FluteTestCase
{
    public function test_encrypt_decrypt_round_trip_for_arrays_and_raw_strings(): void
    {
        $service = new EncryptService(str_repeat('a', 32));

        self::assertSame(
            ['id' => 7, 'enabled' => false],
            $service->decrypt($service->encrypt([
                'id' => 7,
                'enabled' => false,
            ])),
        );
        self::assertSame('plain text', $service->decryptString($service->encryptString('plain text')));
    }

    public function test_invalid_key_length_is_rejected(): void
    {
        $this->expectException(RuntimeException::class);
        $this->expectExceptionMessage('Unsupported cipher or incorrect key length.');

        new EncryptService('short');
    }

    public function test_tampered_payload_and_wrong_key_are_rejected(): void
    {
        $service = new EncryptService(str_repeat('a', 32));
        $payload = $service->encryptString('secret');
        $decoded = json_decode(base64_decode($payload), true);
        $decoded['value'] = strrev($decoded['value']);
        $tampered = base64_encode(json_encode($decoded, JSON_UNESCAPED_SLASHES));

        $this->expectException(DecryptException::class);

        $service->decryptString($tampered);
    }

    public function test_wrong_key_rejects_payload_with_invalid_mac(): void
    {
        $payload = ( new EncryptService(str_repeat('a', 32)) )->encryptString('secret');

        $this->expectException(DecryptException::class);
        $this->expectExceptionMessage('The MAC is invalid.');

        ( new EncryptService(str_repeat('b', 32)) )->decryptString($payload);
    }

    public function test_data_written_under_a_previous_key_still_decrypts_and_new_data_uses_the_current_one(): void
    {
        $old = ( new EncryptService(str_repeat('a', 32)) )->encryptString('secret');
        $rotated = new EncryptService(str_repeat('b', 32), 'aes-256-cbc', [str_repeat('a', 32)]);

        self::assertSame('secret', $rotated->decryptString($old));

        $this->expectException(DecryptException::class);
        ( new EncryptService(str_repeat('a', 32)) )->decryptString($rotated->encryptString('fresh'));
    }
}
