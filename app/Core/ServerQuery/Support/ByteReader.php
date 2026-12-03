<?php

declare(strict_types = 1);

namespace Flute\Core\ServerQuery\Support;

/**
 * Cursor over an untrusted binary answer: reads past the end yield empty values instead of throwing.
 */
final class ByteReader
{
    private int $offset = 0;

    public function __construct(
        private readonly string $data,
    ) {
    }

    /** @phpstan-impure */
    public function done(): bool
    {
        return $this->offset >= strlen($this->data);
    }

    /** @phpstan-impure */
    public function remaining(): int
    {
        return max(0, strlen($this->data) - $this->offset);
    }

    public function offset(): int
    {
        return $this->offset;
    }

    /** @phpstan-impure */
    public function skip(int $bytes): void
    {
        $this->offset = max(0, $this->offset + $bytes);
    }

    /** @phpstan-impure */
    public function bytes(int $length): string
    {
        $chunk = (string) substr($this->data, $this->offset, max(0, $length));
        $this->offset += strlen($chunk);

        return $chunk;
    }

    /** @phpstan-impure */
    public function rest(): string
    {
        return $this->bytes($this->remaining());
    }

    /**
     * Null-terminated; a missing terminator takes the rest.
     *
     * @phpstan-impure
     */
    public function cstring(): string
    {
        if ($this->done()) {
            return '';
        }

        $end = strpos($this->data, "\x00", $this->offset);
        if ($end === false) {
            return $this->rest();
        }

        $value = substr($this->data, $this->offset, $end - $this->offset);
        $this->offset = $end + 1;

        return $value;
    }

    /** @phpstan-impure */
    public function uint8(): int
    {
        return $this->done() ? 0 : ord($this->data[$this->offset++]);
    }

    /** @phpstan-impure */
    public function uint16le(): int
    {
        return $this->unpack('v', 2);
    }

    /** @phpstan-impure */
    public function uint16be(): int
    {
        return $this->unpack('n', 2);
    }

    /** @phpstan-impure */
    public function uint32le(): int
    {
        return $this->unpack('V', 4);
    }

    /** @phpstan-impure */
    public function uint32be(): int
    {
        return $this->unpack('N', 4);
    }

    /** @phpstan-impure */
    public function int32le(): int
    {
        $value = $this->unpack('V', 4);

        return $value >= 0x80000000 ? $value - 0x100000000 : $value;
    }

    /** @phpstan-impure */
    public function float32le(): float
    {
        $value = unpack('g', $this->bytes(4));

        return is_array($value) ? (float) $value[1] : 0.0;
    }

    /**
     * Unsigned 64-bit little-endian as a decimal string (it does not fit a PHP int).
     *
     * @phpstan-impure
     */
    public function uint64le(): string
    {
        $chunk = $this->bytes(8);
        if (strlen($chunk) !== 8) {
            return '0';
        }

        $low = (int) $this->unpackFrom('V', substr($chunk, 0, 4));
        $high = (int) $this->unpackFrom('V', substr($chunk, 4, 4));

        return sprintf('%u', ( $high << 32 ) | $low);
    }

    private function unpack(string $format, int $size): int
    {
        $chunk = $this->bytes($size);

        return strlen($chunk) === $size ? $this->unpackFrom($format, $chunk) : 0;
    }

    private function unpackFrom(string $format, string $chunk): int
    {
        $value = unpack($format, $chunk);

        return is_array($value) ? (int) $value[1] : 0;
    }
}
