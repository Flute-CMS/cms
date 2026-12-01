<?php

declare(strict_types = 1);

namespace Flute\Core\Services;

use Exception;
use Flute\Core\Exceptions\DecryptException;
use Flute\Core\Exceptions\EncryptException;
use RuntimeException;

use function openssl_decrypt;
use function openssl_encrypt;

class EncryptService
{
    protected string $key;

    protected string $cipher;

    /** @var list<string> keys the site used before; read-only, so data written under them survives a key change */
    private array $previousKeys = [];

    /** @var array<string, array{size: int<1, max>, aead: bool}> */
    private static array $supportedCiphers = [
        'aes-128-cbc' => ['size' => 16, 'aead' => false],
        'aes-256-cbc' => ['size' => 32, 'aead' => false],
        'aes-128-gcm' => ['size' => 16, 'aead' => true],
        'aes-256-gcm' => ['size' => 32, 'aead' => true],
    ];

    /**
     * @param list<string> $previousKeys raw keys tried, in order, when the current one cannot decrypt a payload
     * @throws RuntimeException
     */
    public function __construct(string $key, string $cipher = 'aes-256-cbc', array $previousKeys = [])
    {
        if (!static::supported($key, $cipher)) {
            $ciphers = implode(', ', array_keys(self::$supportedCiphers));

            throw new RuntimeException(
                "Unsupported cipher or incorrect key length. Supported ciphers are: {$ciphers}.",
            );
        }

        $this->key = $key;
        $this->cipher = $cipher;
        $this->previousKeys = array_values(array_filter(
            $previousKeys,
            static fn(string $old): bool => $old !== $key && static::supported($old, $cipher),
        ));
    }

    public static function supported(string $key, string $cipher): bool
    {
        if (!isset(self::$supportedCiphers[strtolower($cipher)])) {
            return false;
        }

        return mb_strlen($key, '8bit') === self::$supportedCiphers[strtolower($cipher)]['size'];
    }

    /**
     * @throws Exception
     */
    public static function generateKey(string $cipher): string
    {
        return random_bytes(self::$supportedCiphers[strtolower($cipher)]['size'] ?? 32);
    }

    /**
     * @throws EncryptException
     * @throws Exception
     */
    public function encrypt(#[\SensitiveParameter] mixed $value, bool $serialize = true): string
    {
        $ivLength = openssl_cipher_iv_length(strtolower($this->cipher));
        if ($ivLength === false || $ivLength < 1) {
            throw new EncryptException('Could not encrypt the data.');
        }
        $iv = random_bytes($ivLength);

        $value = openssl_encrypt(
            $serialize ? serialize($value) : $value,
            strtolower($this->cipher),
            $this->key,
            0,
            $iv,
            $tag,
        );

        if ($value === false) {
            throw new EncryptException('Could not encrypt the data.');
        }

        $iv = base64_encode($iv);
        $tag = base64_encode($tag ?? '');

        // AEAD ciphers return the tag from openssl_encrypt; CBC needs a separate HMAC.
        $mac = self::$supportedCiphers[strtolower($this->cipher)]['aead'] ? '' : $this->hash($iv, $value);

        $json = json_encode(compact('iv', 'value', 'mac', 'tag'), JSON_UNESCAPED_SLASHES);

        if ($json === false) {
            throw new EncryptException('Could not encrypt the data.');
        }

        return base64_encode($json);
    }

    /**
     * @throws EncryptException
     */
    public function encryptString(#[\SensitiveParameter] string $value): string
    {
        return $this->encrypt($value, false);
    }

    /**
     * @throws DecryptException
     */
    public function decrypt(string $payload, bool $serialize = true): mixed
    {
        try {
            return $this->decryptWith($this->key, $payload, $serialize);
        } catch (DecryptException $e) {
            foreach ($this->previousKeys as $old) {
                try {
                    return $this->decryptWith($old, $payload, $serialize);
                } catch (DecryptException) {
                    continue;
                }
            }

            throw $e;
        }
    }

    /**
     * For a secret the site stored itself: an unreadable one, or no usable key at all, is logged and read as unset.
     */
    public static function decryptStored(string $payload, string $what): ?string
    {
        try {
            return encrypt()->decryptString($payload);
        } catch (\Throwable $e) {
            logs('security')->error('Stored ' . $what . ' cannot be decrypted: ' . $e->getMessage());

            return null;
        }
    }

    /**
     * @throws DecryptException
     */
    private function decryptWith(string $key, string $payload, bool $serialize): mixed
    {
        $payload = $this->getJsonPayload($payload, $key);

        $iv = base64_decode($payload['iv']);

        $this->ensureTagIsValid($tag = empty($payload['tag']) ? '' : base64_decode($payload['tag']));

        $decrypted = openssl_decrypt($payload['value'], strtolower($this->cipher), $key, 0, $iv, $tag);

        if ($decrypted === false) {
            throw new DecryptException('Could not decrypt the data.');
        }

        return $serialize ? unserialize($decrypted, ['allowed_classes' => false]) : $decrypted;
    }

    /**
     * @throws DecryptException
     */
    public function decryptString(string $payload): string
    {
        return $this->decrypt($payload, false);
    }

    public function getKey(): string
    {
        return $this->key;
    }

    protected function hash(string $iv, string $value, ?string $key = null): string
    {
        return hash_hmac('sha256', $iv . $value, $key ?? $this->key);
    }

    /**
     * @throws DecryptException
     */
    protected function getJsonPayload(string $payload, ?string $key = null): array
    {
        $payload = json_decode(base64_decode($payload), true);

        if (!$this->validPayload($payload)) {
            throw new DecryptException('The payload is invalid.');
        }

        if (!self::$supportedCiphers[strtolower($this->cipher)]['aead'] && !$this->validMac($payload, $key)) {
            throw new DecryptException('The MAC is invalid.');
        }

        return $payload;
    }

    protected function validPayload(mixed $payload): bool
    {
        if (!is_array($payload)) {
            return false;
        }

        foreach (['iv', 'value', 'mac'] as $item) {
            if (!isset($payload[$item]) || !is_string($payload[$item])) {
                return false;
            }
        }

        if (isset($payload['tag']) && !is_string($payload['tag'])) {
            return false;
        }

        return (
            strlen((string) base64_decode($payload['iv'], true)) === openssl_cipher_iv_length(strtolower($this->cipher))
        );
    }

    protected function validMac(array $payload, ?string $key = null): bool
    {
        return hash_equals($this->hash($payload['iv'], $payload['value'], $key), $payload['mac']);
    }

    /**
     * @throws DecryptException
     */
    protected function ensureTagIsValid(string $tag): void
    {
        if (self::$supportedCiphers[strtolower($this->cipher)]['aead']) {
            if (strlen($tag) !== 16) {
                throw new DecryptException('The tag is invalid.');
            }
        }
    }
}
