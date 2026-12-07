<?php

namespace Kindaw\Modboard\Services;

use Kindaw\Modboard\Exceptions\ModboardException;

/**
 * CurseForge's file fingerprint: MurmurHash2 (32 bit, seed 1) of the file with the whitespace
 * bytes 9, 10, 13 and 32 removed. Works on a file in chunks so big jars don't fill memory.
 */
class CfFingerprint
{
    private const M = 0x5BD1E995;

    private const MASK = 0xFFFFFFFF;

    private const CHUNK = 1 << 20;

    public static function ofString(string $data): int
    {
        $data = self::strip($data);
        $h = new self(strlen($data));
        $h->update($data);

        return $h->finish();
    }

    public static function ofFile(string $path): int
    {
        // Pass 1: the length without whitespace is part of the seed.
        $len = 0;
        self::eachChunk($path, function (string $chunk) use (&$len) {
            $len += strlen(self::strip($chunk));
        });
        $h = new self($len);
        self::eachChunk($path, fn (string $chunk) => $h->update(self::strip($chunk)));

        return $h->finish();
    }

    private int $h;

    private string $tail = '';

    private function __construct(int $length)
    {
        $this->h = (1 ^ $length) & self::MASK;
    }

    private function update(string $data): void
    {
        $data = $this->tail.$data;
        $end = strlen($data) - strlen($data) % 4;
        $this->tail = substr($data, $end);
        if ($end === 0) {
            return;
        }
        $h = $this->h;
        foreach (unpack('V*', substr($data, 0, $end)) as $k) {
            $k = self::mul($k, self::M);
            $k ^= $k >> 24;
            $k = self::mul($k, self::M);
            $h = self::mul($h, self::M) ^ $k;
        }
        $this->h = $h;
    }

    private function finish(): int
    {
        $h = $this->h;
        $t = $this->tail;
        $n = strlen($t);
        if ($n === 3) {
            $h ^= ord($t[2]) << 16;
        }
        if ($n >= 2) {
            $h ^= ord($t[1]) << 8;
        }
        if ($n >= 1) {
            $h ^= ord($t[0]);
            $h = self::mul($h, self::M);
        }
        $h ^= $h >> 13;
        $h = self::mul($h, self::M);
        $h ^= $h >> 15;

        return $h & self::MASK;
    }

    /** (a * b) mod 2^32 without overflowing PHP's 64-bit int. */
    private static function mul(int $a, int $b): int
    {
        return ((($a & 0xFFFF) * $b) + (((($a >> 16) * $b) & 0xFFFF) << 16)) & self::MASK;
    }

    private static function strip(string $s): string
    {
        return str_replace(["\t", "\n", "\r", ' '], '', $s);
    }

    private static function eachChunk(string $path, callable $fn): void
    {
        $fh = @fopen($path, 'rb');
        if ($fh === false) {
            throw new ModboardException('jar_unreadable', ['name' => basename($path)]);
        }
        try {
            while (! feof($fh)) {
                $chunk = fread($fh, self::CHUNK);
                if ($chunk === false) {
                    throw new ModboardException('jar_unreadable', ['name' => basename($path)]);
                }
                if ($chunk !== '') {
                    $fn($chunk);
                }
            }
        } finally {
            fclose($fh);
        }
    }
}
